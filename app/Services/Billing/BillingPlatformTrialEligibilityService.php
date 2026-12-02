<?php

namespace App\Services\Billing;

use App\Data\Billing\BillingTrialEligibilityInspection;
use App\Models\BillingAccount;
use App\Models\BillingPrice;
use App\Models\User;

final class BillingPlatformTrialEligibilityService
{
    public function __construct(
        private readonly BillingAuthorizationService $authorization,
        private readonly BillingTrialEligibilityInspector $inspector,
    ) {}

    /**
     * Inspect the platform purchase context without reserving a trial,
     * starting a FIRST_ACTIVATION trial, or writing an eligibility check.
     */
    public function inspect(
        int $billingAccountId,
        int $priceId,
        User $actor,
    ): BillingTrialEligibilityInspection {
        $this->authorization->assertPlatform($actor);

        $account = BillingAccount::query()
            ->with(['network', 'defaultCurrency'])
            ->findOrFail($billingAccountId);

        $price = BillingPrice::query()->with([
            'currency',
            'trialPolicyVersion.policy',
            'dunningPolicyVersion.policy',
            'planVersion.plan.product',
            'planVersion.trialPolicyVersion.policy',
            'planVersion.dunningPolicyVersion.policy',
        ])->findOrFail($priceId);

        return $this->inspector->inspect($account, $price);
    }
}
