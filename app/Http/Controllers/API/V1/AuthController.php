<?php

namespace App\Http\Controllers\API\V1;

use App\Http\Requests\API\V1\Auth\GetUserSessionsRequest;
use App\Http\Requests\API\V1\Auth\LoginRequest;
use App\Http\Requests\API\V1\Auth\RegisterNetworkRequest;
use App\Http\Requests\API\V1\Auth\RegisterPosRequest;
use App\Http\Requests\API\V1\Auth\RequestPasswordResetRequest;
use App\Http\Requests\API\V1\Auth\ResetPasswordRequest;
use App\Http\Requests\API\V1\Auth\ToggleTwoFactorRequest;
use App\Http\Requests\API\V1\Auth\UpdatePasswordRequest;
use App\Http\Requests\API\V1\Auth\UpdateOwnProfileRequest;
use App\Http\Requests\API\V1\User\UpdateProfilePictureRequest;
use App\Http\Requests\API\V1\Auth\VerifyResetOtpRequest;
use App\Http\Requests\API\V1\Auth\VerifyTwoFactorRequest;
use App\Http\Resources\API\V1\Network\NetworkResource;
use App\Http\Resources\API\V1\Pos\PosResource;
use App\Http\Resources\API\V1\User\UserDeviceResource;
use App\Http\Resources\API\V1\User\UserResource;
use App\Http\Resources\API\V1\User\UserSessionResource;
use App\Services\AuthService;
use App\Services\UserService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use OpenApi\Attributes as OA;

/**
 * متحكم المصادقة والجلسات وإدارة الحسابات (Enterprise Authentication Controller).
 *
 * يوفر دورة حياة متكاملة للمصادقة تعتمد حصرياً على ترويسة X-Session-Id وجدول user_sessions.
 */
#[OA\Tag(name: 'Auth', description: 'إدارة المصادقة والجلسات وأمان الحسابات والتسجيل وكلمات المرور')]
class AuthController extends BaseController
{
    public function __construct(
        protected AuthService $authService,
        protected UserService $userService,
    ) {}

    /**
     * تسجيل مزود شبكة جديد بحالة PENDING.
     */
    #[OA\Post(
        path: '/api/v1/auth/register-network',
        summary: 'تقديم طلب تسجيل مزود شبكة جديد',
        description: 'إنشاء شبكة جديدة وحساب مسؤول الشبكة وجهازه بحالة معلقة (PENDING) في انتظار اعتماد الإدارة.',
        tags: ['Auth'],
        requestBody: new OA\RequestBody(
            required: true,
            description: 'بيانات تسجيل مزود الشبكة وحساب المدير والجهاز بصيغة النموذج (Form Data)',
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['network_name', 'governorate_id', 'directorate_id', 'user_full_name', 'user_phone_number', 'user_password', 'device_uuid', 'fcm_token'],
                    properties: [
                        new OA\Property(property: 'network_name', type: 'string', example: 'شبكة سمارتكس'),
                        new OA\Property(property: 'governorate_id', type: 'integer', example: 1),
                        new OA\Property(property: 'directorate_id', type: 'integer', example: 1),
                        new OA\Property(property: 'network_email', type: 'string', format: 'email', example: 'network@example.com'),
                        new OA\Property(property: 'network_address', type: 'string', example: 'شارع حدة، صنعاء'),
                        new OA\Property(property: 'network_profile_logo', type: 'string', format: 'binary', description: 'شعار الشبكة'),
                        new OA\Property(property: 'user_full_name', type: 'string', example: 'حسام خالد سعيد علي'),
                        new OA\Property(property: 'user_phone_number', type: 'string', example: '772957881'),
                        new OA\Property(property: 'user_password', type: 'string', format: 'password', example: 'Secret@123'),
                        new OA\Property(property: 'user_email', type: 'string', format: 'email', example: 'admin@example.com'),
                        new OA\Property(property: 'user_profile_logo', type: 'string', format: 'binary', description: 'صورة المستخدم الشخصية'),
                        new OA\Property(property: 'device_uuid', type: 'string', example: 'SPA-251DHS'),
                        new OA\Property(property: 'device_name', type: 'string', example: 'Samsung S22'),
                        new OA\Property(property: 'device_type', type: 'string', enum: ['ANDROID', 'LINUX', 'IOS', 'WINDOWS', 'MAC'], example: 'ANDROID'),
                        new OA\Property(property: 'fcm_token', type: 'string', example: 'fcm_token_example_hash_here', description: 'رمز إشعارات FCM للجهاز'),
                    ]
                )
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'تم استلام طلب التسجيل بنجاح وهو قيد المراجعة والاعتماد'),
            new OA\Response(response: 422, description: 'خطأ في صحة البيانات المدخلة'),
            new OA\Response(response: 500, description: 'خطأ في الخادم الداخلي'),
        ]
    )]
    public function registerNetwork(RegisterNetworkRequest $request): JsonResponse
    {
        try {
            $result = $this->authService->registerNetwork($request);

            return $this->successResponse(
                $result['message'],
                [
                    'network' => new NetworkResource($result['network']),
                    'user' => new UserResource($result['user']),
                ],
                201
            );
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (Exception $e) {
            return $this->errorResponse('عذراً، تعذر تقديم طلب تسجيل الشبكة: '.$e->getMessage(), [], 422);
        }
    }

    /**
     * تسجيل نقطة بيع جديدة بحالة PENDING.
     */
    #[OA\Post(
        path: '/api/v1/auth/register-pos',
        summary: 'تقديم طلب تسجيل وكيل / نقطة بيع جديدة',
        description: 'إنشاء نقطة بيع جديدة وحساب الوكيل وجهازه بحالة معلقة (PENDING) في انتظار اعتماد الإدارة.',
        tags: ['Auth'],
        requestBody: new OA\RequestBody(
            required: true,
            description: 'بيانات تسجيل نقطة البيع وحساب الوكيل والجهاز بصيغة النموذج (Form Data)',
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['pos_name', 'governorate_id', 'directorate_id', 'user_full_name', 'user_phone_number', 'user_password', 'device_uuid', 'fcm_token'],
                    properties: [
                        new OA\Property(property: 'pos_name', type: 'string', example: 'نقطة بيع النور'),
                        new OA\Property(property: 'governorate_id', type: 'integer', example: 1),
                        new OA\Property(property: 'directorate_id', type: 'integer', example: 1),
                        new OA\Property(property: 'pos_email', type: 'string', format: 'email', example: 'pos@example.com'),
                        new OA\Property(property: 'pos_address', type: 'string', example: 'حي الصافية، صنعاء'),
                        new OA\Property(property: 'pos_profile_logo', type: 'string', format: 'binary', description: 'شعار نقطة البيع'),
                        new OA\Property(property: 'user_full_name', type: 'string', example: 'خالد عبد الله صالح'),
                        new OA\Property(property: 'user_phone_number', type: 'string', example: '771234567'),
                        new OA\Property(property: 'user_password', type: 'string', format: 'password', example: 'Secret@123'),
                        new OA\Property(property: 'user_email', type: 'string', format: 'email', example: 'pos.admin@example.com'),
                        new OA\Property(property: 'user_profile_logo', type: 'string', format: 'binary', description: 'صورة المستخدم الشخصية'),
                        new OA\Property(property: 'device_uuid', type: 'string', example: 'e5c18495-e224-57e5-b10c-7c7f95e302f1'),
                        new OA\Property(property: 'device_name', type: 'string', example: 'Sunmi V2 POS'),
                        new OA\Property(property: 'device_type', type: 'string', enum: ['ANDROID', 'LINUX', 'IOS', 'WINDOWS', 'MAC'], example: 'ANDROID'),
                        new OA\Property(property: 'fcm_token', type: 'string', example: 'fcm_token_example_hash_here', description: 'رمز إشعارات FCM للجهاز'),
                    ]
                )
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'تم استلام طلب التسجيل بنجاح وهو قيد المراجعة والاعتماد'),
            new OA\Response(response: 422, description: 'خطأ في صحة البيانات المدخلة'),
            new OA\Response(response: 500, description: 'خطأ في الخادم الداخلي'),
        ]
    )]
    public function registerPos(RegisterPosRequest $request): JsonResponse
    {
        try {
            $result = $this->authService->registerPos($request);

            return $this->successResponse(
                $result['message'],
                [
                    'pos' => new PosResource($result['pos']),
                    'user' => new UserResource($result['user']),
                ],
                201
            );
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (Exception $e) {
            return $this->errorResponse('عذراً، تعذر تقديم طلب تسجيل نقطة البيع: '.$e->getMessage(), [], 422);
        }
    }

    /**
     * تسجيل الدخول للنظام والتحقق من المستخدم والأجهزة والجلسات.
     */
    #[OA\Post(
        path: '/api/v1/auth/login',
        summary: 'تسجيل الدخول للنظام وإنشاء الجلسة',
        description: 'التحقق من بيانات الاعتماد وحالة الحساب والشبكة/نقطة البيع والاشتراك والأجهزة، وإنشاء الجلسة في user_sessions.',
        tags: ['Auth'],
        requestBody: new OA\RequestBody(
            required: true,
            description: 'بيانات تسجيل الدخول ومعلومات الجهاز بصيغة النموذج (Form Data)',
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['user_phone_number', 'user_password', 'device_uuid', 'fcm_token'],
                    properties: [
                        new OA\Property(property: 'user_phone_number', type: 'string', example: '772957881'),
                        new OA\Property(property: 'user_password', type: 'string', format: 'password', example: 'Admin@123456'),
                        new OA\Property(property: 'device_uuid', type: 'string', example: 'SPA-251DHS'),
                        new OA\Property(property: 'device_name', type: 'string', nullable: true, example: 'Chrome Browser Windows'),
                        new OA\Property(property: 'device_type', type: 'string', enum: ['ANDROID', 'LINUX', 'IOS', 'WINDOWS', 'MAC'], example: 'ANDROID'),
                        new OA\Property(property: 'fcm_token', type: 'string', example: 'fcm_token_example_hash_here', description: 'رمز إشعارات FCM للجهاز'),
                    ]
                )
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'تم تسجيل الدخول بنجاح أو طلب كود 2FA'),
            new OA\Response(response: 422, description: 'بيانات الاعتماد غير صحيحة أو الحساب معلق/محظور'),
            new OA\Response(response: 500, description: 'خطأ في الخادم الداخلي'),
        ]
    )]
    public function login(LoginRequest $request): JsonResponse
    {
        try {
            $result = $this->authService->login($request);

            if (! empty($result['require_2fa'])) {
                return $this->successResponse($result['message'], [
                    'require_2fa' => true,
                    'is_new_device' => $result['is_new_device'] ?? false,
                    'is_primary' => $result['is_primary'] ?? false,
                    'user_phone_number' => $result['user_phone_number'],
                    'device_uuid' => $result['device_uuid'] ?? $request->input('device_uuid'),
                ]);
            }

            $user = $result['user'];
            $session = $result['session'];
            $mustChangePassword = ! empty($result['require_password_change']);

            if (empty($session->plain_token)) {
                throw new \RuntimeException('Session authentication token could not be issued securely.');
            }

            return $this->successResponse(
                $mustChangePassword ? 'يرجى تغيير كلمة المرور المؤقتة لمتابعة الدخول.' : 'تم تسجيل الدخول بنجاح.',
                [
                    'session_id' => $session->plain_token,
                    'device_uuid' => (string) $session->device_uuid,
                    'require_password_change' => $mustChangePassword,
                    'user' => new UserResource($user),
                    'permissions' => $result['permissions'],
                    'workspace_roles' => $result['workspace_roles'],
                ]
            );
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (Exception $e) {
            return $this->errorResponse('عذراً، فشل تسجيل الدخول: '.$e->getMessage(), [], 422);
        }
    }

    #[OA\Post(
        path: '/api/v1/auth/login-to-dashboard',
        summary: 'تسجيل الدخول إلى لوحة تحكم المنصة',
        tags: ['Auth'],
        operationId: 'api_v1_auth_login-to-dashboard_loginToDashboard',
        requestBody: new OA\RequestBody(required: true, description: 'بيانات الطلب بصيغة multipart/form-data', content: new OA\MediaType(mediaType: 'multipart/form-data', schema: new OA\Schema(type: 'object', required: ['user_phone_number', 'user_password', 'device_uuid', 'fcm_token'], properties: [
                new OA\Property(property: 'user_phone_number', type: 'string'),
                new OA\Property(property: 'user_password', type: 'string'),
                new OA\Property(property: 'device_uuid', type: 'string'),
                new OA\Property(property: 'fcm_token', type: 'string'),
                new OA\Property(property: 'device_name', type: 'string'),
                new OA\Property(property: 'device_type', type: 'string'),
                new OA\Property(property: 'app_hash', type: 'string')
            ]))),
        responses: [
            new OA\Response(response: 200, description: 'تم تنفيذ العملية بنجاح'),
            new OA\Response(response: 401, description: 'الجلسة غير صالحة أو غير مصادق عليه'),
            new OA\Response(response: 403, description: 'لا توجد صلاحية لتنفيذ العملية'),
            new OA\Response(response: 404, description: 'المورد غير موجود'),
            new OA\Response(response: 422, description: 'بيانات الطلب غير صالحة أو تعذر تنفيذ العملية')
        ]
    )]
    public function loginToDashboard(LoginRequest $request): JsonResponse
    {
        try {
            $result = $this->authService->loginToDashboard($request);

            if (! empty($result['require_2fa'])) {
                return $this->successResponse($result['message'], [
                    'require_2fa' => true,
                    'is_new_device' => $result['is_new_device'] ?? false,
                    'is_primary' => $result['is_primary'] ?? false,
                    'user_phone_number' => $result['user_phone_number'],
                    'device_uuid' => $result['device_uuid'] ?? $request->input('device_uuid'),
                ]);
            }

            $user = $result['user'];
            $session = $result['session'];
            $mustChangePassword = ! empty($result['require_password_change']);

            if (empty($session->plain_token)) {
                throw new \RuntimeException('Session authentication token could not be issued securely.');
            }

            return $this->successResponse(
                $mustChangePassword ? 'يرجى تغيير كلمة المرور المؤقتة لمتابعة الدخول.' : 'تم تسجيل الدخول بنجاح.',
                [
                    'session_id' => $session->plain_token,
                    'device_uuid' => (string) $session->device_uuid,
                    'require_password_change' => $mustChangePassword,
                    'user' => new UserResource($user),
                    'permissions' => $result['permissions'],
                    'workspace_roles' => $result['workspace_roles'],
                ]
            );
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (Exception $e) {
            return $this->errorResponse('عذراً، فشل تسجيل الدخول: '.$e->getMessage(), [], 422);
        }
    }

    /**
     * إتمام التحقق الثنائي أو تأكيد ربط الجهاز الجديد وإنشاء الجلسة.
     */
    #[OA\Post(
        path: '/api/v1/auth/2fa/verify',
        summary: 'التحقق من كود OTP وإتمام الدخول للأجهزة الجديدة',
        tags: ['Auth'],
        requestBody: new OA\RequestBody(
            required: true,
            description: 'بيانات التحقق الثنائي OTP وتأكيد الجهاز بصيغة النموذج (Form Data)',
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['user_phone_number', 'otp', 'device_uuid', 'fcm_token'],
                    properties: [
                        new OA\Property(property: 'user_phone_number', type: 'string', example: '772957881'),
                        new OA\Property(property: 'otp', type: 'string', example: '123456'),
                        new OA\Property(property: 'device_uuid', type: 'string', example: 'SPA-251DHS'),
                        new OA\Property(property: 'device_name', type: 'string', nullable: true, example: 'Samsung S22'),
                        new OA\Property(property: 'device_type', type: 'string', enum: ['ANDROID', 'LINUX', 'IOS', 'WINDOWS', 'MAC'], example: 'ANDROID'),
                        new OA\Property(property: 'fcm_token', type: 'string', example: 'fcm_token_example_hash_here', description: 'رمز إشعارات FCM للجهاز'),
                    ]
                )
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'تم التحقق بنجاح وإنشاء الجلسة'),
            new OA\Response(response: 422, description: 'كود التحقق غير صحيح أو منتهي'),
        ]
    )]
    public function verifyTwoFactor(VerifyTwoFactorRequest $request): JsonResponse
    {
        try {
            $result = $this->authService->verifyTwoFactor($request);
            $session = $result['session'];
            $mustChangePassword = ! empty($result['require_password_change']);

            if (empty($session->plain_token)) {
                throw new \RuntimeException('Session authentication token could not be issued securely.');
            }

            return $this->successResponse(
                $mustChangePassword ? 'تم التحقق بنجاح. يرجى تغيير كلمة المرور المؤقتة.' : 'تم التحقق بنجاح وإنشاء جلسة الدخول.',
                [
                    'session_id' => $session->plain_token,
                    'device_uuid' => (string) $session->device_uuid,
                    'require_password_change' => $mustChangePassword,
                    'user' => new UserResource($result['user']),
                    'permissions' => $result['permissions'],
                    'workspace_roles' => $result['workspace_roles'],
                ]
            );
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (Exception $e) {
            return $this->errorResponse('فشل التحقق من كود الـ OTP: '.$e->getMessage(), [], 422);
        }
    }

    /**
     * جلب بيانات الحساب الحالي والصلاحيات.
     */
    #[OA\Get(
        path: '/api/v1/auth/me',
        summary: 'جلب بيانات الملف الشخصي للمستخدم الحالي',
        security: [['sessionAuth' => []]],
        tags: ['Auth'],
        responses: [
            new OA\Response(response: 200, description: 'بيانات الحساب الحالي والصلاحيات'),
            new OA\Response(response: 401, description: 'غير مصادق عليه'),
        ]
    )]
    public function me(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if (! $user) {
            return $this->errorResponse('غير مصادق عليه.', [], 401);
        }

        $result = $this->authService->me($user);

        return $this->successResponse('تم جلب بيانات الملف الشخصي بنجاح.', [
            'user' => new UserResource($result['user']),
            'is_super_admin' => $result['is_super_admin'],
            'role_key' => $result['role_key'],
            'permissions' => $result['permissions'],
            'workspace_roles' => $result['workspace_roles'],
        ]);
    }

    /**
     * تسجيل الخروج وإنهاء الجلسة الحالية.
     */
    #[OA\Post(
        path: '/api/v1/auth/logout',
        summary: 'تسجيل الخروج وإنهاء الجلسة الحالية',
        security: [['sessionAuth' => []]],
        tags: ['Auth'],
        responses: [
            new OA\Response(response: 200, description: 'تم تسجيل الخروج بنجاح'),
        ]
    )]
    public function logout(Request $request): JsonResponse
    {
        try {
            $user = $this->currentUser();
            $sessionId = (int) $request->attributes->get('session_id');
            $deviceUuid = (string) ($request->header('X-Device-Uuid') ?: $request->header('X-Device-Id') ?: $request->input('device_uuid'));

            if (empty($deviceUuid)) {
                return $this->errorResponse('معرف الجهاز مطلوب لتسجيل الخروج.', [], 422);
            }

            if ($user) {
                $this->authService->logout($user, $sessionId, $deviceUuid);
            }

            return $this->successResponse('تم تسجيل الخروج بنجاح.');
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (Exception $e) {
            return $this->errorResponse('فشل تسجيل الخروج: '.$e->getMessage(), [], 422);
        }
    }

    /**
     * تسجيل الخروج من كافة الأجهزة الأخرى.
     */
    #[OA\Post(
        path: '/api/v1/auth/logout-other-devices',
        summary: 'تسجيل الخروج من كافة الأجهزة الأخرى',
        security: [['sessionAuth' => []]],
        tags: ['Auth'],
        responses: [
            new OA\Response(response: 200, description: 'تم إنهاء كافة الجلسات الأخرى'),
        ]
    )]
    public function logoutOtherDevices(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        $currentSessionId = (int) $request->attributes->get('session_id');

        if (! $user || ! $currentSessionId) {
            return $this->errorResponse('غير مصادق عليه.', [], 401);
        }

        $count = $this->authService->logoutOtherDevices($user, $currentSessionId);

        return $this->successResponse("تم تسجيل الخروج من {$count} جلسة نشطة أخرى بنجاح.");
    }

    /**
     * طلب استعادة كلمة المرور عبر الرمز المؤقت.
     */
    #[OA\Post(
        path: '/api/v1/auth/password/request-reset',
        summary: 'طلب إرسال رمز استعادة كلمة المرور عبر الهاتف',
        tags: ['Auth'],
        requestBody: new OA\RequestBody(
            required: true,
            description: 'رقم هاتف المستخدم لطلب استعادة كلمة المرور بصيغة النموذج (Form Data)',
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['user_phone_number'],
                    properties: [
                        new OA\Property(property: 'user_phone_number', type: 'string', example: '772957881'),
                    ]
                )
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'تم إرسال رمز التحقق بنجاح'),
        ]
    )]
    public function requestPasswordReset(RequestPasswordResetRequest $request): JsonResponse
    {
        try {
            $this->authService->requestPasswordReset($request);

            return $this->successResponse('تم إرسال رمز التحقق إلى رقم هاتفك بنجاح.');
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (Exception $e) {
            return $this->errorResponse('فشل إرسال كود الاستعادة: '.$e->getMessage(), [], 422);
        }
    }

    /**
     * التحقق من رمز استعادة كلمة المرور.
     */
    #[OA\Post(
        path: '/api/v1/auth/password/verify-otp',
        summary: 'التحقق من صحة كود استعادة كلمة المرور',
        tags: ['Auth'],
        requestBody: new OA\RequestBody(
            required: true,
            description: 'التحقق من رمز OTP لاستعادة كلمة المرور بصيغة النموذج (Form Data)',
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['user_phone_number', 'otp'],
                    properties: [
                        new OA\Property(property: 'user_phone_number', type: 'string', example: '772957881'),
                        new OA\Property(property: 'otp', type: 'string', example: '123456'),
                    ]
                )
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'كود التحقق صحيح'),
        ]
    )]
    public function verifyResetOtp(VerifyResetOtpRequest $request): JsonResponse
    {
        try {
            $result = $this->authService->verifyResetOtp($request);

            return $this->successResponse($result['message'] ?? 'تم التحقق بنجاح وإرسال كلمة المرور المؤقتة الجديدة إلى هاتفك عبر رسالة SMS.');
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (Exception $e) {
            return $this->errorResponse('كود التحقق غير صالح: '.$e->getMessage(), [], 422);
        }
    }

    /**
     * اعتماد كلمة المرور الجديدة بعد التحقق.
     */
    #[OA\Post(
        path: '/api/v1/auth/password/reset',
        summary: 'إعادة تعيين كلمة المرور بعد التحقق',
        tags: ['Auth'],
        requestBody: new OA\RequestBody(
            required: true,
            description: 'إعادة تعيين كلمة المرور الجديدة مع رمز التحقق بصيغة النموذج (Form Data)',
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['user_phone_number', 'otp', 'password', 'password_confirmation'],
                    properties: [
                        new OA\Property(property: 'user_phone_number', type: 'string', example: '772957881'),
                        new OA\Property(property: 'otp', type: 'string', example: '123456'),
                        new OA\Property(property: 'password', type: 'string', format: 'password', example: 'NewSecret@123'),
                        new OA\Property(property: 'password_confirmation', type: 'string', format: 'password', example: 'NewSecret@123'),
                    ]
                )
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'تم تحديث كلمة المرور بنجاح'),
        ]
    )]
    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        try {
            $this->authService->resetPassword($request);

            return $this->successResponse('تم إعادة تعيين كلمة المرور بنجاح. يمكنك الآن تسجيل الدخول.');
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (Exception $e) {
            return $this->errorResponse('فشل إعادة تعيين كلمة المرور: '.$e->getMessage(), [], 422);
        }
    }

    /**
     * تحديث كلمة المرور للحساب الحالي.
     */
    #[OA\Post(
        path: '/api/v1/auth/update-password',
        summary: 'تحديث كلمة المرور للمستخدم المصادق عليه',
        security: [['sessionAuth' => []]],
        tags: ['Auth'],
        requestBody: new OA\RequestBody(
            required: true,
            description: 'تحديث كلمة المرور الحالية بكلمة مرور جديدة بصيغة النموذج (Form Data)',
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['current_password', 'new_password', 'new_password_confirmation'],
                    properties: [
                        new OA\Property(property: 'current_password', type: 'string', format: 'password', example: 'OldSecret@123'),
                        new OA\Property(property: 'new_password', type: 'string', format: 'password', example: 'NewSecret@123'),
                        new OA\Property(property: 'new_password_confirmation', type: 'string', format: 'password', example: 'NewSecret@123'),
                    ]
                )
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'تم تحديث كلمة المرور بنجاح'),
        ]
    )]
    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        try {
            $user = $this->currentUser();
            if (! $user) {
                return $this->errorResponse('غير مصادق عليه.', [], 401);
            }

            $this->authService->updatePassword($user, $request);

            return $this->successResponse('تم تحديث كلمة المرور بنجاح.');
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (Exception $e) {
            return $this->errorResponse('فشل تحديث كلمة المرور: '.$e->getMessage(), [], 422);
        }
    }

    /**
     * طلب رمز تحقق (OTP) لتفعيل أو إدارة المصادقة الثنائية للمستخدم الحالي.
     */
    #[OA\Post(
        path: '/api/v1/auth/2fa/request-otp',
        summary: 'طلب رمز تحقق (OTP) لتفعيل أو إدارة المصادقة الثنائية للمستخدم الحالي',
        security: [['sessionAuth' => []]],
        tags: ['Auth'],
        responses: [
            new OA\Response(response: 200, description: 'تم إرسال رمز التحقق بنجاح'),
            new OA\Response(response: 422, description: 'فشل إرسال رمز التحقق'),
        ]
    )]
    public function requestTwoFactorOtp(Request $request): JsonResponse
    {
        try {
            $user = $this->currentUser();
            if (! $user) {
                return $this->errorResponse('غير مصادق عليه.', [], 401);
            }

            $deviceUuid = (string) ($request->header('X-Device-Uuid') ?? $request->input('device_uuid') ?? 'CURRENT-DEVICE');
            $appHash = (string) ($request->input('app_hash') ?? $request->header('X-App-Signature') ?? $request->header('X-App-Hash') ?? '');

            $this->authService->requestTwoFactorOtp($user, $deviceUuid, $appHash ?: null);

            return $this->successResponse('تم إرسال رمز التحقق بنجاح إلى رقم هاتفك المسجل.');
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (Exception $e) {
            return $this->errorResponse('فشل إرسال رمز التحقق: '.$e->getMessage(), [], 422);
        }
    }

    /**
     * تفعيل أو تعطيل المصادقة الثنائية (2FA).
     */
    #[OA\Post(
        path: '/api/v1/auth/toggle-2fa',
        summary: 'تفعيل أو تعطيل المصادقة الثنائية 2FA',
        security: [['sessionAuth' => []]],
        tags: ['Auth'],
        requestBody: new OA\RequestBody(
            required: true,
            description: 'تفعيل أو تعطيل ميزة التحقق الثنائي بصيغة النموذج (Form Data)',
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['enable'],
                    properties: [
                        new OA\Property(property: 'enable', type: 'boolean', example: true),
                        new OA\Property(property: 'otp', type: 'string', nullable: true, example: '123456'),
                        new OA\Property(property: 'current_password', type: 'string', nullable: true, example: 'secret123'),
                        new OA\Property(property: 'device_uuid', type: 'string', nullable: true, example: 'uuid-12345'),
                    ]
                )
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'تم تحديث حالة المصادقة الثنائية بنجاح'),
        ]
    )]
    public function toggleTwoFactor(ToggleTwoFactorRequest $request): JsonResponse
    {
        try {
            $user = $this->currentUser();
            if (! $user) {
                return $this->errorResponse('غير مصادق عليه.', [], 401);
            }

            $this->authService->toggleTwoFactor($user, $request);

            $msg = $request->enable ? 'تم تفعيل المصادقة الثنائية بنجاح.' : 'تم تعطيل المصادقة الثنائية بنجاح.';

            return $this->successResponse($msg);
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (Exception $e) {
            return $this->errorResponse('فشل تعديل المصادقة الثنائية: '.$e->getMessage(), [], 422);
        }
    }

    /**
     * تحديث بيانات الحساب الشخصي للمستخدم المصادق عليه دون صلاحيات إدارة المستخدمين.
     */
    #[OA\Put(
        path: '/api/v1/auth/profile',
        summary: 'تحديث بيانات الملف الشخصي للحساب الحالي',
        security: [['sessionAuth' => []]],
        tags: ['Auth'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'user_full_name', type: 'string', example: 'الاسم الكامل'),
                    new OA\Property(property: 'user_phone_number', type: 'string', example: '772957881'),
                    new OA\Property(property: 'user_email', type: 'string', nullable: true, example: 'user@example.com'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'تم تحديث الملف الشخصي بنجاح'),
            new OA\Response(response: 401, description: 'الجلسة غير مصادق عليها'),
            new OA\Response(response: 422, description: 'بيانات الملف الشخصي غير صالحة أو مكررة'),
        ]
    )]
    public function updateProfile(UpdateOwnProfileRequest $request): JsonResponse
    {
        $user = $this->currentUser();
        if (! $user) {
            return $this->errorResponse('غير مصادق عليه.', [], 401);
        }

        try {
            $updatedUser = $this->userService->updateOwnProfile($user, $request->validated());

            return $this->successResponse('تم تحديث بيانات الملف الشخصي بنجاح.', [
                'user' => new UserResource($updatedUser),
            ]);
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (Exception $e) {
            return $this->errorResponse('فشل تحديث بيانات الملف الشخصي: '.$e->getMessage(), [], 422);
        }
    }

    /**
     * تحديث الصورة الشخصية للمستخدم المصادق عليه (self-service).
     */
    public function updateProfilePicture(UpdateProfilePictureRequest $request): JsonResponse
    {
        $user = $this->currentUser();
        if (! $user) {
            return $this->errorResponse('غير مصادق عليه.', [], 401);
        }

        try {
            $newPath = $this->userService->updateProfilePicture($user->user_id, $request->getProfilePictureFile());

            return $this->successResponse('تم تحديث الصورة الشخصية بنجاح.', [
                'profile_picture_path' => $newPath,
            ]);
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (Exception $e) {
            return $this->errorResponse('فشل تحديث الصورة: '.$e->getMessage(), [], 422);
        }
    }

    /**
     * حذف الصورة الشخصية للمستخدم المصادق عليه (self-service).
     */
    public function deleteProfilePicture(): JsonResponse
    {
        $user = $this->currentUser();
        if (! $user) {
            return $this->errorResponse('غير مصادق عليه.', [], 401);
        }

        try {
            $this->userService->deleteProfilePicture($user->user_id);

            return $this->successResponse('تم حذف الصورة الشخصية بنجاح.', [
                'profile_picture_path' => null,
            ]);
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (Exception $e) {
            return $this->errorResponse('فشل حذف الصورة: '.$e->getMessage(), [], 422);
        }
    }

    /**
     * جلب أجهزة المستخدم المقترنة بالحساب.
     */
    #[OA\Get(
        path: '/api/v1/auth/devices',
        summary: 'جلب قائمة أجهزة المستخدم المقترنة',
        security: [['sessionAuth' => []]],
        tags: ['Auth'],
        responses: [
            new OA\Response(response: 200, description: 'قائمة الأجهزة المقترنة'),
        ]
    )]
    public function getDevices(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if (! $user) {
            return $this->errorResponse('غير مصادق عليه.', [], 401);
        }

        $devices = $this->authService->getUserDevices($user);

        return $this->successResponse('تم جلب قائمة الأجهزة المقترنة بنجاح.', UserDeviceResource::collection($devices));
    }

    /**
     * إلغاء إقران وفصل جهاز محدد.
     */
    #[OA\Delete(
        path: '/api/v1/auth/devices/{id}',
        summary: 'إلغاء إقران جهاز محدد للمستخدم',
        security: [['sessionAuth' => []]],
        tags: ['Auth'],
        parameters: [
            new OA\Parameter(
                name: 'id',
                in: 'path',
                required: true,
                description: 'معرف الجهاز المراد فصله وإلغاء اقترانه',
                schema: new OA\Schema(type: 'integer')
            ),
        ],
        responses: [
            new OA\Response(response: 200, description: 'تم فصل الجهاز بنجاح'),
        ]
    )]
    public function disconnectDevice(Request $request, int $id): JsonResponse
    {
        $user = $this->currentUser();
        if (! $user) {
            return $this->errorResponse('غير مصادق عليه.', [], 401);
        }

        $disconnected = $this->authService->disconnectDevice($user, $id);

        if (! $disconnected) {
            return $this->errorResponse('لم يتم العثور على الجهاز أو أنه مفصول مسبقاً.', [], 404);
        }

        return $this->successResponse('تم فصل الجهاز وإلغاء إقرانه بنجاح.');
    }

    /**
     * جلب جلسات تسجيل الدخول الخاصة بالمستخدم المصادق عليه.
     */
    #[OA\Get(
        path: '/api/v1/auth/sessions',
        summary: 'استعراض جلسات تسجيل الدخول للمستخدم الحالي',
        description: 'يجلب قائمة جلسات تسجيل الدخول الخاصة بالمستخدم مع دعم التصفية بالحالة والبحث بعنوان IP أو معلومات الجهاز.',
        security: [['sessionAuth' => []]],
        tags: ['Auth'],
        parameters: [
            new OA\Parameter(
                name: 'status',
                in: 'query',
                required: false,
                description: 'تصفية حسب حالة الجلسة (ACTIVE, EXPIRED, REVOKED)',
                schema: new OA\Schema(type: 'string', enum: ['ACTIVE', 'EXPIRED', 'REVOKED'])
            ),
            new OA\Parameter(
                name: 'search',
                in: 'query',
                required: false,
                description: 'بحث بعنوان IP أو User Agent أو معرف الجهاز',
                schema: new OA\Schema(type: 'string')
            ),
        ],
        responses: [
            new OA\Response(response: 200, description: 'تم جلب قائمة الجلسات بنجاح'),
            new OA\Response(response: 401, description: 'غير مصادق عليه'),
            new OA\Response(response: 422, description: 'بيانات تصفية غير صالحة'),
        ]
    )]
    public function getSessions(GetUserSessionsRequest $request): JsonResponse
    {
        $user = $this->currentUser();
        if (! $user) {
            return $this->errorResponse('غير مصادق عليه.', [], 401);
        }

        $sessions = $this->authService->getUserSessions(
            $user,
            $request->selectedStatus(),
            $request->searchTerm()
        );

        return $this->successResponse(
            'تم جلب قائمة الجلسات بنجاح.',
            UserSessionResource::collection($sessions)
        );
    }

    /**
     * إنهاء جلسة محددة للمستخدم المصادق عليه.
     */
    #[OA\Delete(
        path: '/api/v1/auth/sessions/{id}',
        summary: 'إنهاء جلسة محددة للمستخدم الحالي',
        security: [['sessionAuth' => []]],
        tags: ['Auth'],
        parameters: [
            new OA\Parameter(
                name: 'id',
                in: 'path',
                required: true,
                description: 'معرف الجلسة المراد إنهاؤها',
                schema: new OA\Schema(type: 'integer')
            ),
        ],
        responses: [
            new OA\Response(response: 200, description: 'تم إنهاء الجلسة بنجاح'),
            new OA\Response(response: 401, description: 'غير مصادق عليه'),
            new OA\Response(response: 404, description: 'لم يتم العثور على الجلسة أو أنها منتهية مسبقاً'),
            new OA\Response(response: 422, description: 'لا يمكن إنهاء الجلسة الحالية من هذا المسار'),
        ]
    )]
    public function terminateSession(Request $request, int $id): JsonResponse
    {
        $user = $this->currentUser();
        $currentSessionId = (int) $request->attributes->get('session_id');

        if (! $user || ! $currentSessionId) {
            return $this->errorResponse('غير مصادق عليه.', [], 401);
        }

        try {
            $terminated = $this->authService->terminateUserSession($user, $id, $currentSessionId);

            if (! $terminated) {
                return $this->errorResponse('لم يتم العثور على الجلسة أو أنها منتهية مسبقاً.', [], 404);
            }

            return $this->successResponse('تم إنهاء الجلسة بنجاح.');
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        }
    }

    #[OA\Get(
        path: '/api/v1/auth/health-check',
        summary: 'فحص جاهزية خدمة المصادقة',
        tags: ['Auth'],
        operationId: 'api_v1_auth_health-check_healthCheck',
        responses: [
            new OA\Response(response: 200, description: 'تم تنفيذ العملية بنجاح'),
            new OA\Response(response: 404, description: 'المورد غير موجود'),
            new OA\Response(response: 422, description: 'بيانات الطلب غير صالحة أو تعذر تنفيذ العملية')
        ]
    )]
    public function healthCheck(Request $request)
    {
        return response()->json([
            'isAlive' => true,
            'status' => 'ok',
            'message' => 'الخادم يعمل بشكل صحيح',
            'timestamp' => now()->toDateTimeString(),
        ], 200);
    }
}
