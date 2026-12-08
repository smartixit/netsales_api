<?php

namespace App\Services\Support;

use App\Enums\SmsMessageType;
use App\Interfaces\NetworkSmsSettingRepositoryInterface;
use App\Interfaces\SystemSettingRepositoryInterface;
use App\Interfaces\UserRepositoryInterface;
use App\Models\NetworkSmsSetting;
use App\Models\User;
use App\Services\SystemSettingService;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * خدمة إرسال الرسائل القصيرة عبر بوابة SMSGate (Enterprise SMSGate Integration Service).
 *
 * صُممت وفق معايير برمجية نظيفة وقابلة للتوسع:
 * 1. تهيئة مستقلة تعتمد على ملف الإعدادات config('services.smsgate') والبيئة.
 * 2. دعم بوابات وأجهزة مخصصة لكل شبكة (Tenant-Specific Gateway Override).
 * 3. فحص هرمي لسياسة التفعيل ومفاتيح أنواع الرسائل لكل شبكة قبل الاستهلاك.
 * 4. إدارة رموز Bearer Token والتجديد التلقائي عبر Refresh Token أو السقوط على Basic Auth.
 * 5. معالجة وتنسيق أرقام الهواتف اليمنية والدولية وفق معيار E.164.
 * 6. دعم المحاكاة الآمنة أثناء بيئة الاختبارات لتجنب تعليق الطلبات.
 * 7. تسجيل تفصيلي لعمليات الإرسال والأخطاء لأغراض التدقيق والمراقبة.
 */
class SMSGateService
{
    /** @var array<string, mixed> */
    protected array $config;

    protected SystemSettingService $systemSettingService;

    /**
     * @param array<string, mixed>|null $customConfig
     */
    public function __construct(
        ?array $customConfig = null,
        ?SystemSettingService $systemSettingService = null,
        protected ?NetworkSmsSettingRepositoryInterface $networkSmsSettingRepository = null,
        protected ?SystemSettingRepositoryInterface $systemSettingRepository = null,
        protected ?UserRepositoryInterface $userRepository = null,
    ) {
        $this->systemSettingService = $systemSettingService ?? app(SystemSettingService::class);
        $this->networkSmsSettingRepository = $networkSmsSettingRepository ?? app(NetworkSmsSettingRepositoryInterface::class);
        $this->systemSettingRepository = $systemSettingRepository ?? app(SystemSettingRepositoryInterface::class);
        $this->userRepository = $userRepository ?? app(UserRepositoryInterface::class);
        $this->config = $customConfig ?? $this->resolveSystemConfig();
    }

    /**
     * استخراج إعدادات بوابة الرسائل العامة من كائن SystemSettingService مع السقوط على config/services.php
     *
     * @return array<string, mixed>
     */
    public function resolveSystemConfig(): array
    {
        $base = (array) config('services.smsgate', []);

        return [
            'server_type' => $this->systemSettingService->getString('smsgate_server_type', $base['server_type'] ?? 'cloud'),
            'base_url' => $this->systemSettingService->getString('smsgate_base_url', $base['base_url'] ?? 'https://api.sms-gate.app'),
            'auth_type' => $this->systemSettingService->getString('smsgate_auth_type', $base['auth_type'] ?? 'basic'),
            'api_token' => $this->systemSettingService->getString('smsgate_api_token') ?: ($base['api_token'] ?? null),
            'refresh_token' => $this->systemSettingService->getString('smsgate_refresh_token') ?: ($base['refresh_token'] ?? null),
            'token_expires_at' => $this->systemSettingService->getString('smsgate_token_expires_at') ?: ($base['token_expires_at'] ?? null),
            'username' => $this->systemSettingService->getString('smsgate_username') ?: ($base['username'] ?? null),
            'password' => $this->systemSettingService->getString('smsgate_password') ?: ($base['password'] ?? null),
            'device_id' => $this->systemSettingService->getString('smsgate_device_id') ?: ($base['device_id'] ?? null),
            'sim_number' => $this->systemSettingService->getInt('smsgate_sim_number', (int) ($base['sim_number'] ?? 1)),
            'skip_phone_validation' => $this->systemSettingService->getBool('smsgate_skip_phone_validation', (bool) ($base['skip_phone_validation'] ?? false)),
            'device_active_within' => $this->systemSettingService->getInt('smsgate_device_active_within', (int) ($base['device_active_within'] ?? 0)),
            'app_hash' => $base['app_hash'] ?? config('services.smsgate.app_hash'),
        ];
    }

    /**
     * تنسيق أرقام الهواتف وفق معيار E.164 مع دعم خاص لأرقام شبكات الهاتف اليمنية (Yemen Mobile, YOU, Sabafon, Y).
     */
    public function formatPhoneNumber(string $phoneNumber): string
    {
        // إزالة الفراغات والشرطات وأي رموز غير رقمية عدا علامة +
        $phone = preg_replace('/[^0-9+]/', '', $phoneNumber);

        if (empty($phone)) {
            return '';
        }

        if (str_starts_with($phone, '00')) {
            return '+'.substr($phone, 2);
        }

        if (str_starts_with($phone, '+')) {
            return $phone;
        }

        // الأرقام اليمنية المكونة من 9 خانات تبدأ بـ 7 (مثل: 772957881)
        if (preg_match('/^7[0-9]{8}$/', $phone)) {
            return '+967'.$phone;
        }

        // الأرقام اليمنية التي تبدأ بصفر محلي (مثل: 0772957881)
        if (preg_match('/^07[0-9]{8}$/', $phone)) {
            return '+967'.substr($phone, 1);
        }

        return $phone;
    }

    /**
     * تنظيف وتصحيح رابط البوابة الأساسي.
     */
    public function cleanBaseUrl(?string $url): string
    {
        if (empty($url)) {
            return 'https://api.sms-gate.app';
        }

        $trimmed = rtrim(trim($url), '/');
        $cleaned = preg_replace('#/(3rdparty|mobile)(/v\d+)?(/.*)?$#i', '', $trimmed);

        return ! empty($cleaned) ? $cleaned : 'https://api.sms-gate.app';
    }

    /**
     * إرسال رسالة قصيرة لرقم هاتف واحد أو عدة أرقام مع دعم بوابات الشبكات وسياسات التفعيل.
     *
     * @param  string|array<string>  $phoneNumbers  الأرقام المستلمة
     * @param  string  $message  نص الرسالة
     * @param  int  $priority  الأولوية (0 عادي، 1 عالي)
     * @param  int  $ttl  فترة بقاء الرسالة بالثواني
     * @param  int|null  $recipientId  معرف الشبكة (لتطبيق سياستها واستخدام بوابتها الخاصة)
     * @param  bool  $bypassMessageTypePolicy  تجاوز سياسة نوع الإشعار فقط لاختبار البوابة
     * @param  string|null  $messageType  نوع الرسالة (receipt, payment, expense, etc.)
     */
    public function sendSms(
        string|array $phoneNumbers,
        string $message,
        int $priority = 0,
        int $ttl = 1440,
        ?int $recipientId = null,
        bool $bypassMessageTypePolicy = false,
        SmsMessageType|string|null $messageType = null
    ): bool {
        // 0. فحص سياسة التفعيل: المفتاح العام ثم مفاتيح الشبكة والنوع المحدد
        if (! $this->smsAllowedFor($recipientId, $messageType, $bypassMessageTypePolicy)) {
            Log::info('SMSGate Send Blocked: SMS disabled by policy.', [
                'network_id' => $recipientId,
                'message_type' => $messageType,
            ]);

            return false;
        }

        // في بيئة الاختبارات: محاكاة النجاح لتفادي استهلاك الرسائل والاتصال الخارجي
        if (app()->runningUnitTests()) {
            Log::info('SMSGate [Mocked]: Message dispatched to recipient(s).', [
                'type' => $messageType instanceof SmsMessageType ? $messageType->value : $messageType,
                'recipient_id' => $recipientId,
            ]);

            return true;
        }

        // 1. معالجة وتنسيق أرقام المستلمين
        $recipients = is_array($phoneNumbers) ? $phoneNumbers : [$phoneNumbers];
        $formattedRecipients = [];

        foreach ($recipients as $number) {
            $formatted = $this->formatPhoneNumber((string) $number);
            if (! empty($formatted)) {
                $formattedRecipients[] = $formatted;
            }
        }

        if (empty($formattedRecipients)) {
            Log::warning('SMSGate Send Skipped: No valid recipient phone numbers provided.');

            return false;
        }

        // 2. تحديد إعدادات البوابة والمالك (الشبكة أو النظام)
        [$effectiveConfig, $tokenOwnerType, $tokenOwnerId] = $this->resolveGatewaySettings($recipientId, $messageType);

        if ($effectiveConfig === null) {
            Log::error('SMSGate Send Blocked: No gateway configuration is available for the selected network.', [
                'network_id' => $recipientId,
                'message_type' => $messageType instanceof SmsMessageType ? $messageType->value : $messageType,
            ]);

            return false;
        }

        if ($tokenOwnerType === 'network'
            && empty($effectiveConfig['api_token'])
            && empty($effectiveConfig['refresh_token'])
            && (empty($effectiveConfig['username']) || empty($effectiveConfig['password']))
        ) {
            Log::error('SMSGate Send Blocked: Custom gateway is selected but its credentials are incomplete. System gateway fallback is forbidden.', [
                'network_id' => $recipientId,
            ]);

            return false;
        }

        // 3. ضمان توكن Bearer صالح دائماً؛ فشل التجديد يمنع الإرسال ولا يبدّل البوابة.
        if (! $this->ensureValidToken($effectiveConfig, $tokenOwnerType, $tokenOwnerId)) {
            Log::error('SMSGate Send Blocked: Selected gateway credentials are missing, expired, or invalid.', [
                'network_id' => $recipientId,
                'gateway_owner_type' => $tokenOwnerType,
            ]);

            return false;
        }

        $baseUrl = $this->cleanBaseUrl($effectiveConfig['base_url'] ?? null);
        $token = $effectiveConfig['api_token'] ?? '';
        $deviceId = $effectiveConfig['device_id'] ?? null;
        $simNumber = (int) ($effectiveConfig['sim_number'] ?? 1);
        $skipValidation = (bool) ($effectiveConfig['skip_phone_validation'] ?? false);
        $deviceActiveWithin = (int) ($effectiveConfig['device_active_within'] ?? 0);

        if (empty($token)) {
            Log::warning('SMSGate Send Failed: API Token is not configured.', [
                'network_id' => $recipientId,
            ]);

            return false;
        }

        // 4. تجهيز الطلب والحمولة
        $endpoint = rtrim($baseUrl, '/').'/3rdparty/v1/messages';
        $queryParams = [
            'skipPhoneValidation' => $skipValidation ? 'true' : 'false',
            'deviceActiveWithin' => $deviceActiveWithin,
        ];

        $payload = [
            'textMessage' => [
                'text' => $message,
            ],
            'phoneNumbers' => array_values(array_unique($formattedRecipients)),
            'simNumber' => $simNumber,
            'ttl' => $ttl,
            'priority' => $priority,
        ];

        if (! empty($deviceId)) {
            $payload['deviceId'] = $deviceId;
        }

        // 5. التنفيذ عبر HTTP مع Bearer Token
        try {
            $response = Http::timeout(10)
                ->withQueryParameters($queryParams)
                ->withToken($token)
                ->post($endpoint, $payload);

            if ($response->successful()) {
                Log::info('SMSGate SMS Dispatch Successful', [
                    'recipients_count' => count($formattedRecipients),
                    'message_type' => $messageType,
                    'recipient_id' => $recipientId,
                ]);

                return true;
            }

            Log::error('SMSGate HTTP Error', [
                'status' => $response->status(),
                'body' => $response->body(),
                'recipient_id' => $recipientId,
            ]);

            return false;
        } catch (Exception $e) {
            Log::error('SMSGate Connection Exception: '.$e->getMessage(), [
                'endpoint' => $endpoint,
                'recipient_id' => $recipientId,
            ]);

            return false;
        }
    }

    /**
     * تحديد مصدر إعدادات البوابة: بوابة النظام العامة أم بوابة خاصة بالشبكة.
     *
     * @return array{0: array<string, mixed>|null, 1: string, 2: int|null} [settings, tokenOwnerType, tokenOwnerId]
     */
    public function resolveGatewaySettings(?int $networkId, SmsMessageType|string|null $messageType = null): array
    {
        // حظر تام لأي رسالة مجهولة أو غير مصنفة النوع: لا تُعامل إطلاقاً كرسالة عامة أو سيادية
        if ($messageType === null) {
            return [null, 'none', null];
        }

        $typeEnum = $messageType instanceof SmsMessageType
            ? $messageType
            : SmsMessageType::tryFrom($messageType);

        if ($typeEnum === null) {
            return [null, 'none', null];
        }

        // رسائل السيادة العامة للنظام (OTP وبث الإدارة): تستخدم حصراً إعدادات بوابة النظام العامة
        if ($typeEnum->isSovereign()) {
            return [$this->config, 'system', null];
        }

        // Operational messages follow the gateway explicitly selected by the platform for this network.
        if ($networkId === null) {
            return [null, 'none', null];
        }

        /** @var NetworkSmsSetting|null $networkSetting */
        $networkSetting = $this->networkSmsSettingRepository->findByNetworkId($networkId);

        // A missing tenant setting is never consent to consume the platform gateway.
        if ($networkSetting === null) {
            return [null, 'none', null];
        }

        if ($networkSetting->use_custom_gateway) {
            // No fallback: a selected custom gateway must either work or fail closed.
            return [$networkSetting->toGatewayConfigArray(), 'network', $networkId];
        }

        // false is an explicit PLATFORM decision authorizing the shared system gateway.
        return [$this->config, 'system', null];
    }

    /**
     * التحقق من سريان توكن الـ Bearer وتجديده تلقائياً عند انتهائه.
     */
    /** @param array<string, mixed> $settings */
    public function ensureValidToken(array &$settings, string $tokenOwnerType = 'system', ?int $tokenOwnerId = null): bool
    {
        $token = $settings['api_token'] ?? null;
        $expiresAt = $settings['token_expires_at'] ?? null;

        if ($token && empty($expiresAt)) {
            return true;
        }

        if ($token && is_string($expiresAt) && strtotime($expiresAt) > time()) {
            return true;
        }

        Log::info("SMSGate Bearer Token expired or missing. Attempting refresh for {$tokenOwnerType}...", [
            'owner_id' => $tokenOwnerId,
        ]);

        $this->refreshToken($settings, $tokenOwnerType, $tokenOwnerId);

        $refreshedToken = $settings['api_token'] ?? null;
        $refreshedExpiry = $settings['token_expires_at'] ?? null;

        if (! $refreshedToken) {
            return false;
        }

        return empty($refreshedExpiry)
            || (is_string($refreshedExpiry) && strtotime($refreshedExpiry) > time());
    }

    /**
     * تجديد التوكن: المحاولة الأولى عبر refresh_token، والمحاولة الثانية السقوط على Basic Auth.
     */
    /** @param array<string, mixed> $settings */
    /** @param array<string, mixed> $settings */
    public function refreshToken(array &$settings, string $tokenOwnerType = 'system', ?int $tokenOwnerId = null): void
    {
        $baseUrl = $this->cleanBaseUrl($settings['base_url'] ?? null);
        $refreshToken = $settings['refresh_token'] ?? null;

        // المحاولة 1: التجديد عبر refresh_token
        if ($refreshToken) {
            try {
                $response = Http::timeout(10)
                    ->withToken($refreshToken)
                    ->post(rtrim($baseUrl, '/').'/3rdparty/v1/auth/token/refresh');

                if ($response->successful()) {
                    $data = $response->json();
                    if (! is_array($data)) {
                        throw new \\UnexpectedValueException('SMSGate returned an invalid token refresh payload.');
                    }

                    $this->storeNewTokens($data, $settings, $tokenOwnerType, $tokenOwnerId);
                    Log::info("SMSGate Token refreshed successfully via refresh_token for {$tokenOwnerType}.");

                    return;
                }
                Log::warning('SMSGate refresh_token failed: '.$response->body());
            } catch (Exception $e) {
                Log::warning('SMSGate refresh_token exception: '.$e->getMessage());
            }
        }

        // المحاولة 2: السقوط على Basic Auth لإصدار زوج توكنات جديد
        $username = $settings['username'] ?? null;
        $password = $settings['password'] ?? null;

        if ($username && $password) {
            try {
                $response = Http::withBasicAuth($username, $password)
                    ->timeout(10)
                    ->post(rtrim($baseUrl, '/').'/3rdparty/v1/auth/token', [
                        'ttl' => 86400 * 365,
                        'scopes' => [
                            'messages:send', 'messages:read', 'messages:list',
                            'devices:list', 'settings:read', 'settings:write',
                            'tokens:manage',
                        ],
                    ]);

                if ($response->status() === 201 || $response->status() === 200) {
                    $data = $response->json();
                    if (! is_array($data)) {
                        throw new \\UnexpectedValueException('SMSGate returned an invalid token refresh payload.');
                    }

                    $this->storeNewTokens($data, $settings, $tokenOwnerType, $tokenOwnerId);
                    Log::info("SMSGate Token re-issued successfully via basic auth fallback for {$tokenOwnerType}.");

                    return;
                }
                Log::error('SMSGate basic auth token re-issue failed: '.$response->body());
            } catch (Exception $e) {
                Log::error('SMSGate basic auth token re-issue exception: '.$e->getMessage());
            }
        }

        Log::error('SMSGate Unable to refresh or re-issue JWT token. SMS may fail.');
    }

    /**
     * حفظ التوكن الجديد في قاعدة البيانات للمالك المعني (الشبكة أو إعدادات النظام).
     */
    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $settings
     */
    protected function storeNewTokens(array $data, array &$settings, string $tokenOwnerType = 'system', ?int $tokenOwnerId = null): void
    {
        $accessToken = $data['access_token'] ?? null;
        $refreshToken = $data['refresh_token'] ?? null;
        $rawExpiresAt = $data['expires_at'] ?? null;

        if (! is_string($accessToken) || trim($accessToken) === ''
            || ! is_string($refreshToken) || trim($refreshToken) === ''
        ) {
            throw new \UnexpectedValueException('SMSGate returned an incomplete token pair.');
        }

        if (! is_string($rawExpiresAt)
            || ! preg_match('/(?:Z|[+-]\\d{2}:?\\d{2})$/i', trim($rawExpiresAt))
        ) {
            throw new \UnexpectedValueException('SMSGate returned an expiration without an explicit timezone.');
        }

        // Parse the provider's absolute instant before converting it for the MySQL TIMESTAMP session.
        $expiresAt = Carbon::parse($rawExpiresAt);
        $databaseTimezone = config(
            'database.connections.'.config('database.default').'.timezone'
        );
        if (! is_string($databaseTimezone) || trim($databaseTimezone) === '') {
            $databaseTimezone = (string) config('app.timezone', 'UTC');
        }

        $databaseExpiresAt = $expiresAt->copy()
            ->setTimezone($databaseTimezone)
            ->format('Y-m-d H:i:s');

        // Keep an unambiguous timezone-aware value in memory and in text-based system settings.
        $runtimeExpiresAt = $expiresAt->copy()->utc()->toIso8601String();

        if ($tokenOwnerType === 'network' && $tokenOwnerId !== null) {
            // updateOrCreate writes the rotated token pair and expiry in one database statement.
            // A persistence exception must bubble up so refreshToken cannot report a false success.
            $this->networkSmsSettingRepository->updateOrCreateForNetwork($tokenOwnerId, [
                'api_token' => $accessToken,
                'refresh_token' => $refreshToken,
                'token_expires_at' => $databaseExpiresAt,
            ]);
        } else {
            DB::transaction(function () use ($accessToken, $refreshToken, $runtimeExpiresAt): void {
                $this->systemSettingRepository->updateOrCreateByKey('smsgate_api_token', [
                    'setting_value' => $accessToken,
                    'setting_category' => 'NOTIFICATION',
                ]);
                $this->systemSettingRepository->updateOrCreateByKey('smsgate_refresh_token', [
                    'setting_value' => $refreshToken,
                    'setting_category' => 'NOTIFICATION',
                ]);
                $this->systemSettingRepository->updateOrCreateByKey('smsgate_token_expires_at', [
                    'setting_value' => $runtimeExpiresAt,
                    'setting_category' => 'NOTIFICATION',
                ]);
            });

            $this->systemSettingRepository->clearCache();
        }

        // Mutate the active configuration only after the rotated credentials are persisted.
        $settings['api_token'] = $accessToken;
        $settings['refresh_token'] = $refreshToken;
        $settings['token_expires_at'] = $runtimeExpiresAt;
    }

    /**
     * إرسال رمز التحقق (OTP) العاجل بأولوية قصوى مع دعم SMS Retriever API التلقائي.
     */
    public function sendOtp(string $phoneNumber, string $code, ?int $recipientId = null, ?string $appHash = null): bool
    {
        $resolvedHash = $appHash
            ?: request()->input('app_hash')
            ?: request()->header('X-App-Signature')
            ?: request()->header('X-App-Hash')
            ?: config('services.smsgate.app_hash');

        $message = "🔐 رمز التحقق الخاص بك في نظام مبيعات الشبكة هو: {$code}\n⚠️ لا تشارك هذا الرمز مع أي شخص مهما كان السبب.";

        if (! empty($resolvedHash)) {
            $message .= "\n\n{$resolvedHash}";
        }

        return $this->sendSms(
            phoneNumbers: $phoneNumber,
            message: $message,
            priority: 1,
            ttl: 300,
            recipientId: $recipientId,
            messageType: SmsMessageType::OTP
        );
    }

    /**
     * إرسال رسالة نصية مباشرة لمستخدم محدد بالاعتماد على رقم هاتفه المسجل.
     */
    public function sendToUser(int $userId, string $title, string $body, int $priority = 0, ?int $networkId = null, SmsMessageType|string|null $messageType = null): bool
    {
        /** @var User|null $user */
        $user = $this->userRepository->findById($userId);
        if (! $user) {
            Log::error("SMSGate Send Error: User with ID {$userId} not found.");

            return false;
        }

        if (empty($user->user_phone_number)) {
            Log::warning("SMSGate Send Skipped: User {$user->user_full_name} (ID: {$userId}) has no registered phone number.");

            return false;
        }

        $message = "{$title}\n{$body}";

        return $this->sendSms(
            phoneNumbers: $user->user_phone_number,
            message: $message,
            priority: $priority,
            recipientId: $networkId,
            messageType: $messageType
        );
    }

    /**
     * التحقق من المفتاح السيادي لتفعيل أو تعطيل الرسائل النصية في النظام.
     */
    public function isSmsEnabled(): bool
    {
        return $this->systemSettingService->getBool('sms_enabled', true);
    }

    /**
     * التحقق من سياسة تفعيل الإرسال الهرمية للشبكة ونوع الرسالة.
     */
    public function smsAllowedFor(
        ?int $networkId,
        SmsMessageType|string|null $messageType = null,
        bool $bypassMessageTypePolicy = false
    ): bool
    {
        // حظر تام لأي رسالة مجهولة أو غير محددة النوع
        if ($messageType === null) {
            return false;
        }

        $typeEnum = $messageType instanceof SmsMessageType
            ? $messageType
            : SmsMessageType::tryFrom($messageType);

        if ($typeEnum === null) {
            return false;
        }

        // مفتاح المنصة هو قاطع الطوارئ الأعلى ويمنع جميع الرسائل، بما فيها OTP والبث الإداري.
        if (! $this->isSmsEnabled()) {
            return false;
        }

        // الرسائل السيادية تتجاوز إعدادات الشبكة وأنواعها، لكنها لا تتجاوز قاطع المنصة.
        if ($typeEnum->isSovereign()) {
            return true;
        }

        // الرسائل التشغيلية تتطلب إلزامياً وجود شبكة منسوبة إليها
        if ($networkId === null) {
            return false;
        }

        /** @var NetworkSmsSetting|null $setting */
        $setting = $this->networkSmsSettingRepository->findByNetworkId($networkId);
        if ($setting === null || ! $setting->is_enabled) {
            return false;
        }

        if ($bypassMessageTypePolicy) {
            return true;
        }

        return $setting->isMessageTypeEnabled($typeEnum->value);

    }
}
