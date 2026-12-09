<?php

namespace App\Services;

use App\Enums\NetworkStatus;
use App\Enums\RoleKey;
use App\Enums\RoleScope;
use App\Enums\NotificationType;
use App\Enums\SmsMessageType;
use App\Enums\UserDeviceStatus;
use App\Enums\UserStatus;
use App\Http\Requests\API\V1\Network\StoreNetworkRequest;
use App\Http\Requests\API\V1\Network\UpdateNetworkRequest;
use App\Interfaces\NetworkRepositoryInterface;
use App\Interfaces\NetworkSmsSettingRepositoryInterface;
use App\Interfaces\NetworkWalletRepositoryInterface;
use App\Interfaces\UserDeviceRepositoryInterface;
use App\Interfaces\UserRepositoryInterface;
use App\Models\Network;
use App\Models\NetworkUser;
use App\Models\NetworkMembershipAuditLog;
use App\Models\Role;
use App\Services\Support\FileUploadService;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * خدمة إدارة مزودي الشبكات والاعتمادات (Enterprise Network Service).
 *
 * تتولى كافة العمليات المنطقية لمزودي الشبكات:
 * 1. استرجاع والبحث والترقيم لمزودي الشبكات عبر مستودع NetworkRepository.
 * 2. إنشاء وتحديث بيانات الشبكات ورفع وإدارة الشعارات الرسمية.
 * 3. الحذف المؤقت (Soft Delete) والاستعادة والحذف النهائي والعمليات المجمعة (Bulk Operations).
 * 4. إدارة معاملات الاعتماد والموافقة (Approve) والرفض (Reject) وتوزيع وظائف الإشعارات.
 * 5. التوثيق الأمني التلقائي لكافة الحركات عبر BaseRepository.
 */
class NetworkService
{
    public function __construct(
        protected NetworkRepositoryInterface $networkRepository,
        protected UserRepositoryInterface $userRepository,
        protected UserDeviceRepositoryInterface $userDeviceRepository,
        protected FileUploadService $fileUploadService,
        protected NotificationService $notificationService,
        protected NetworkWalletRepositoryInterface $networkWalletRepository,
        protected NetworkSmsSettingRepositoryInterface $networkSmsSettingRepository,
    ) {
    }

    /**
     * جلب قائمة مزودي الشبكات مع تطبيق الفلاتر والبحث والترقيم.
     */
    public function getFiltered(array $filters = [], array $relations = ['owner', 'governorate', 'directorate', 'wallet']): Collection|CursorPaginator
    {
        return $this->networkRepository->getFiltered($filters, $relations);
    }

    /**
     * تحديث رقم الهاتف لجميع الشبكات التي يمتلكها المستخدم (owner_id).
     */
    public function syncPhoneForUser(int $ownerId, string $phone): int
    {
        return $this->networkRepository->syncPhoneForUser($ownerId, $phone);
    }

    /**
     * البحث عن شبكة عبر المعرف.
     */
    public function findById(int $id, array $relations = ['owner', 'governorate', 'directorate', 'wallet']): ?Network
    {
        try {
            $network = $this->networkRepository->findById($id);

            return !empty($relations) ? $network->load($relations) : $network;
        } catch (ModelNotFoundException) {
            return null;
        }
    }

    /**
     * إنشاء شبكة جديدة إدارياً.
     */
    public function create(StoreNetworkRequest|array $request, ?int $ownerId = null, ?UploadedFile $logo = null): Network
    {
        if ($request instanceof StoreNetworkRequest) {
            $logo = $request->file('network_profile_logo') ?? $request->file('network_logo');
            $data = $request->safe()->only([
                'network_name',
                'governorate_id',
                'directorate_id',
                'network_email',
                'network_address',
            ]);
        } else {
            $data = array_intersect_key($request, array_flip([
                'network_name',
                'governorate_id',
                'directorate_id',
                'network_email',
                'network_address',
            ]));
        }

        $resolvedOwnerId = $ownerId ?? (auth()->id() ? (int) auth()->id() : null);
        if (!$resolvedOwnerId) {
            throw ValidationException::withMessages([
                'owner_id' => ['تعذر تحديد مالك الشبكة من المستخدم المصادق عليه.'],
            ]);
        }

        $owner = $this->userRepository->findById($resolvedOwnerId);
        if (!$owner) {
            throw ValidationException::withMessages([
                'owner_id' => ['مالك الشبكة المحدد غير موجود بالنظام.'],
            ]);
        }
        $owner->ensureActive();

        $ownerScope = $owner->role_scope instanceof RoleScope
            ? $owner->role_scope->value
            : $owner->role_scope;
        if ($ownerScope === RoleScope::PLATFORM->value) {
            throw ValidationException::withMessages([
                'owner_id' => ['حسابات المنصة لا يمكنها امتلاك كيانات تشغيلية عبر هذا المسار.'],
            ]);
        }

        $ownerRole = Role::query()
            ->byKey(RoleKey::NETWORK_OWNER)
            ->where('scope', RoleScope::NETWORK->value)
            ->active()
            ->first();

        if (!$ownerRole) {
            throw new \RuntimeException('تعذر العثور على دور مالك الشبكة التشغيلي النشط.');
        }

        $data['owner_id'] = $owner->user_id;
        $data['network_phone_number'] = (string) $owner->user_phone_number;
        $data['status'] = NetworkStatus::PENDING;

        return DB::transaction(function () use ($data, $logo, $owner, $ownerRole): Network {
            if ($logo) {
                $data['network_profile_logo'] = $this->fileUploadService->uploadFile($logo, 'networks/logos');
            }

            $network = $this->networkRepository->create($data);

            $membership = NetworkUser::query()->create([
                'network_id' => $network->network_id,
                'user_id' => $owner->user_id,
                'role_id' => $ownerRole->role_id,
                'status' => 'ACTIVE',
                'last_event_seq' => 1,
            ]);

            NetworkMembershipAuditLog::query()->create([
                'network_id' => $network->network_id,
                'user_id' => $owner->user_id,
                'event_seq' => 1,
                'action' => 'OWNER_ASSIGNED',
                'actor_id' => $owner->user_id,
                'old_state' => null,
                'new_state' => [
                    'role_id' => $membership->role_id,
                    'status' => $membership->status,
                ],
                'created_at' => now('Asia/Aden'),
            ]);

            return $network->load(['governorate', 'directorate', 'owner']);
        });
    }

    /**
     * تحديث بيانات شبكة قائمة.
     */
    public function update(int $id, UpdateNetworkRequest|array $request, ?UploadedFile $logo = null): Network
    {
        try {
            $network = $this->networkRepository->findById($id);
        } catch (ModelNotFoundException) {
            throw ValidationException::withMessages([
                'network_id' => ['الشبكة المحددة غير موجودة في النظام.'],
            ]);
        }

        $removeLogo = false;

        if ($request instanceof UpdateNetworkRequest) {
            $logo = $request->file('network_profile_logo') ?? $request->file('network_logo');
            $removeLogo = array_key_exists('network_logo', $request->all()) && $logo === null;
            $data = array_filter([
                'network_name' => $request->network_name,
                'governorate_id' => $request->governorate_id !== null ? (int) $request->governorate_id : null,
                'directorate_id' => $request->directorate_id !== null ? (int) $request->directorate_id : null,
                'network_email' => $request->network_email,
                'network_address' => $request->network_address,
            ], fn($value) => $value !== null);
        } else {
            $removeLogo = array_key_exists('network_logo', $request) && $request['network_logo'] === null;
            $data = array_intersect_key($request, array_flip(["network_name", "governorate_id", "directorate_id", "network_email", "network_address"]));
        }

        $oldLogoPath = null;

        $updatedNetwork = DB::transaction(function () use ($network, $data, $logo, $removeLogo, &$oldLogoPath) {
            if ($logo) {
                $data['network_profile_logo'] = $this->fileUploadService->replaceFile(
                    $logo,
                    $network->network_profile_logo,
                    'networks/logos'
                );
            } elseif ($removeLogo && ! empty($network->network_profile_logo)) {
                $oldLogoPath = $network->network_profile_logo;
                $data['network_profile_logo'] = null;
            }

            $this->networkRepository->update($network->network_id, $data);
            $network->refresh();

            if ($oldLogoPath !== null) {
                DB::afterCommit(function () use ($oldLogoPath): void {
                    $this->fileUploadService->deleteFile($oldLogoPath);
                });
            }

            return $network->load(['governorate', 'directorate']);
        });

        return $updatedNetwork;
    }

    /**
     * الحذف المؤقت لمزود شبكة.
     */
    public function delete(int $id): bool
    {
        try {
            $network = $this->networkRepository->findById($id);
        } catch (ModelNotFoundException) {
            return false;
        }

        return DB::transaction(function () use ($network) {
            return $this->networkRepository->delete($network->network_id);
        });
    }

    /**
     * استرجاع الشبكات المحذوفة مؤقتاً.
     */
    public function getTrashed(int $perPage = 15): CursorPaginator
    {
        return $this->networkRepository->getTrashed($perPage);
    }

    public function getTrashedFiltered(array $filters = []): Collection|CursorPaginator
    {
        return $this->networkRepository->getTrashedFiltered(
            $filters,
            ['governorate', 'directorate', 'wallet']
        );
    }

    /**
     * استعادة شبكة محذوفة مؤقتاً.
     */
    public function restore(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            return $this->networkRepository->restore($id);
        });
    }

    /**
     * الحذف النهائي لشبكة من قاعدة البيانات.
     */
    public function forceDelete(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            return $this->networkRepository->forceDelete($id);
        });
    }

    /**
     * حذف مجمع لعدة شبكات.
     *
     * @param  array<int, int>  $ids
     */
    public function bulkDelete(array $ids): int
    {
        return DB::transaction(function () use ($ids) {
            return $this->networkRepository->bulkDelete($ids);
        });
    }

    /**
     * استعادة مجمعة لعدة شبكات من سلة المحذوفات.
     *
     * @param  array<int, int>  $ids
     */
    public function bulkRestore(array $ids): int
    {
        return DB::transaction(function () use ($ids) {
            return $this->networkRepository->bulkRestore($ids);
        });
    }

    /**
     * حذف نهائي مجمع لعدة شبكات.
     *
     * @param  array<int, int>  $ids
     */
    public function bulkForceDelete(array $ids): int
    {
        return DB::transaction(function () use ($ids) {
            return $this->networkRepository->bulkForceDelete($ids);
        });
    }

    /**
     * الموافقة على طلب مزود شبكة وتفعيل الحساب والأجهزة وإشعار المستخدم.
     */
    /**
     * Apply an explicitly authorized platform lifecycle transition.
     *
     * INACTIVE is the reversible operational pause state. Removing a ban
     * returns the network to INACTIVE; reactivation is a separate decision.
     */
    public function setPlatformStatus(int $id, NetworkStatus $targetStatus, int $adminUserId, string $reason): Network
    {
        return DB::transaction(function () use ($id, $targetStatus, $adminUserId, $reason): Network {
            $network = Network::query()->lockForUpdate()->findOrFail($id);

            return $this->applyPlatformStatus($network, $targetStatus, $adminUserId, $reason);
        });
    }

    /**
     * Apply one lifecycle transition atomically to a platform-selected group.
     *
     * All rows are locked in primary-key order. A single invalid transition
     * rolls back the entire batch so the UI never reports a partially applied
     * status change.
     *
     * @param array<int, int> $ids
     * @return array<int, Network>
     */
    public function bulkSetPlatformStatus(
        array $ids,
        NetworkStatus $targetStatus,
        int $adminUserId,
        string $reason
    ): array {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids, SORT_NUMERIC);

        return DB::transaction(function () use ($ids, $targetStatus, $adminUserId, $reason): array {
            $networks = Network::query()
                ->whereIn('network_id', $ids)
                ->orderBy('network_id')
                ->lockForUpdate()
                ->get();

            if ($networks->count() !== count($ids)) {
                throw ValidationException::withMessages([
                    'ids' => ['تحتوي المجموعة على شبكة غير موجودة أو محذوفة مؤقتاً. لم يتم تطبيق أي تغيير.'],
                ]);
            }

            $updated = [];
            foreach ($networks as $network) {
                $updated[] = $this->applyPlatformStatus($network, $targetStatus, $adminUserId, $reason);
            }

            SystemLoggerService::log(
                module: 'networks',
                action: 'platform_bulk_status_changed',
                entityType: 'Network',
                newData: [
                    'network_ids' => $ids,
                    'status' => $targetStatus->value,
                    'reason' => $reason,
                    'updated_count' => count($updated),
                ],
                userId: $adminUserId
            );

            return $updated;
        });
    }

    /**
     * Soft-delete an explicitly selected group within platform scope.
     *
     * @param array<int, int> $ids
     */
    public function bulkDeleteForPlatform(array $ids, int $adminUserId): int
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids, SORT_NUMERIC);

        return DB::transaction(function () use ($ids, $adminUserId): int {
            $networks = Network::query()
                ->whereIn('network_id', $ids)
                ->orderBy('network_id')
                ->lockForUpdate()
                ->get();

            if ($networks->count() !== count($ids)) {
                throw ValidationException::withMessages([
                    'ids' => ['تحتوي المجموعة على شبكة غير موجودة أو محذوفة مسبقاً. لم يتم حذف أي شبكة.'],
                ]);
            }

            $count = $this->networkRepository->bulkDelete($ids);
            if ($count !== count($ids)) {
                throw ValidationException::withMessages([
                    'ids' => ['تعذر حذف جميع الشبكات المحددة. تم التراجع عن العملية بالكامل.'],
                ]);
            }

            SystemLoggerService::log(
                module: 'networks',
                action: 'platform_bulk_soft_deleted',
                entityType: 'Network',
                oldData: ['network_ids' => $ids],
                newData: ['deleted_count' => $count],
                userId: $adminUserId
            );

            return $count;
        });
    }

    /**
     * Restore an explicitly selected group from the network trash.
     *
     * @param array<int, int> $ids
     */
    public function bulkRestoreForPlatform(array $ids, int $adminUserId): int
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids, SORT_NUMERIC);

        return DB::transaction(function () use ($ids, $adminUserId): int {
            $networks = Network::onlyTrashed()
                ->whereIn('network_id', $ids)
                ->orderBy('network_id')
                ->lockForUpdate()
                ->get();

            if ($networks->count() !== count($ids)) {
                throw ValidationException::withMessages([
                    'ids' => ['يجب أن تكون جميع الشبكات المحددة موجودة في سلة المحذوفات. لم تتم الاستعادة.'],
                ]);
            }

            $count = $this->networkRepository->bulkRestore($ids);
            if ($count !== count($ids)) {
                throw ValidationException::withMessages([
                    'ids' => ['تعذرت استعادة جميع الشبكات المحددة. تم التراجع عن العملية بالكامل.'],
                ]);
            }

            SystemLoggerService::log(
                module: 'networks',
                action: 'platform_bulk_restored',
                entityType: 'Network',
                newData: ['network_ids' => $ids, 'restored_count' => $count],
                userId: $adminUserId
            );

            return $count;
        });
    }

    private function applyPlatformStatus(
        Network $network,
        NetworkStatus $targetStatus,
        int $adminUserId,
        string $reason
    ): Network {
        $currentStatus = $network->status;

        if ($currentStatus === $targetStatus) {
            return $network->load(['governorate', 'directorate', 'owner']);
        }

        $allowed = match ($targetStatus) {
            NetworkStatus::INACTIVE => in_array($currentStatus, [
                NetworkStatus::ACTIVE,
                NetworkStatus::BANNED,
            ], true),
            NetworkStatus::ACTIVE => $currentStatus === NetworkStatus::INACTIVE,
            NetworkStatus::BANNED => in_array($currentStatus, [
                NetworkStatus::ACTIVE,
                NetworkStatus::INACTIVE,
            ], true),
            NetworkStatus::PENDING, NetworkStatus::REJECTED => false,
        };

        if (! $allowed) {
            throw ValidationException::withMessages([
                'status' => ['انتقال الحالة المطلوب غير مسموح. يجب معالجة طلبات التسجيل عبر مسار الاعتماد أو الرفض. لم يتم تطبيق المجموعة.'],
            ]);
        }

        $oldStatus = $currentStatus->value;
        $network->update(['status' => $targetStatus]);

        SystemLoggerService::log(
            module: 'networks',
            action: 'platform_status_changed',
            entityType: 'Network',
            entityId: (int) $network->network_id,
            oldData: ['status' => $oldStatus],
            newData: [
                'status' => $targetStatus->value,
                'reason' => $reason,
                'transition' => $oldStatus.'>'.$targetStatus->value,
            ],
            userId: $adminUserId
        );

        return $network->fresh()->load(['governorate', 'directorate', 'owner']);
    }

    public function approve(int $id, int $adminUserId): Network
    {
        return DB::transaction(function () use ($id, $adminUserId) {
            try {
                $network = $this->networkRepository->findById($id);
            } catch (ModelNotFoundException) {
                throw ValidationException::withMessages([
                    'network_id' => ['الشبكة المحددة غير موجودة في النظام.'],
                ]);
            }

            $this->networkRepository->update($network->network_id, [
                'status' => NetworkStatus::ACTIVE,
                'approved_by' => $adminUserId,
                'approved_at' => now('Asia/Aden'),
                'rejected_by' => null,
                'rejected_at' => null,
                'rejection_reason' => null,
            ]);

            $network->refresh();

            // 1. إنشاء محفظة مالية للشبكة برصيد 0.00 تلقائياً إذا لم تكن موجودة مسبقاً
            $wallet = $this->networkWalletRepository->findByNetworkId($network->network_id);
            if (!$wallet) {
                $this->networkWalletRepository->create([
                    'network_id' => $network->network_id,
                    'wallet_balance' => 0.00,
                    'opening_balance_source' => 'INITIAL',
                    'currency_code' => 'YER',
                    'status' => true,
                ]);
            }

            // 2. لا تبدأ التجربة أو الاشتراك عند اعتماد الشبكة؛ تتم هذه العملية حصراً عبر محرك Billing.

            // 3. إنشاء إعدادات الرسائل النصية للشبكة مع تعطيلها افتراضياً حتى يفعّلها مالك الشبكة.
            $this->networkSmsSettingRepository->getOrCreateForNetwork($network->network_id);

            // تفعيل المستخدم والجهاز المرتبط بمالك الشبكة
            $user = $network->owner;
            if ($user) {
                $this->userRepository->update($user->user_id, ['status' => UserStatus::ACTIVE]);
                $devices = $this->userDeviceRepository->getDevicesForUser($user->user_id);
                foreach ($devices as $device) {
                    $this->userDeviceRepository->setDeviceStatus($device->device_id, UserDeviceStatus::ACTIVE);
                }

                $this->notificationService->sendDirect(
                    userId: (int) $user->user_id,
                    type: NotificationType::NETWORK_APPROVED,
                    title: '✅ تمت الموافقة على طلب تسجيل الشبكة',
                    message: "🎊 تهانينا! تمت الموافقة على طلب تسجيل ({$network->network_name}) وتفعيل حسابكم بنجاح. يمكنكم الآن تسجيل الدخول إلى النظام والبدء باستخدام خدمات NetSales. 🚀",
                    inApp: true,
                    push: true,
                    sms: true,
                    email: true,
                    networkId: $network->network_id,
                    smsMessageType: SmsMessageType::ADMIN_BROADCAST,
                    emailSubject: '✅ تمت الموافقة على طلب تسجيل الشبكة - NetSales'
                );
            }

            return $network->load(['governorate', 'directorate', 'owner']);
        });
    }

    /**
     * رفض طلب مزود شبكة وتوثيق السبب وإشعار المستخدم.
     */
    public function reject(int $id, int $adminUserId, string $reason): Network
    {
        return DB::transaction(function () use ($id, $adminUserId, $reason) {
            try {
                $network = $this->networkRepository->findById($id);
            } catch (ModelNotFoundException) {
                throw ValidationException::withMessages([
                    'network_id' => ['الشبكة المحددة غير موجودة في النظام.'],
                ]);
            }

            $this->networkRepository->update($network->network_id, [
                'status' => NetworkStatus::REJECTED,
                'rejected_by' => $adminUserId,
                'rejected_at' => now('Asia/Aden'),
                'rejection_reason' => $reason,
            ]);

            $network->refresh();

            $user = $network->owner;
            if ($user) {
                $this->notificationService->sendDirect(
                    userId: (int) $user->user_id,
                    type: NotificationType::NETWORK_REJECTED,
                    title: 'تم رفض طلب تسجيل شبكتكم',
                    message: "نأسف لإبلاغكم بأنه تم رفض طلب تسجيل شبكة {$network->network_name}. السبب: {$reason}",
                    inApp: true,
                    push: true,
                    sms: true,
                    email: false,
                    networkId: $network->network_id,
                    smsMessageType: SmsMessageType::ADMIN_BROADCAST
                );
            }

            return $network->load(['governorate', 'directorate']);
        });
    }
}
