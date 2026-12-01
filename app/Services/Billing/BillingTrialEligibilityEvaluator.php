<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use App\Models\BillingPrice;
use App\Models\BillingSubscription;

final class BillingTrialEligibilityEvaluator
{
    public function __construct(
        private readonly BillingPolicyResolver $policies,
    ) {}

    public function evaluate(
        BillingAccount $account,
        BillingPrice $price,
    ): BillingTrialEligibilityEvaluation {
        $network = $account->network;
        $plan = $price->planVersion?->plan;

        $trialVersion = $price->trialPolicyVersion
            ?? $price->planVersion?->trialPolicyVersion
            ?? $this->policies->defaultTrialPolicy();

        $trialEnabled = $trialVersion
            && $trialVersion->status === 'PUBLISHED'
            && $trialVersion->policy?->is_active
            && $trialVersion->is_enabled
            && (int) $trialVersion->duration_value > 0;

        $trialEligible = (bool) ($trialEnabled
            && $network
            && $plan
            && $this->policies->isEligible(
                $trialVersion,
                $account,
                $network,
                $plan,
            ));

        $dunningVersion = $price->dunningPolicyVersion
            ?? $price->planVersion?->dunningPolicyVersion
            ?? $this->policies->defaultDunningPolicy();

        $dunningReady = (bool) (
            $dunningVersion
            && $dunningVersion->status === 'PUBLISHED'
            && $dunningVersion->policy?->is_active
        );

        $existingSubscription = BillingSubscription::query()
            ->with(['plan', 'planVersion'])
            ->whereIn('status', [
                'INCOMPLETE',
                'TRIALING',
                'ACTIVE',
                'PAST_DUE',
                'PAUSED',
                'SUSPENDED',
            ])
            ->whereHas(
                'billingAccount',
                fn ($query) => $query->where('network_id', $account->network_id),
            )
            ->latest('billing_subscription_id')
            ->first();

        $purchaseBlockers = array_values(array_filter([
            ! $dunningReady ? 'DUNNING_POLICY_UNAVAILABLE' : null,
            $existingSubscription ? 'NETWORK_SUBSCRIPTION_ALREADY_EXISTS' : null,
        ]));

        return new BillingTrialEligibilityEvaluation(
            trialVersion: $trialVersion,
            trialEnabled: (bool) $trialEnabled,
            trialEligible: $trialEligible,
            dunningVersion: $dunningVersion,
            dunningReady: $dunningReady,
            existingSubscription: $existingSubscription,
            purchaseBlockers: $purchaseBlockers,
        );
    }
}
