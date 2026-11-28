<?php

namespace App\Services;

use App\Enums\RoleScope;
use App\Enums\UserStatus;
use App\Http\Requests\API\V1\User\StoreUserRequest;
use App\Http\Requests\API\V1\User\UpdateUserRequest;
use App\Interfaces\UserRepositoryInterface;
use App\Models\Permission;
use App\Models\User;
use App\Services\Support\FileUploadService;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * خدمة إدارة المستخدمين والعمليات الإدارية (Enterprise User Service).
 *
 * تتولى كافة العمليات الإدارية للمستخدمين:
 * 1. إنشاء الحسابات وتشفير كلمات المرور والتحقق من الصلاحيات.
 * 2. إدارة وتحديث الملفات الشخصية والصور الرمزية (Avatars).
 * 3. الحذف المؤقت (Soft Delete) والاستعادة والحذف النهائي والعمليات المجمعة (Bulk Operations).
 * 4. مزامنة وتخصيص الصلاحيات المباشرة للمستخدمين.
 * 5. التوثيق الأمني التلقائي لكافة الحركات عبر BaseRepository.
 */
class UserService
{
    public function __construct(
        protected UserRepositoryInterface $userRepository,
        protected FileUploadService $fileUploadService,
        protected SessionValidatorService $sessionValidatorService,
        protected NetworkService $networkService,
        protected PosService $posService,
        protected PlatformAdminContinuityService $platformAdminContinuityService,
    ) {}

    /**
     * جلب قائمة المستخدمين مع تطبيق الفلاتر والبحث والترقيم.
     */
    public function getFiltered(array $filters = [], array $relations = ['role', 'permissions']): Collection|CursorPaginator
    {
        return $this->userRepository->getFiltered($filters, $relations);
    }

    /**
     * البحث عن مستخدم عبر معرفه مع تحميل العلاقات المطلوبة.
     */
    public function findById(int $id, array $relations = ['role', 'devices', 'permissions', 'securityBans']): ?User
    {
        try {
            $user = $this->userRepository->findById($id);

            return ! empty($relations) ? $user->load($relations) : $user;
        } catch (ModelNotFoundException) {
            return null;
        }
    }

    /**
     * إنشاء مستخدم جديد وتشفير كلمة المرور ورفع الصورة الرمزية إن وجدت.
     */
    public function create(StoreUserRequest|array $request, ?UploadedFile $avatar = null): User
    {
        if ($request instanceof StoreUserRequest) {
            $avatar = $request->file('user_profile_logo') ?? $request->file('profile_picture');
            $data = [
                'role_id' => (int) $request->role_id,
                'user_full_name' => (string) $request->user_full_name,
                'user_phone_number' => (string) $request->user_phone_number,
                'user_email' => $request->user_email,
                'user_password' => (string) $request->user_password,
                'user_2fa_enabled' => (bool) $request->user_2fa_enabled,
                'status' => $request->status ?? UserStatus::ACTIVE,
            ];
        } else {
            $data = $request;
        }

        return DB::transaction(function () use ($data, $avatar) {
            if (isset($data['role_id']) && $this->platformAdminContinuityService->isSuperAdminRoleId((int) $data['role_id'])) {
                $this->platformAdminContinuityService->lockSuperAdminRole();
            }
            if ($avatar) {
                $data['user_profile_logo'] = $this->fileUploadService->uploadProfilePicture($avatar, 'users/avatars');
            }

            if (! empty($data['user_password'])) {
                $data['user_password'] = Hash::make($data['user_password']);
            }

            $user = $this->userRepository->createForScope($data, RoleScope::PLATFORM);

            return $user->load(['role', 'permissions']);
        });
    }

    /**
     * تحديث بيانات المستخدم القائم ورفع الصورة واستبدالها إن وجدت.
     */
    public function update(int $id, UpdateUserRequest|array $request, ?UploadedFile $avatar = null): User
    {
        try {
            $user = $this->userRepository->findById($id);
        } catch (ModelNotFoundException) {
            throw ValidationException::withMessages([
                'user_id' => ['المستخدم المحدد غير موجود في النظام.'],
            ]);
        }

        if ($request instanceof UpdateUserRequest) {
            $avatar = $request->file('user_profile_logo') ?? $request->file('profile_picture');
            $data = array_filter([
                'role_id' => $request->role_id !== null ? (int) $request->role_id : null,
                'user_full_name' => $request->user_full_name,
                'user_phone_number' => $request->user_phone_number,
                'user_email' => $request->user_email,
                'user_password' => $request->user_password,
                'user_2fa_enabled' => $request->user_2fa_enabled !== null ? (bool) $request->user_2fa_enabled : null,
            ], fn ($value) => $value !== null);
        } else {
            $data = $request;
        }

        return DB::transaction(function () use ($user, $data, $avatar) {
            if (isset($data['role_id']) && (int) $data['role_id'] !== (int) $user->role_id) {
                $adminRole = $this->platformAdminContinuityService->lockSuperAdminRole();
                $lockedUser = User::query()->lockForUpdate()->findOrFail($user->user_id);
                $this->platformAdminContinuityService->assertMutationIsSafe($adminRole, $lockedUser, (int) $data['role_id']);
            }
            if ($avatar) {
                $data['user_profile_logo'] = $this->fileUploadService->replaceFile(
                    $avatar,
                    $user->user_profile_logo,
                    'users/avatars',
                    null,
                    'avatar'
                );
            }

            if (! empty($data['user_password'])) {
                $data['user_password'] = Hash::make($data['user_password']);
            } else {
                unset($data['user_password']);
            }

            $this->userRepository->update($user->user_id, $data);
            // Synchronize related phone numbers directly after user update
            if (isset($data['user_phone_number'])) {
                $this->networkService->syncPhoneForUser($user->user_id, $data['user_phone_number']);
                $this->posService->syncPhoneForUser($user->user_id, $data['user_phone_number']);
            }
            $user->refresh();

            return $user->load(['role', 'permissions']);
        });
    }

    /**
     * تحديث حالة حساب مستخدم غير محظور.
     */
    public function updateStatus(int $userId, UserStatus $status): User
    {
        try {
            $user = $this->userRepository->findById($userId);
        } catch (ModelNotFoundException) {
            throw ValidationException::withMessages([
                'user_id' => ['المستخدم المحدد غير موجود في النظام.'],
            ]);
        }

        if ($user->status === UserStatus::BANNED) {
            throw ValidationException::withMessages([
                'status' => ['لا يمكن تغيير حالة حساب محظور قبل رفع الحظر الأمني.'],
            ]);
        }

        return DB::transaction(function () use ($user, $userId, $status) {
            $adminRole = $this->platformAdminContinuityService->lockSuperAdminRole();
            $lockedUser = User::query()->lockForUpdate()->findOrFail($userId);
            $this->platformAdminContinuityService->assertMutationIsSafe($adminRole, $lockedUser, nextStatus: $status);
            $oldStatus = $user->status instanceof UserStatus ? $user->status->value : (string) $user->status;
            $this->userRepository->setStatus($userId, $status);

            if ($status !== UserStatus::ACTIVE) {
                $this->sessionValidatorService->invalidateAllUserSessions($userId);
            }

            SystemLoggerService::log(
                module: 'users',
                action: 'status_updated',
                entityType: 'User',
                entityId: $userId,
                oldData: ['status' => $oldStatus],
                newData: ['status' => $status->value]
            );

            return $user->fresh(['role', 'permissions']);
        });
    }

    /**
     * الحذف المؤقت لمستخدم مع إبطال كافة جلساته المفتوحة.
     */
    public function delete(int $id): bool
    {
        try {
            $user = $this->userRepository->findById($id);
        } catch (ModelNotFoundException) {
            return false;
        }

        return DB::transaction(function () use ($id) {
            $adminRole = $this->platformAdminContinuityService->lockSuperAdminRole();
            $lockedUser = User::query()->lockForUpdate()->findOrFail($id);
            $this->platformAdminContinuityService->assertMutationIsSafe($adminRole, $lockedUser, willBeDeleted: true);
            $this->sessionValidatorService->invalidateAllUserSessions($id);

            return $this->userRepository->delete($id);
        });
    }

    /**
     * استعادة مستخدم محذوف مؤقتاً.
     */
    public function restore(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            return $this->userRepository->restore($id);
        });
    }

    /**
     * الحذف النهائي للمستخدم من قاعدة البيانات مع حذف صورته.
     */
    public function forceDelete(int $id): bool
    {
        $user = $this->userRepository->findTrashedById($id);
        if (! $user) {
            try {
                $user = $this->userRepository->findById($id);
            } catch (ModelNotFoundException) {
                return false;
            }
        }

        if (! $user) {
            return false;
        }

        return DB::transaction(function () use ($user, $id) {
            $adminRole = $this->platformAdminContinuityService->lockSuperAdminRole();
            $lockedUser = User::withTrashed()->lockForUpdate()->findOrFail($id);
            $this->platformAdminContinuityService->assertMutationIsSafe($adminRole, $lockedUser, willBeDeleted: true);
            $this->sessionValidatorService->invalidateAllUserSessions($id);

            if ($user->user_profile_logo) {
                $this->fileUploadService->deleteFile($user->user_profile_logo);
            }

            return $this->userRepository->forceDelete($id);
        });
    }

    /**
     * الحذف المؤقت لمجموعة مستخدمين (Bulk Delete).
     *
     * @param  array<int, int>  $ids
     */
    public function bulkDelete(array $ids): int
    {
        return DB::transaction(function () use ($ids) {
            $adminRole = $this->platformAdminContinuityService->lockSuperAdminRole();
            $this->platformAdminContinuityService->assertBulkMutationIsSafe($adminRole, $ids);
            foreach ($ids as $id) {
                $this->sessionValidatorService->invalidateAllUserSessions((int) $id);
            }

            return $this->userRepository->bulkDelete($ids);
        });
    }

    /**
     * استعادة مجموعة مستخدمين محذوفين مؤقتاً (Bulk Restore).
     *
     * @param  array<int, int>  $ids
     */
    public function bulkRestore(array $ids): int
    {
        return DB::transaction(function () use ($ids) {
            return $this->userRepository->bulkRestore($ids);
        });
    }

    /**
     * الحذف النهائي لمجموعة مستخدمين (Bulk Force Delete).
     *
     * @param  array<int, int>  $ids
     */
    public function bulkForceDelete(array $ids): int
    {
        return DB::transaction(function () use ($ids) {
            $adminRole = $this->platformAdminContinuityService->lockSuperAdminRole();
            $this->platformAdminContinuityService->assertBulkMutationIsSafe($adminRole, $ids);
            foreach ($ids as $id) {
                $this->sessionValidatorService->invalidateAllUserSessions((int) $id);
            }

            return $this->userRepository->bulkForceDelete($ids);
        });
    }

    /**
     * جلب المستخدمين المحذوفين مؤقتاً.
     */
    public function getTrashed(int $perPage = 15): CursorPaginator
    {
        return $this->userRepository->getTrashed($perPage);
    }

    public function getPlatformTrashed(int $perPage = 15, ?string $search = null): CursorPaginator
    {
        return $this->userRepository->getPlatformTrashed($perPage, $search);
    }

    /**
     * مزامنة الصلاحيات المباشرة للمستخدم.
     *
     * @param  array<int, int>  $permissionIds
     */
    public function syncPermissions(int $userId, array $permissionIds): User
    {
        try {
            $user = $this->userRepository->findById($userId);
        } catch (ModelNotFoundException) {
            throw ValidationException::withMessages([
                'user_id' => ['المستخدم غير موجود في النظام.'],
            ]);
        }

        // user_permissions has no network_id/pos_id columns. A direct grant
        // is therefore global and is safe only for an active PLATFORM user.
        if (! $user->isActive()
            || $user->role_scope !== RoleScope::PLATFORM->value
            || ! $user->role?->isActive()
        ) {
            throw ValidationException::withMessages([
                'user_id' => ['لا يمكن إسناد صلاحيات مباشرة لمستخدم تشغيلي. تُمنح صلاحياته عبر دور عضويته داخل الشبكة أو نقطة البيع.'],
            ]);
        }

        $permissionIds = array_values(array_unique(array_map('intval', $permissionIds)));
        $permissions = Permission::query()
            ->whereIn('permission_id', $permissionIds)
            ->where('status', true)
            ->get(['permission_id', 'permission_key']);
        $platformPermissionRegistry = app(PlatformPermissionRegistry::class);

        if ($permissions->count() !== count($permissionIds)
            || $permissions->contains(
                fn (Permission $permission): bool => ! $platformPermissionRegistry->allows($permission->permission_key)
                    || in_array(
                        $permission->permission_key,
                        PlatformPermissionRegistry::SUPER_ADMIN_ONLY_PERMISSION_KEYS,
                        true
                    )
            )
        ) {
            throw ValidationException::withMessages([
                'permissions' => ['تتضمن القائمة صلاحية غير موجودة أو معطلة أو خارج نطاق صلاحيات المنصة القابلة للإسناد المباشر. لا يجوز إسناد صلاحيات خزينة الشبكات مباشرة؛ فهي حصرية لدور SUPER_ADMIN.'],
            ]);
        }

        DB::transaction(function () use ($user, $permissionIds) {
            $this->userRepository->syncDirectPermissions($user, $permissionIds);
        });

        return $user->load(['role', 'permissions']);
    }

    /**
     * Update only the authenticated user's own public profile attributes.
     *
     * Administrative identity, access, status and credential fields are intentionally
     * excluded from this self-service operation.
     *
     * @param  array{user_full_name?: string, user_phone_number?: string, user_email?: string|null}  $data
     */
    public function updateOwnProfile(User $authenticatedUser, array $data): User
    {
        return DB::transaction(function () use ($authenticatedUser, $data): User {
            /** @var User $user */
            $user = User::query()->lockForUpdate()->findOrFail($authenticatedUser->user_id);
            if ($user->status !== UserStatus::ACTIVE) {
                throw ValidationException::withMessages([
                    'user' => ['لا يمكن تعديل الملف الشخصي لحساب غير نشط.'],
                ]);
            }

            $updates = [];
            if (array_key_exists('user_full_name', $data)) {
                $updates['user_full_name'] = trim($data['user_full_name']);
            }
            if (array_key_exists('user_phone_number', $data)) {
                $updates['user_phone_number'] = trim($data['user_phone_number']);
            }
            if (array_key_exists('user_email', $data)) {
                $email = $data['user_email'];
                $updates['user_email'] = $email === null || trim($email) === '' ? null : mb_strtolower(trim($email));
            }

            if ($updates !== []) {
                $this->userRepository->update($user->user_id, $updates);

                if (array_key_exists('user_phone_number', $updates)) {
                    $this->networkService->syncPhoneForUser($user->user_id, $updates['user_phone_number']);
                    $this->posService->syncPhoneForUser($user->user_id, $updates['user_phone_number']);
                }
            }

            return $user->fresh(['role', 'permissions']);
        });
    }

    /**
     * تحديث الصورة الشخصية للمستخدم فقط.
     */
    public function updateProfilePicture(int $userId, UploadedFile $file): string
    {
        try {
            $user = $this->userRepository->findById($userId);
        } catch (ModelNotFoundException) {
            throw ValidationException::withMessages([
                'user_id' => ['المستخدم غير موجود في النظام.'],
            ]);
        }

        $user->ensureActive();

        return DB::transaction(function () use ($user, $file) {
            $newPath = $this->fileUploadService->replaceFile(
                $file,
                $user->user_profile_logo,
                'users/avatars',
                null,
                'avatar'
            );

            $this->userRepository->update($user->user_id, [
                'user_profile_logo' => $newPath,
            ]);

            return $newPath;
        });
    }

    /**
     * حذف الصورة الشخصية للمستخدم.
     */
    public function deleteProfilePicture(int $userId): void
    {
        try {
            $user = $this->userRepository->findById($userId);
        } catch (ModelNotFoundException) {
            throw ValidationException::withMessages([
                'user_id' => ['المستخدم غير موجود في النظام.'],
            ]);
        }

        $user->ensureActive();

        DB::transaction(function () use ($user) {
            if (! empty($user->user_profile_logo)) {
                $this->fileUploadService->deleteFile($user->user_profile_logo);
            }

            $this->userRepository->update($user->user_id, [
                'user_profile_logo' => null,
            ]);
        });
    }
}
