<?php

namespace App\Http\Controllers\API\V1\Billing;

use App\Http\Controllers\API\V1\BaseController;
use App\Models\BillingAccount;
use App\Models\BillingPrice;
use App\Models\BillingTrialEligibilityCheck;
use App\Services\Billing\BillingTrialEligibilityInspector;
use App\Services\Billing\BillingAuthorizationService;
use App\Services\Billing\BillingPolicyResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class BillingTrialEligibilityController extends BaseController
{
    public function __construct(
        private BillingAuthorizationService $authorization,
        private BillingPolicyResolver $policies,
        private BillingTrialEligibilityInspector $inspector,
    ) {}

    #[OA\Get(
        path: '/api/v1/billing/accounts/{billingAccountId}/prices/{priceId}/trial-eligibility',
        summary: 'Show',
        tags: ['Billing'],
        operationId: 'billingtrialeligibility_show',
        parameters: [new OA\Parameter(name: 'billingAccountId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'priceId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'billing_account_id', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'price_id', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'currency', in: 'query', required: false, schema: new OA\Schema(type: 'number')), new OA\Parameter(name: 'trial', in: 'query', required: false, schema: new OA\Schema(type: 'string'))],
        responses: [new OA\Response(response: 200, description: 'تم تنفيذ العملية بنجاح'), new OA\Response(response: 401, description: 'غير مصادق عليه'), new OA\Response(response: 403, description: 'غير مصرح'), new OA\Response(response: 404, description: 'المورد غير موجود'), new OA\Response(response: 422, description: 'بيانات غير صالحة')]
    )]
    public function show(Request $request, int $billingAccountId, int $priceId): JsonResponse
    {
        $actor = $this->requireCurrentUser();
        $account = BillingAccount::query()
            ->with('network')
            ->findOrFail($billingAccountId);
        $this->authorization->assertNetworkOwner($actor, (int) $account->network_id);

        $price = BillingPrice::query()->with([
            'currency',
            'trialPolicyVersion.policy',
            'dunningPolicyVersion.policy',
            'planVersion.plan.product',
            'planVersion.trialPolicyVersion.policy',
            'planVersion.dunningPolicyVersion.policy',
        ])->findOrFail($priceId);

        $inspection = $this->inspector->inspect(
            $account,
            $price,
            requirePublicPlan: true,
        );

        BillingTrialEligibilityCheck::query()->create([
            'network_id' => $account->network_id,
            'billing_account_id' => $account->billing_account_id,
            'price_id' => $price->price_id,
            'plan_id' => $price->planVersion->plan_id,
            'trial_policy_version_id' => $inspection->trialVersion?->trial_policy_version_id,
            'eligibility_status' => $inspection->trialEligible ? 'ELIGIBLE' : 'INELIGIBLE',
            'reason_code' => $inspection->trialReasonCode(),
            'checked_by' => $actor->user_id,
            'checked_at' => now('Asia/Aden'),
            'source' => 'NETWORK_SELF_SERVICE',
        ]);

        return $this->successResponse('تم احتساب أهلية التجربة دون حجزها أو تغيير حالة الاشتراك.', [
            'billing_account_id' => (int) $account->billing_account_id,
            'price_id' => (int) $price->price_id,
            'currency' => [
                'code' => $price->currency->code,
                'symbol' => $price->currency->symbol,
                'decimal_places' => (int) $price->currency->decimal_places,
            ],
            'trial' => [
                'eligible' => $inspection->trialEligible,
                'reason_code' => $inspection->trialReasonCode(),
                'policy' => $inspection->trialEnabled && $inspection->trialVersion
                    ? $this->policies->snapshot($inspection->trialVersion)
                    : null,
            ],
            'purchase_ready' => $inspection->purchaseReady(),
            'purchase_blockers' => $inspection->purchaseBlockers,
        ]);
    }
}
