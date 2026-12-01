<?php

namespace App\Http\Controllers\API\V1\Billing;

use App\Http\Controllers\API\V1\BaseController;
use App\Services\Billing\BillingPlatformTrialEligibilityService;
use Illuminate\Http\JsonResponse;

final class BillingPlatformTrialEligibilityController extends BaseController
{
    public function __construct(
        private readonly BillingPlatformTrialEligibilityService $eligibility,
    ) {}

    public function show(int $billingAccountId, int $priceId): JsonResponse
    {
        $actor = $this->requireCurrentUser();

        return $this->successResponse(
            'تمت معاينة أهلية التجربة وجاهزية الشراء دون حجز التجربة أو تغيير حالة الاشتراك.',
            $this->eligibility->inspect($billingAccountId, $priceId, $actor),
        );
    }
}
