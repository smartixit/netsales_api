<?php

namespace App\Http\Controllers\API\V1;

use App\Enums\RoleScope;
use App\Http\Requests\API\V1\System\StoreSecurityBanRequest;
use App\Http\Resources\API\V1\System\SecurityBanResource;
use App\Http\Resources\API\V1\User\UserDeviceResource;
use App\Http\Resources\API\V1\User\UserSessionResource;
use App\Models\Network;
use App\Models\NetworkUser;
use App\Models\SecurityBan;
use App\Models\UserDevice;
use App\Models\UserSession;
use App\Services\SecurityService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use OpenApi\Attributes as OA;

/**
 * Platform-scoped security administration for operational network members.
 *
 * Unlike the global platform-user security routes, every operation here is
 * anchored to one existing NETWORK membership. Resource IDs are checked
 * against both the member and network path before the shared security service
 * is allowed to mutate them.
 */
#[OA\Tag(name: 'Platform Network Member Security', description: 'إدارة الجلسات والأجهزة والحظر الأمني لأعضاء الشبكات من نطاق المنصة')]
class PlatformNetworkMemberSecurityController extends BaseController
{
    public function __construct(
        private readonly SecurityService $securityService,
    ) {}

    #[OA\Get(path: '/api/v1/platform/networks/{networkId}/members/{userId}/security/sessions', summary: 'عرض جلسات عضو الشبكة', tags: ['Platform Network Member Security'], operationId: 'platformNetworkMemberSecuritySessions', parameters: [
            new OA\Parameter(name: 'networkId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'userId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ], responses: [new OA\Response(response: 200, description: 'تم استرجاع الجلسات'), new OA\Response(response: 404, description: 'الشبكة أو العضوية غير موجودة'), new OA\Response(response: 403, description: 'غير مصرح')])]
    public function sessions(int $networkId, int $userId): JsonResponse
    {
        if (($response = $this->memberNotFound($networkId, $userId)) !== null) {
            return $response;
        }

        try {
            return $this->successResponse(
                'تم استرجاع جلسات عضو الشبكة.',
                UserSessionResource::collection(
                    $this->securityService->getUserSessions($userId)
                )
            );
        } catch (Exception $exception) {
            return $this->errorResponse(
                'تعذر جلب جلسات عضو الشبكة: '.$exception->getMessage(),
                [],
                422
            );
        }
    }

    #[OA\Get(path: '/api/v1/platform/networks/{networkId}/members/{userId}/security/devices', summary: 'عرض أجهزة عضو الشبكة وسجل حظرها', tags: ['Platform Network Member Security'], operationId: 'platformNetworkMemberSecurityDevices', parameters: [
            new OA\Parameter(name: 'networkId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'userId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ], responses: [new OA\Response(response: 200, description: 'تم استرجاع الأجهزة'), new OA\Response(response: 404, description: 'الشبكة أو العضوية غير موجودة'), new OA\Response(response: 403, description: 'غير مصرح')])]
    public function devices(int $networkId, int $userId): JsonResponse
    {
        if (($response = $this->memberNotFound($networkId, $userId)) !== null) {
            return $response;
        }

        try {
            return $this->successResponse(
                'تم استرجاع أجهزة عضو الشبكة.',
                UserDeviceResource::collection(
                    $this->securityService->getUserDevices($userId)
                )
            );
        } catch (Exception $exception) {
            return $this->errorResponse(
                'تعذر جلب أجهزة عضو الشبكة: '.$exception->getMessage(),
                [],
                422
            );
        }
    }

    #[OA\Get(path: '/api/v1/platform/networks/{networkId}/members/{userId}/security/bans', summary: 'عرض سجل الحظر الأمني لعضو الشبكة', tags: ['Platform Network Member Security'], operationId: 'platformNetworkMemberSecurityBans', parameters: [
            new OA\Parameter(name: 'networkId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'userId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ], responses: [new OA\Response(response: 200, description: 'تم استرجاع سجل الحظر'), new OA\Response(response: 404, description: 'الشبكة أو العضوية غير موجودة'), new OA\Response(response: 403, description: 'غير مصرح')])]
    public function bans(int $networkId, int $userId): JsonResponse
    {
        if (($response = $this->memberNotFound($networkId, $userId)) !== null) {
            return $response;
        }

        try {
            return $this->successResponse(
                'تم استرجاع سجل الحظر الأمني لعضو الشبكة.',
                SecurityBanResource::collection(
                    $this->securityService->getUserBans($userId)
                )
            );
        } catch (Exception $exception) {
            return $this->errorResponse(
                'تعذر جلب سجل حظر عضو الشبكة: '.$exception->getMessage(),
                [],
                422
            );
        }
    }

    #[OA\Post(path: '/api/v1/platform/networks/{networkId}/members/{userId}/security/ban', summary: 'حظر حساب عضو الشبكة', tags: ['Platform Network Member Security'], operationId: 'platformNetworkMemberSecurityBanUser', parameters: [
            new OA\Parameter(name: 'networkId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'userId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['user_id', 'ban_type', 'ban_reason'], properties: [new OA\Property(property: 'user_id', type: 'integer'), new OA\Property(property: 'ban_type', type: 'string', enum: ['PERMANENT', 'TEMPORARY']), new OA\Property(property: 'ban_reason', type: 'string', maxLength: 255), new OA\Property(property: 'end_at', type: 'string', format: 'date-time')])), responses: [new OA\Response(response: 200, description: 'تم حظر العضو'), new OA\Response(response: 404, description: 'العضوية غير موجودة'), new OA\Response(response: 422, description: 'بيانات الحظر غير صالحة')])]
    public function banMember(
        StoreSecurityBanRequest $request,
        int $networkId,
        int $userId
    ): JsonResponse {
        if (($response = $this->memberNotFound($networkId, $userId)) !== null) {
            return $response;
        }

        if ((int) $request->validated('user_id') !== $userId) {
            return $this->errorResponse('المستخدم المحدد لا يطابق عضو الشبكة.', [], 404);
        }

        try {
            $ban = $this->securityService->banUser(
                $request,
                $this->currentUserId(false)
            );

            return $this->successResponse(
                'تم تطبيق الحظر الأمني على عضو الشبكة وإبطال جلساته.',
                new SecurityBanResource($ban)
            );
        } catch (ValidationException $exception) {
            return $this->validationErrorResponse($exception);
        } catch (Exception $exception) {
            return $this->errorResponse(
                'تعذر تطبيق الحظر الأمني على عضو الشبكة: '.$exception->getMessage(),
                [],
                422
            );
        }
    }

    #[OA\Post(path: '/api/v1/platform/networks/{networkId}/members/{userId}/security/devices/{deviceId}/ban', summary: 'حظر جهاز عضو الشبكة', tags: ['Platform Network Member Security'], operationId: 'platformNetworkMemberSecurityBanDevice', parameters: [new OA\Parameter(name: 'networkId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'userId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'deviceId', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['user_id', 'device_id', 'ban_type', 'ban_reason'], properties: [new OA\Property(property: 'user_id', type: 'integer'), new OA\Property(property: 'ban_type', type: 'string', enum: ['PERMANENT', 'TEMPORARY']), new OA\Property(property: 'ban_reason', type: 'string', maxLength: 255), new OA\Property(property: 'end_at', type: 'string', format: 'date-time')])), responses: [new OA\Response(response: 200, description: 'تم حظر الجهاز'), new OA\Response(response: 404, description: 'الجهاز لا يتبع العضو المحدد'), new OA\Response(response: 422, description: 'بيانات الحظر غير صالحة')])]
    public function banDevice(
        StoreSecurityBanRequest $request,
        int $networkId,
        int $userId,
        int $deviceId
    ): JsonResponse {
        if (($response = $this->memberNotFound($networkId, $userId)) !== null) {
            return $response;
        }

        $device = UserDevice::query()
            ->where('device_id', $deviceId)
            ->where('user_id', $userId)
            ->first();

        if (! $device || (int) $request->validated('user_id') !== $userId
            || (int) $request->validated('device_id') !== $deviceId) {
            return $this->errorResponse('الجهاز المحدد لا يتبع عضو الشبكة.', [], 404);
        }

        try {
            $ban = $this->securityService->banDevice(
                $request,
                $this->currentUserId(false)
            );

            return $this->successResponse(
                'تم تطبيق الحظر الأمني على جهاز عضو الشبكة.',
                new SecurityBanResource($ban)
            );
        } catch (ValidationException $exception) {
            return $this->validationErrorResponse($exception);
        } catch (Exception $exception) {
            return $this->errorResponse(
                'تعذر تطبيق الحظر الأمني على الجهاز: '.$exception->getMessage(),
                [],
                422
            );
        }
    }

    #[OA\Post(path: '/api/v1/platform/networks/{networkId}/members/{userId}/security/sessions/{sessionId}/terminate', summary: 'إنهاء جلسة عضو الشبكة', tags: ['Platform Network Member Security'], operationId: 'platformNetworkMemberSecurityTerminateSession', parameters: [new OA\Parameter(name: 'networkId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'userId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'sessionId', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'تم إنهاء الجلسة'), new OA\Response(response: 404, description: 'الجلسة لا تتبع العضو'), new OA\Response(response: 403, description: 'غير مصرح')])]
    public function terminateSession(
        int $networkId,
        int $userId,
        int $sessionId
    ): JsonResponse {
        if (($response = $this->memberNotFound($networkId, $userId)) !== null) {
            return $response;
        }

        if (! UserSession::query()
            ->where('session_id', $sessionId)
            ->where('user_id', $userId)
            ->exists()) {
            return $this->errorResponse('الجلسة المحددة لا تتبع عضو الشبكة.', [], 404);
        }

        try {
            $this->securityService->terminateSession(
                $sessionId,
                $this->currentUserId(false)
            );

            return $this->successResponse('تم إنهاء جلسة عضو الشبكة بنجاح.');
        } catch (ValidationException $exception) {
            return $this->validationErrorResponse($exception);
        } catch (Exception $exception) {
            return $this->errorResponse(
                'تعذر إنهاء جلسة عضو الشبكة: '.$exception->getMessage(),
                [],
                422
            );
        }
    }

    #[OA\Delete(path: '/api/v1/platform/networks/{networkId}/members/{userId}/security/user-bans/{banId}', summary: 'رفع الحظر عن عضو الشبكة', tags: ['Platform Network Member Security'], operationId: 'platformNetworkMemberSecurityUnbanUser', parameters: [new OA\Parameter(name: 'networkId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'userId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'banId', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'تم رفع الحظر'), new OA\Response(response: 404, description: 'سجل الحظر لا يتبع العضو'), new OA\Response(response: 422, description: 'تعذر رفع الحظر')])]
    public function unbanMember(
        int $networkId,
        int $userId,
        int $banId
    ): JsonResponse {
        if (($response = $this->memberNotFound($networkId, $userId)) !== null) {
            return $response;
        }

        if (! SecurityBan::query()
            ->where('ban_id', $banId)
            ->where('user_id', $userId)
            ->exists()) {
            return $this->errorResponse('سجل الحظر المحدد لا يتبع عضو الشبكة.', [], 404);
        }

        try {
            $this->securityService->unbanUser(
                $banId,
                $this->currentUserId(false)
            );

            return $this->successResponse('تم رفع الحظر عن عضو الشبكة مع الاحتفاظ بسجل القرار.');
        } catch (ValidationException $exception) {
            return $this->validationErrorResponse($exception);
        } catch (Exception $exception) {
            return $this->errorResponse(
                'تعذر رفع الحظر عن عضو الشبكة: '.$exception->getMessage(),
                [],
                422
            );
        }
    }

    #[OA\Delete(path: '/api/v1/platform/networks/{networkId}/members/{userId}/security/device-bans/{banId}', summary: 'رفع الحظر عن جهاز عضو الشبكة', tags: ['Platform Network Member Security'], operationId: 'platformNetworkMemberSecurityUnbanDevice', parameters: [new OA\Parameter(name: 'networkId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'userId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'banId', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'تم رفع الحظر عن الجهاز'), new OA\Response(response: 404, description: 'سجل حظر الجهاز لا يتبع العضو'), new OA\Response(response: 422, description: 'تعذر رفع الحظر')])]
    public function unbanDevice(
        int $networkId,
        int $userId,
        int $banId
    ): JsonResponse {
        if (($response = $this->memberNotFound($networkId, $userId)) !== null) {
            return $response;
        }

        $ban = SecurityBan::query()
            ->with('device')
            ->where('ban_id', $banId)
            ->whereNotNull('device_id')
            ->first();

        if (! $ban || (int) $ban->device?->user_id !== $userId) {
            return $this->errorResponse('سجل حظر الجهاز المحدد لا يتبع عضو الشبكة.', [], 404);
        }

        try {
            $this->securityService->unbanDevice(
                $banId,
                $this->currentUserId(false)
            );

            return $this->successResponse('تم رفع الحظر عن جهاز عضو الشبكة مع الاحتفاظ بسجل القرار.');
        } catch (ValidationException $exception) {
            return $this->validationErrorResponse($exception);
        } catch (Exception $exception) {
            return $this->errorResponse(
                'تعذر رفع الحظر عن الجهاز: '.$exception->getMessage(),
                [],
                422
            );
        }
    }

    private function memberNotFound(int $networkId, int $userId): ?JsonResponse
    {
        $networkExists = Network::query()->whereKey($networkId)->exists();
        if (! $networkExists) {
            return $this->errorResponse('الشبكة غير موجودة في النظام.', [], 404);
        }

        $membership = NetworkUser::query()
            ->with(['user.role', 'role'])
            ->where('network_id', $networkId)
            ->where('user_id', $userId)
            ->first();

        if (! $membership
            || ! $membership->user
            || $membership->role?->scope !== RoleScope::NETWORK
            || $membership->user->role?->scope === RoleScope::PLATFORM) {
            return $this->errorResponse('عضو الشبكة غير موجود ضمن هذا النطاق.', [], 404);
        }

        return null;
    }
}
