<?php

namespace App\Http\Controllers\API\V1;

use App\Enums\NetworkStatus;
use App\Http\Requests\API\V1\Membership\IndexMembershipRequest;
use App\Http\Requests\API\V1\Network\BatchPlatformNetworkIdsRequest;
use App\Http\Requests\API\V1\Network\BatchPlatformNetworkStatusRequest;
use App\Http\Requests\API\V1\Membership\RemoveMembershipRequest;
use App\Http\Requests\API\V1\Membership\StoreMembershipRequest;
use App\Http\Requests\API\V1\Membership\UpdateMembershipRoleRequest;
use App\Http\Requests\API\V1\Membership\UpdateMembershipStatusRequest;
use App\Http\Requests\API\V1\Network\UpdateNetworkRequest;
use App\Http\Requests\API\V1\Network\UpdatePlatformNetworkStatusRequest;
use App\Http\Resources\API\V1\Membership\WorkspaceMembershipResource;
use App\Http\Resources\API\V1\Network\NetworkResource;
use App\Http\Resources\API\V1\RBAC\RoleResource;
use App\Models\Network;
use App\Services\NetworkMembershipService;
use App\Services\SystemLoggerService;
use App\Services\NetworkService;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Platform-only network and network-membership administration.
 *
 * These endpoints deliberately use a separate permission namespace from
 * tenant membership permissions. They never grant platform identities
 * operational membership privileges.
 */
class PlatformNetworkManagementController extends BaseController
{
    public function __construct(
        private readonly NetworkService $networkService,
        private readonly NetworkMembershipService $membershipService
    ) {}

    public function updateNetwork(UpdateNetworkRequest $request, int $id): JsonResponse
    {
        try {
            $network = $this->networkService->findById($id);
            if (! $network) {
                return $this->errorResponse('الشبكة غير موجودة في النظام.', [], 404);
            }

            $trackedFields = [
                'network_name',
                'network_email',
                'network_address',
                'governorate_id',
                'directorate_id',
                'network_profile_logo',
            ];
            $oldValues = array_intersect_key($network->getAttributes(), array_flip($trackedFields));
            $updated = $this->networkService->update($id, $request);
            $newValues = array_intersect_key($updated->getAttributes(), array_flip($trackedFields));

            SystemLoggerService::log(
                module: 'networks',
                action: 'platform_updated',
                entityType: 'Network',
                entityId: (int) $network->network_id,
                oldData: $oldValues,
                newData: $newValues,
                userId: $this->currentUserId(false)
            );

            return $this->successResponse(
                'تم تحديث بيانات الشبكة من لوحة المنصة بنجاح.',
                new NetworkResource($updated)
            );
        } catch (ValidationException $exception) {
            return $this->validationErrorResponse($exception);
        } catch (Exception $exception) {
            return $this->errorResponse('تعذر تحديث بيانات الشبكة: '.$exception->getMessage(), [], 422);
        }
    }

    public function updateStatus(UpdatePlatformNetworkStatusRequest $request, int $id): JsonResponse
    {
        try {
            $status = NetworkStatus::from($request->validated('status'));
            $network = $this->networkService->setPlatformStatus(
                $id,
                $status,
                $this->currentUserId(false),
                $request->validated('reason')
            );

            return $this->successResponse(
                'تم تحديث حالة الشبكة وتوثيق القرار الإداري.',
                new NetworkResource($network)
            );
        } catch (ModelNotFoundException) {
            return $this->errorResponse('الشبكة غير موجودة في النظام.', [], 404);
        } catch (ValidationException $exception) {
            return $this->validationErrorResponse($exception);
        } catch (Exception $exception) {
            return $this->errorResponse('تعذر تغيير حالة الشبكة: '.$exception->getMessage(), [], 422);
        }
    }

    public function destroyNetwork(int $id): JsonResponse
    {
        try {
            $network = $this->networkService->findById($id);
            if (! $network) {
                return $this->errorResponse('الشبكة غير موجودة في النظام.', [], 404);
            }

            $deleted = $this->networkService->delete($id);
            if (! $deleted) {
                return $this->errorResponse('تعذر نقل الشبكة إلى سلة المحذوفات.', [], 422);
            }

            $trashedNetwork = Network::withTrashed()->find($id);
            SystemLoggerService::log(
                module: 'networks',
                action: 'platform_soft_deleted',
                entityType: 'Network',
                entityId: $id,
                oldData: [
                    'network_name' => $network->network_name,
                    'status' => $network->status instanceof NetworkStatus
                        ? $network->status->value
                        : $network->status,
                ],
                newData: [
                    'deleted_at' => $trashedNetwork?->deleted_at?->toIso8601String(),
                ],
                userId: $this->currentUserId(false)
            );

            return $this->successResponse('تم نقل الشبكة إلى سلة المحذوفات بنجاح.');
        } catch (Exception $exception) {
            return $this->errorResponse('تعذر حذف الشبكة: '.$exception->getMessage(), [], 422);
        }
    }

    public function restoreNetwork(int $id): JsonResponse
    {
        try {
            $trashedNetwork = Network::withTrashed()->find($id);
            if (! $trashedNetwork || ! $trashedNetwork->trashed()) {
                return $this->errorResponse('الشبكة غير موجودة في سلة المحذوفات.', [], 404);
            }

            $restored = $this->networkService->restore($id);
            if (! $restored) {
                return $this->errorResponse('الشبكة غير موجودة في سلة المحذوفات.', [], 404);
            }

            $restoredNetwork = Network::query()->find($id);
            SystemLoggerService::log(
                module: 'networks',
                action: 'platform_restored',
                entityType: 'Network',
                entityId: $id,
                oldData: [
                    'deleted_at' => $trashedNetwork->deleted_at?->toIso8601String(),
                ],
                newData: [
                    'deleted_at' => null,
                    'status' => $restoredNetwork?->status instanceof NetworkStatus
                        ? $restoredNetwork->status->value
                        : $restoredNetwork?->status,
                ],
                userId: $this->currentUserId(false)
            );

            return $this->successResponse('تمت استعادة الشبكة بنجاح.');
        } catch (Exception $exception) {
            return $this->errorResponse('تعذر استعادة الشبكة: '.$exception->getMessage(), [], 422);
        }
    }

    public function bulkUpdateStatus(BatchPlatformNetworkStatusRequest $request): JsonResponse
    {
        try {
            $updated = $this->networkService->bulkSetPlatformStatus(
                $request->getIds(),
                NetworkStatus::from($request->validated('status')),
                $this->currentUserId(false),
                $request->validated('reason')
            );

            return $this->successResponse('تم تنفيذ تغيير الحالة على جميع الشبكات المحددة وتوثيق النتائج.', [
                'updated_count' => count($updated),
                'network_ids' => array_map(
                    static fn (Network $network): int => (int) $network->network_id,
                    $updated
                ),
                'status' => $request->validated('status'),
            ]);
        } catch (ValidationException $exception) {
            return $this->validationErrorResponse($exception);
        } catch (Exception $exception) {
            return $this->errorResponse('تعذر تغيير حالات الشبكات المحددة: '.$exception->getMessage(), [], 422);
        }
    }

    public function bulkDeleteNetworks(BatchPlatformNetworkIdsRequest $request): JsonResponse
    {
        try {
            $count = $this->networkService->bulkDeleteForPlatform(
                $request->getIds(),
                $this->currentUserId(false)
            );

            return $this->successResponse('تم نقل جميع الشبكات المحددة إلى سلة المحذوفات.', [
                'deleted_count' => $count,
                'network_ids' => $request->getIds(),
            ]);
        } catch (ValidationException $exception) {
            return $this->validationErrorResponse($exception);
        } catch (Exception $exception) {
            return $this->errorResponse('تعذر حذف مجموعة الشبكات: '.$exception->getMessage(), [], 422);
        }
    }

    public function bulkRestoreNetworks(BatchPlatformNetworkIdsRequest $request): JsonResponse
    {
        try {
            $count = $this->networkService->bulkRestoreForPlatform(
                $request->getIds(),
                $this->currentUserId(false)
            );

            return $this->successResponse('تمت استعادة جميع الشبكات المحددة من سلة المحذوفات.', [
                'restored_count' => $count,
                'network_ids' => $request->getIds(),
            ]);
        } catch (ValidationException $exception) {
            return $this->validationErrorResponse($exception);
        } catch (Exception $exception) {
            return $this->errorResponse('تعذرت استعادة مجموعة الشبكات: '.$exception->getMessage(), [], 422);
        }
    }

    public function members(IndexMembershipRequest $request, int $networkId): JsonResponse
    {
        try {
            $actorId = $this->currentUserId(false);
            $filters = $request->validated();
            $members = $this->membershipService->getMembers($networkId, $actorId, $filters, true);
            $summary = $this->membershipService->getMembersSummary($networkId, $actorId, true);

            return $this->successResponse(
                'تم استرجاع أعضاء الشبكة من نطاق المنصة بنجاح.',
                WorkspaceMembershipResource::collection($members),
                200,
                ['summary' => $summary]
            );
        } catch (ValidationException $exception) {
            return $this->validationErrorResponse($exception);
        } catch (Exception $exception) {
            return $this->errorResponse('تعذر جلب أعضاء الشبكة: '.$exception->getMessage(), [], 422);
        }
    }

    public function assignableRoles(int $networkId): JsonResponse
    {
        try {
            $roles = $this->membershipService->getAssignableRoles(
                $networkId,
                $this->currentUserId(false),
                true
            );

            return $this->successResponse(
                'تم استرجاع الأدوار التشغيلية القابلة للإسناد بنجاح.',
                RoleResource::collection($roles)
            );
        } catch (ValidationException $exception) {
            return $this->validationErrorResponse($exception);
        } catch (Exception $exception) {
            return $this->errorResponse('تعذر جلب أدوار أعضاء الشبكة: '.$exception->getMessage(), [], 422);
        }
    }

    public function storeMember(StoreMembershipRequest $request, int $networkId): JsonResponse
    {
        try {
            $validated = $request->validated();
            $member = $this->membershipService->addMember(
                $networkId,
                $validated['user_phone_number'],
                (int) $validated['role_id'],
                $this->currentUserId(false),
                $validated['status'] ?? 'ACTIVE',
                true
            );

            return $this->successResponse(
                'تمت إضافة العضو إلى الشبكة من لوحة المنصة.',
                new WorkspaceMembershipResource($member->load(['user', 'role'])),
                201
            );
        } catch (ValidationException $exception) {
            return $this->validationErrorResponse($exception);
        } catch (Exception $exception) {
            return $this->errorResponse('تعذرت إضافة العضو إلى الشبكة: '.$exception->getMessage(), [], 422);
        }
    }

    public function updateMemberRole(UpdateMembershipRoleRequest $request, int $networkId, int $userId): JsonResponse
    {
        try {
            $validated = $request->validated();
            $member = $this->membershipService->updateRole(
                $networkId,
                $userId,
                (int) $validated['role_id'],
                $this->currentUserId(false),
                $validated['reason'] ?? null,
                true
            );

            return $this->successResponse(
                'تم تحديث دور عضو الشبكة بنجاح.',
                new WorkspaceMembershipResource($member->load(['user', 'role']))
            );
        } catch (ValidationException $exception) {
            return $this->validationErrorResponse($exception);
        } catch (Exception $exception) {
            return $this->errorResponse('تعذر تحديث دور العضو: '.$exception->getMessage(), [], 422);
        }
    }

    public function updateMemberStatus(UpdateMembershipStatusRequest $request, int $networkId, int $userId): JsonResponse
    {
        try {
            $validated = $request->validated();
            $member = $this->membershipService->updateStatus(
                $networkId,
                $userId,
                $validated['status'],
                $this->currentUserId(false),
                $validated['reason'] ?? null,
                true
            );

            return $this->successResponse(
                'تم تحديث حالة عضوية المستخدم بنجاح.',
                new WorkspaceMembershipResource($member->load(['user', 'role']))
            );
        } catch (ValidationException $exception) {
            return $this->validationErrorResponse($exception);
        } catch (Exception $exception) {
            return $this->errorResponse('تعذر تحديث حالة العضوية: '.$exception->getMessage(), [], 422);
        }
    }

    public function removeMember(RemoveMembershipRequest $request, int $networkId, int $userId): JsonResponse
    {
        try {
            $reason = $request->validated('reason');
            $removed = $this->membershipService->removeMember(
                $networkId,
                $userId,
                $this->currentUserId(false),
                $reason,
                true
            );

            if (! $removed) {
                return $this->errorResponse('تعذر إنهاء عضوية المستخدم في الشبكة.', [], 422);
            }

            return $this->successResponse('تم إنهاء عضوية المستخدم في الشبكة بنجاح.');
        } catch (ValidationException $exception) {
            return $this->validationErrorResponse($exception);
        } catch (Exception $exception) {
            return $this->errorResponse('تعذر إنهاء عضوية المستخدم: '.$exception->getMessage(), [], 422);
        }
    }
}
