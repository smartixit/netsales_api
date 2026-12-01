<?php

namespace App\Services\Billing;

use App\Models\BillingDunningPolicyVersion;
use App\Models\BillingSubscription;
use App\Models\BillingTrialPolicyVersion;

final readonly class BillingTrialEligibilityEvaluation
{
    /**
     * @param list<string> $purchaseBlockers
     */
    public function __construct(
        public ?BillingTrialPolicyVersion $trialVersion,
        public bool $trialEnabled,
        public bool $trialEligible,
        public ?BillingDunningPolicyVersion $dunningVersion,
        public bool $dunningReady,
        public ?BillingSubscription $existingSubscription,
        public array $purchaseBlockers,
    ) {}
}
