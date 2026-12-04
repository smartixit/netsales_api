<?php

namespace App\Services;

use App\Enums\SmsMessageType;
use App\Http\Requests\API\V1\Network\TestNetworkSmsRequest;
use App\Http\Requests\API\V1\Network\UpdateNetworkSmsSettingRequest;
use App\Models\Network;
use App\Interfaces\NetworkSmsSettingRepositoryInterface;
use App\Models\NetworkSmsSetting;
use App\Models\SystemLog;
use App\Services\Support\SMSGateService;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class NetworkSmsSettingService
{
    public function __construct(
        protected NetworkSmsSettingRepositoryInterface $smsSettingRepository,
        protected SMSGateService $smsGateService
    ) {}

    /**
     * Return only networks owned by the authenticated provider.
     *
     * @return array<string, mixed>
     */
    public function getOverview(int $ownerId): array
    {
        $platformEnabled = $this->smsGateService->isSmsEnabled();
        $networks = Network::query()
            ->where('owner_id', $ownerId)
            ->with('smsSetting')
            ->orderBy('network_id')
            ->get();

        $networkRows = $networks->map(function (Network $network) use ($platformEnabled): array {
            $setting = $network->smsSetting ?? $this->defaultSetting();
            $types = $this->messageTypeSettings($setting);
            $hasEnabledTypes = in_array(true, $types, true);

            return [
                'network_id' => (int) $network->network_id,
                'name' => $network->network_name,
                'status' => $network->status->value,
                'is_enabled' => (bool) $setting->is_enabled,
                'has_enabled_types' => $hasEnabledTypes,
                'effective_enabled' => $platformEnabled
                    && (bool) $setting->is_enabled
                    && $hasEnabledTypes,
                'use_custom_gateway' => (bool) $setting->use_custom_gateway,
                'types' => $types,
            ];
        });

        return [
            'platform' => ['sms_enabled' => $platformEnabled],
            'provider' => [
                'enabled' => $networkRows->isNotEmpty()
                    && $networkRows->every(static fn (array $row): bool => $row['is_enabled']),
            ],
            'networks' => $networkRows->all(),
        ];
    }

    /**
     * Toggle SMS for all networks owned by this provider atomically.
     *
     * @return array{enabled: bool, updated_networks: int}
     */
    public function updateGlobal(int $ownerId, bool $enabled): array
    {
        return DB::transaction(function () use ($ownerId, $enabled): array {
            $networks = Network::query()
                ->where('owner_id', $ownerId)
                ->orderBy('network_id')
                ->lockForUpdate()
                ->get();

            foreach ($networks as $network) {
                $setting = $this->smsSettingRepository->getOrCreateForNetwork((int) $network->network_id);
                $setting->is_enabled = $enabled;
                $setting->save();
            }

            return [
                'enabled' => $enabled,
                'updated_networks' => $networks->count(),
            ];
        });
    }

    /**
     * Read settings without creating or mutating a database record.
     *
     * @return array<string, mixed>
     */
    public function getByNetworkId(int $networkId, int $ownerId): array
    {
        $network = $this->ownedNetwork($networkId, $ownerId);
        $setting = $this->smsSettingRepository->findByNetworkId($networkId)
            ?? $this->defaultSetting();

        [$effectiveGateway] = $this->smsGateService->resolveGatewaySettings(
            $networkId,
            SmsMessageType::RECEIPT
        );

        $platformEnabled = $this->smsGateService->isSmsEnabled();

        return [
            'network_id' => (int) $network->network_id,
            'name' => $network->network_name,
            'status' => $network->status->value,
            'platform_sms_enabled' => $platformEnabled,
            'effective_enabled' => $platformEnabled
                && (bool) $setting->is_enabled
                && in_array(true, $this->messageTypeSettings($setting), true),
            'is_enabled' => (bool) $setting->is_enabled,
            ...$this->messageTypeSettings($setting),
            'use_custom_gateway' => (bool) $setting->use_custom_gateway,
            'custom_gateway' => [
                'server_type' => $setting->server_type ?? 'cloud',
                'base_url' => $setting->base_url ?? 'https://api.sms-gate.app',
                'auth_type' => $setting->auth_type ?? 'bearer',
                'has_api_token' => ! empty($setting->api_token),
                'has_refresh_token' => ! empty($setting->refresh_token),
                'username' => $setting->username,
                'has_password' => ! empty($setting->password),
                'device_id' => $setting->device_id,
                'sim_number' => (int) ($setting->sim_number ?? 1),
                'skip_phone_validation' => (bool) ($setting->skip_phone_validation ?? false),
                'device_active_within' => (int) ($setting->device_active_within ?? 0),
            ],
            'effective_gateway' => $effectiveGateway ? [
                'server_type' => $effectiveGateway['server_type'] ?? 'cloud',
                'base_url' => $effectiveGateway['base_url'] ?? 'https://api.sms-gate.app',
                'auth_type' => $effectiveGateway['auth_type'] ?? 'bearer',
                'device_id' => $effectiveGateway['device_id'] ?? null,
                'sim_number' => (int) ($effectiveGateway['sim_number'] ?? 1),
                'is_custom' => (bool) $setting->use_custom_gateway,
            ] : null,
        ];
    }

    /**
     * Persist only fields explicitly supplied by the provider.
     *
     * @return array<string, mixed>
     */
    public function updateForNetwork(
        int $networkId,
        int $ownerId,
        UpdateNetworkSmsSettingRequest $request
    ): array {
        return DB::transaction(function () use ($networkId, $ownerId, $request): array {
            $network = $this->ownedNetwork($networkId, $ownerId, true);
            $network->ensureActive();

            $setting = $this->smsSettingRepository->getOrCreateForNetwork($networkId);
            foreach ([
                'is_enabled',
                'notify_receipt',
                'notify_payment',
                'notify_pos_withdraw',
                'notify_expense',
                'notify_sale_invoice',
                'notify_voucher_request',
                'notify_low_balance',
                'notify_daily_summary',
                'notify_monthly_summary',
                'server_type',
                'base_url',
                'auth_type',
                'username',
                'device_id',
                'sim_number',
                'skip_phone_validation',
                'device_active_within',
            ] as $field) {
                if ($request->has($field) && $request->input($field) !== null) {
                    $setting->{$field} = $request->input($field);
                }
            }

            foreach (['api_token', 'refresh_token', 'password'] as $secret) {
                if ($request->filled($secret)) {
                    $setting->{$secret} = (string) $request->input($secret);
                }
            }

            $setting->save();

            return $this->getByNetworkId($networkId, $ownerId);
        });
    }

    /**
     * Send a gateway test through the gateway selected by this network.
     *
     * @return array<string, mixed>
     */
    public function testSmsForNetwork(
        int $networkId,
        int $ownerId,
        TestNetworkSmsRequest $request
    ): array {
        $network = $this->ownedNetwork($networkId, $ownerId);
        $network->ensureActive();

        if (! $this->smsGateService->isSmsEnabled()) {
            throw new Exception('خدمة الرسائل النصية معطّلة على مستوى المنصة.');
        }

        $networkSmsSetting = $this->smsSettingRepository->findByNetworkId($networkId);
        if (! $networkSmsSetting?->is_enabled) {
            throw new Exception('فعّل الرسائل النصية لهذه الشبكة قبل اختبار البوابة.');
        }

        if ($networkSmsSetting->use_custom_gateway) {
            $hasToken = filled($networkSmsSetting->api_token) || filled($networkSmsSetting->refresh_token);
            $hasBasicCredentials = filled($networkSmsSetting->username) && filled($networkSmsSetting->password);

            if (! $hasToken && ! $hasBasicCredentials) {
                throw new Exception('بوابة الشبكة الخاصة محددة، لكن بيانات اعتمادها غير مكتملة.');
            }
        }

        $phone = $request->getPhoneNumber();
        $message = $request->getCustomMessage()
            ?? "🔔 رسالة تجريبية من نظام NetSales: تم اختبار بوابة الرسائل لشبكة ({$network->network_name}).";

        $sent = $this->smsGateService->sendSms(
            phoneNumbers: $phone,
            message: $message,
            priority: 10,
            recipientId: $networkId,
            bypassMessageTypePolicy: true,
            messageType: SmsMessageType::RECEIPT
        );

        if (! $sent) {
            throw new Exception('تعذر إرسال الرسالة التجريبية عبر البوابة المحددة. تحقق من بيانات الاعتماد وإعدادات البوابة واتصال الجهاز.');
        }

        return [
            'network_id' => $networkId,
            'phone_number' => $phone,
            'sent' => true,
        ];
    }

    /**
     * Change the selected gateway only from the PLATFORM administrative surface.
     *
     * @return array{network_id: int, use_custom_gateway: bool}
     */
    public function updateGatewayModeAsPlatformAdmin(
        int $networkId,
        bool $useCustomGateway,
        int $actorId,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): array {
        return DB::transaction(function () use (
            $networkId,
            $useCustomGateway,
            $actorId,
            $ipAddress,
            $userAgent
        ): array {
            $network = Network::query()
                ->where('network_id', $networkId)
                ->lockForUpdate()
                ->firstOrFail();

            $setting = $this->smsSettingRepository->getOrCreateForNetwork($networkId);
            $previousValue = (bool) $setting->use_custom_gateway;

            if ($previousValue !== $useCustomGateway) {
                $setting->use_custom_gateway = $useCustomGateway;
                $setting->save();

                SystemLog::query()->create([
                    'user_id' => $actorId,
                    'module' => 'sms_settings',
                    'action' => 'gateway_mode_updated',
                    'entity_type' => 'network',
                    'entity_id' => (int) $network->network_id,
                    'old_values' => ['use_custom_gateway' => $previousValue],
                    'new_values' => ['use_custom_gateway' => $useCustomGateway],
                    'ip_address' => $ipAddress,
                    'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 255) : null,
                    'log_date' => now(),
                ]);
            }

            return [
                'network_id' => (int) $network->network_id,
                'use_custom_gateway' => (bool) $setting->use_custom_gateway,
            ];
        });
    }

    private function ownedNetwork(int $networkId, int $ownerId, bool $lockForUpdate = false): Network
    {
        $query = Network::query()
            ->where('owner_id', $ownerId)
            ->where('network_id', $networkId);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $network = $query->first();

        if (! $network) {
            throw ValidationException::withMessages([
                'network_id' => ['الشبكة المحددة غير موجودة أو لا تملك صلاحية إدارتها.'],
            ]);
        }

        return $network;
    }

    private function defaultSetting(): NetworkSmsSetting
    {
        $setting = new NetworkSmsSetting([
            'is_enabled' => false,
            'notify_receipt' => false,
            'notify_payment' => false,
            'notify_pos_withdraw' => false,
            'notify_expense' => false,
            'notify_sale_invoice' => false,
            'notify_voucher_request' => false,
            'notify_low_balance' => false,
            'notify_daily_summary' => false,
            'notify_monthly_summary' => false,
            'server_type' => 'cloud',
            'base_url' => 'https://api.sms-gate.app',
            'auth_type' => 'bearer',
            'sim_number' => 1,
            'skip_phone_validation' => false,
            'device_active_within' => 0,
        ]);

        // This policy is intentionally not mass assignable to network providers.
        $setting->use_custom_gateway = true;

        return $setting;
    }

    /**
     * @return array<string, bool>
     */
    private function messageTypeSettings(NetworkSmsSetting $setting): array
    {
        return [
            'notify_receipt' => (bool) $setting->notify_receipt,
            'notify_payment' => (bool) $setting->notify_payment,
            'notify_pos_withdraw' => (bool) $setting->notify_pos_withdraw,
            'notify_expense' => (bool) $setting->notify_expense,
            'notify_sale_invoice' => (bool) $setting->notify_sale_invoice,
            'notify_voucher_request' => (bool) $setting->notify_voucher_request,
            'notify_low_balance' => (bool) $setting->notify_low_balance,
            'notify_daily_summary' => (bool) $setting->notify_daily_summary,
            'notify_monthly_summary' => (bool) $setting->notify_monthly_summary,
        ];
    }
}
