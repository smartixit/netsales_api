<?php

namespace App\Http\Controllers\API\V1;

use App\Http\Requests\API\V1\Network\TestNetworkSmsRequest;
use App\Http\Requests\API\V1\Network\UpdateNetworkSmsSettingRequest;
use App\Services\NetworkSmsSettingService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use OpenApi\Attributes as OA;

/**
 * متحكم إدارة إعدادات وبوابات الرسائل للشبكات (Strict Lean Controller).
 */
#[OA\Tag(name: 'Network SMS Settings', description: 'إدارة إعدادات وبوابات الرسائل النصية المخصصة لكل شبكة')]
class NetworkSmsSettingController extends BaseController
{
    public function __construct(
        protected NetworkSmsSettingService $smsSettingService
    ) {}

    /**
     * حالة خدمة الرسائل: المفتاح العام وملخص كل شبكة
     */
    #[OA\Get(
        path: '/api/v1/sms-settings', summary: 'index', tags: ['SMS Settings'], operationId: 'sms_settings_index',
        responses: [new OA\Response(response: 200, description: 'تم تنفيذ العملية بنجاح'), new OA\Response(response: 401, description: 'غير مصادق عليه'), new OA\Response(response: 403, description: 'غير مصرح'), new OA\Response(response: 404, description: 'المورد غير موجود'), new OA\Response(response: 422, description: 'بيانات غير صالحة')]
    )]
    public function index(Request $request): JsonResponse
    {
        try {
            $overview = $this->smsSettingService->getOverview((int) $request->user()->user_id);

            return $this->successResponse('تم جلب إعدادات الرسائل النصية بنجاح.', $overview);
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (Exception $e) {
            return $this->errorResponse('رسالة الخطأ: '.$e->getMessage(), [], 422);
        }
    }

    /**
     * تفعيل أو تعطيل الرسائل لجميع شبكات مزود الشبكة
     */
    #[OA\Put(
        path: '/api/v1/sms-settings/global', summary: 'updateGlobal', tags: ['SMS Settings'], operationId: 'sms_settings_updateGlobal',
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(mediaType: 'application/json', schema: new OA\Schema(type: 'object', required: ['enabled'], properties: [new OA\Property(property: 'enabled', type: 'boolean')]))),
        responses: [new OA\Response(response: 200, description: 'تم تنفيذ العملية بنجاح'), new OA\Response(response: 401, description: 'غير مصادق عليه'), new OA\Response(response: 403, description: 'غير مصرح'), new OA\Response(response: 404, description: 'المورد غير موجود'), new OA\Response(response: 422, description: 'بيانات غير صالحة')]
    )]
    public function updateGlobal(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate(['enabled' => ['required', 'boolean']]);
            $enabled = (bool) $validated['enabled'];
            $result = $this->smsSettingService->updateGlobal((int) $request->user()->user_id, $enabled);

            return $this->successResponse(
                $enabled
                    ? 'تم تفعيل خدمة الرسائل النصية لجميع الشبكات.'
                    : 'تم إيقاف الرسائل النصية لجميع شبكاتك.',
                $result
            );
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (Exception $e) {
            return $this->errorResponse('رسالة الخطأ: '.$e->getMessage(), [], 422);
        }
    }

    /**
     * جلب تفاصيل إعدادات الرسائل النصية لشبكة محددة (البوابة، الأنواع، والحالة)
     */
    #[OA\Get(
        path: '/api/v1/sms-settings/networks/{id}', summary: 'show', tags: ['SMS Settings'], operationId: 'sms_settings_show',
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'تم تنفيذ العملية بنجاح'), new OA\Response(response: 401, description: 'غير مصادق عليه'), new OA\Response(response: 403, description: 'غير مصرح'), new OA\Response(response: 404, description: 'المورد غير موجود'), new OA\Response(response: 422, description: 'بيانات غير صالحة')]
    )]
    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $details = $this->smsSettingService->getByNetworkId($id, (int) $request->user()->user_id);

            return $this->successResponse('تم جلب إعدادات رسائل الشبكة بنجاح.', $details);
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (Exception $e) {
            return $this->errorResponse('رسالة الخطأ: '.$e->getMessage(), [], 422);
        }
    }

    /**
     * تحديث كامل لإعدادات رسائل الشبكة وبوابتها الخاصة أو العامة
     */
    #[OA\Put(
        path: '/api/v1/sms-settings/networks/{id}', summary: 'update', tags: ['SMS Settings'], operationId: 'sms_settings_update',
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: false, content: new OA\MediaType(mediaType: 'application/json', schema: new OA\Schema(type: 'object', properties: [new OA\Property(property: 'is_enabled', type: 'boolean'), new OA\Property(property: 'notify_receipt', type: 'boolean'), new OA\Property(property: 'notify_payment', type: 'boolean'), new OA\Property(property: 'notify_pos_withdraw', type: 'boolean'), new OA\Property(property: 'notify_expense', type: 'boolean'), new OA\Property(property: 'notify_sale_invoice', type: 'boolean'), new OA\Property(property: 'notify_voucher_request', type: 'boolean'), new OA\Property(property: 'notify_low_balance', type: 'boolean'), new OA\Property(property: 'notify_daily_summary', type: 'boolean'), new OA\Property(property: 'notify_monthly_summary', type: 'boolean'), new OA\Property(property: 'server_type', type: 'string'), new OA\Property(property: 'base_url', type: 'string'), new OA\Property(property: 'auth_type', type: 'string'), new OA\Property(property: 'api_token', type: 'string'), new OA\Property(property: 'refresh_token', type: 'string'), new OA\Property(property: 'username', type: 'string'), new OA\Property(property: 'password', type: 'string'), new OA\Property(property: 'device_id', type: 'string'), new OA\Property(property: 'sim_number', type: 'integer'), new OA\Property(property: 'skip_phone_validation', type: 'boolean'), new OA\Property(property: 'device_active_within', type: 'integer')]))),
        responses: [new OA\Response(response: 200, description: 'تم تنفيذ العملية بنجاح'), new OA\Response(response: 401, description: 'غير مصادق عليه'), new OA\Response(response: 403, description: 'غير مصرح'), new OA\Response(response: 404, description: 'المورد غير موجود'), new OA\Response(response: 422, description: 'بيانات غير صالحة')]
    )]
    public function update(UpdateNetworkSmsSettingRequest $request, int $id): JsonResponse
    {
        try {
            $updated = $this->smsSettingService->updateForNetwork($id, (int) $request->user()->user_id, $request);

            return $this->successResponse('تم حفظ إعدادات الرسائل النصية للشبكة بنجاح.', $updated);
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (Exception $e) {
            return $this->errorResponse('رسالة الخطأ: '.$e->getMessage(), [], 422);
        }
    }

    /**
     * إرسال رسالة نصية تجريبية للتحقق من سلامة ربط بوابة الشبكة
     */
    /**
     * Change the gateway selected for a network. This endpoint is PLATFORM-only.
     */
    #[OA\Put(
        path: '/api/v1/platform/sms-settings/networks/{id}/gateway',
        summary: 'تحديد بوابة الرسائل للشبكة من مسؤول المنصة',
        tags: ['Platform SMS Settings'],
        operationId: 'platform_sms_settings_update_gateway',
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'application/json',
                schema: new OA\Schema(
                    type: 'object',
                    required: ['use_custom_gateway'],
                    properties: [new OA\Property(property: 'use_custom_gateway', type: 'boolean')]
                )
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'تم تحديث بوابة الرسائل'),
            new OA\Response(response: 401, description: 'غير مصادق عليه'),
            new OA\Response(response: 403, description: 'هذه العملية لمسؤول المنصة فقط'),
            new OA\Response(response: 404, description: 'الشبكة غير موجودة'),
            new OA\Response(response: 422, description: 'بيانات غير صالحة')
        ]
    )]
    public function updateGatewayMode(Request $request, int $id): JsonResponse
    {
        try {
            $validated = $request->validate([
                'use_custom_gateway' => ['required', 'boolean'],
            ]);

            $updated = $this->smsSettingService->updateGatewayModeAsPlatformAdmin(
                $id,
                (bool) $validated['use_custom_gateway'],
                (int) $request->user()->user_id,
                $request->ip(),
                $request->userAgent()
            );

            return $this->successResponse('تم تحديث بوابة الرسائل المعتمدة للشبكة بنجاح.', $updated);
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (Exception $e) {
            return $this->errorResponse('تعذر تحديث بوابة الرسائل للشبكة.', [], 422);
        }
    }

    #[OA\Post(
        path: '/api/v1/sms-settings/networks/{id}/test', summary: 'test', tags: ['SMS Settings'], operationId: 'sms_settings_test',
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(mediaType: 'application/json', schema: new OA\Schema(type: 'object', required: ['phone_number'], properties: [new OA\Property(property: 'phone_number', type: 'string'), new OA\Property(property: 'message', type: 'string')]))),
        responses: [new OA\Response(response: 200, description: 'تم تنفيذ العملية بنجاح'), new OA\Response(response: 401, description: 'غير مصادق عليه'), new OA\Response(response: 403, description: 'غير مصرح'), new OA\Response(response: 404, description: 'المورد غير موجود'), new OA\Response(response: 422, description: 'بيانات غير صالحة')]
    )]
    public function test(TestNetworkSmsRequest $request, int $id): JsonResponse
    {
        try {
            $result = $this->smsSettingService->testSmsForNetwork($id, (int) $request->user()->user_id, $request);

            return $this->successResponse('تم إرسال الرسالة النصية التجريبية بنجاح.', $result);
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (Exception $e) {
            return $this->errorResponse('رسالة الخطأ: '.$e->getMessage(), [], 400);
        }
    }
}
