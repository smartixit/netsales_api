<?php

namespace App\Services\Billing;

use App\Data\Billing\BillingTrialEligibilityInspection;
use App\Enums\BillingPlanVersionStatus;
use App\Enums\BillingSubscriptionStatus;
use App\Models\BillingAccount;
use App\Models\BillingDunningPolicyVersion;
use App\Models\BillingPlan;
use App\Models\BillingPlanVersion;
use App\Models\BillingPrice;
use App\Models\BillingSubscription;
use App\Models\BillingTrialPolicyVersion;
use App\Models\Network;
use Illuminate\Validation\ValidationException;

final class BillingTrialEligibilityInspector
{
    public function __construct(
        private readonly BillingPolicyResolver $policies,
    ) {}

    public function inspect(
        BillingAccount $account,
        BillingPrice $price,
        bool $requirePublicPlan = false,
    ): BillingTrialEligibilityInspection {
        $network = $account->network;

        if (! ($network instanceof Network)
            || $account->status !== 'ACTIVE'
            || ! $network->isActive()) {
            throw ValidationException::withMessages([
                'billing_account_id' => ['حساب الفوترة أو الشبكة غير متاحين للشراء.'],
            ]);
        }

        $planVersion = $price->planVersion;
        $plan = $planVersion?->plan;

        if (! ($planVersion instanceof BillingPlanVersion)
            || ! ($plan instanceof BillingPlan)
            || ! $price->is_active
            || ! $price->currency?->is_active
            || $planVersion->status !== BillingPlanVersionStatus::PUBLISHED
            || ! $plan->is_active
            || ($requirePublicPlan && ! $plan->is_public)
            || $price->billing_interval?->value === 'ONE_TIME') {
            throw ValidationException::withMessages([
                'price_id' => [$requirePublicPlan
                    ? 'السعر أو الخطة غير متاحين للاشتراك العام.'
                    : 'السعر أو إصدار الخطة غير متاحين للاشتراك.'],
            ]);
        }

        if ((int) $price->currency_id !== (int) $account->default_currency_id) {
            throw ValidationException::withMessages([
                'price_id' => ['عملة السعر لا تطابق العملة التعاقدية لحساب الفوترة.'],
            ]);
        }

        $trialVersion = $price->trialPolicyVersion
            ?? $planVersion->trialPolicyVersion
            ?? $this->policies->defaultTrialPolicy();

        $trialEnabled = $trialVersion instanceof BillingTrialPolicyVersion
            && $trialVersion->status === 'PUBLISHED'
            && $trialVersion->policy?->is_active
            && $trialVersion->is_enabled
            && (int) $trialVersion->duration_value > 0;

        $trialEligible = $trialEnabled
            && ($trialVersion instanceof BillingTrialPolicyVersion)
            && $this->policies->isEligible(
                $trialVersion,
                $account,
                $network,
                $plan,
            );

        $dunningVersion = $price->dunningPolicyVersion
            ?? $planVersion->dunningPolicyVersion
            ?? $this->policies->defaultDunningPolicy();

        $dunningReady = $dunningVersion instanceof BillingDunningPolicyVersion
            && $dunningVersion->status === 'PUBLISHED'
            && $dunningVersion->policy?->is_active;

        $liveStatuses = array_map(
            static fn (BillingSubscriptionStatus $status): string => $status->value,
            [
                BillingSubscriptionStatus::INCOMPLETE,
                BillingSubscriptionStatus::TRIALING,
                BillingSubscriptionStatus::ACTIVE,
                BillingSubscriptionStatus::PAST_DUE,
                BillingSubscriptionStatus::PAUSED,
                BillingSubscriptionStatus::SUSPENDED,
            ],
        );

        $existingSubscription = BillingSubscription::query()
            ->with(['plan', 'planVersion'])
            ->whereIn('status', $liveStatuses)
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

        return new BillingTrialEligibilityInspection(
            account: $account,
            price: $price,
            trialVersion: $trialVersion instanceof BillingTrialPolicyVersion
                ? $trialVersion
                : null,
            trialEnabled: $trialEnabled,
            trialEligible: $trialEligible,
            dunningVersion: $dunningVersion instanceof BillingDunningPolicyVersion
                ? $dunningVersion
                : null,
            dunningReady: $dunningReady,
            existingSubscription: $existingSubscription,
            purchaseBlockers: $purchaseBlockers,
        );
    }
}
