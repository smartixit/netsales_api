<?php

namespace App\Http\Controllers\API\V1\Billing;

use App\Http\Controllers\API\V1\BaseController;
use App\Http\Resources\API\V1\Billing\BillingPlatformTrialEligibilityResource;
use App\Services\Billing\BillingPlatformTrialEligibilityService;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

final class BillingPlatformTrialEligibilityController extends BaseController
{
    public function __construct(
        private readonly BillingPlatformTrialEligibilityService $eligibility,
    ) {}

    #[OA\Get(
        path: '/api/v1/platform/billing/accounts/{billingAccountId}/prices/{priceId}/trial-eligibility',
        summary: 'Preview platform trial eligibility and purchase readiness',
        tags: ['Platform Billing'],
        operationId: 'platform_billing_trial_eligibility_preview',
        parameters: [
            new OA\Parameter(
                name: 'billingAccountId',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer'),
            ),
            new OA\Parameter(
                name: 'priceId',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OA\Response(response: 200, description: 'تم تنفيذ العملية بنجاح'),
            new OA\Response(response: 401, description: 'غير مصادق عليه'),
            new OA\Response(response: 403, description: 'غير مصرح'),
            new OA\Response(response: 404, description: 'المورد غير موجود'),
            new OA\Response(response: 422, description: 'بيانات غير صالحة'),
        ],
    )]
    public function show(int $billingAccountId, int $priceId): JsonResponse
    {
        $actor = $this->requireCurrentUser();
        $inspection = $this->eligibility->inspect($billingAccountId, $priceId, $actor);

        return $this->successResponse(
            'تمت معاينة أهلية التجربة وجاهزية الشراء دون حجز التجربة أو تغيير حالة الاشتراك.',
            new BillingPlatformTrialEligibilityResource($inspection),
        );
    }
}
