<?php

namespace App\Data\Billing;

use App\Models\BillingAccount;
use App\Models\BillingDunningPolicyVersion;
use App\Models\BillingPrice;
use App\Models\BillingSubscription;
use App\Models\BillingTrialPolicyVersion;

final readonly class BillingTrialEligibilityInspection
{
    /**
     * @param list<string> $purchaseBlockers
     */
    public function __construct(
        public BillingAccount $account,
        public BillingPrice $price,
        public ?BillingTrialPolicyVersion $trialVersion,
        public bool $trialEnabled,
        public bool $trialEligible,
        public ?BillingDunningPolicyVersion $dunningVersion,
        public bool $dunningReady,
        public ?BillingSubscription $existingSubscription,
        public array $purchaseBlockers,
    ) {}

    public function trialReasonCode(): ?string
    {
        if (! $this->trialEnabled) {
            return 'TRIAL_NOT_AVAILABLE';
        }

        return $this->trialEligible ? null : 'TRIAL_ALREADY_REDEEMED';
    }

    public function purchaseReady(): bool
    {
        return $this->purchaseBlockers === [];
    }
}
