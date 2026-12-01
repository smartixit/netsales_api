<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use App\Models\BillingPrice;
use App\Models\BillingSubscription;
use App\Models\BillingTrialPolicyVersion;
use App\Models\User;
use Illuminate\Validation\ValidationException;

final class BillingPlatformTrialEligibilityService
{
    public function __construct(
        private readonly BillingAuthorizationService $authorization,
        private readonly BillingPolicyResolver $policies,
    ) {}

    /**
     * Inspect the commercial purchase context without reserving a trial,
     * starting a FIRST_ACTIVATION trial, or writing an eligibility check.
     *
     * @return array<string, mixed>
     */
    public function inspect(int $billingAccountId, int $priceId, User $actor): array
    {
        $this->authorization->assertPlatform($actor);

        $account = BillingAccount::query()
            ->with(['network', 'defaultCurrency'])
            ->findOrFail($billingAccountId);

        if ($account->status !== 'ACTIVE' || ! $account->network?->isActive()) {
            throw ValidationException::withMessages([
                'billing_account_id' => ['حساب الفوترة أو الشبكة غير متاحين للشراء.'],
            ]);
        }

        $price = BillingPrice::query()->with([
            'currency',
            'trialPolicyVersion.policy',
            'dunningPolicyVersion.policy',
            'planVersion.plan.product',
            'planVersion.trialPolicyVersion.policy',
            'planVersion.dunningPolicyVersion.policy',
        ])->findOrFail($priceId);

        if (! $price->is_active
            || ! $price->currency?->is_active
            || $price->planVersion?->status?->value !== 'PUBLISHED'
            || ! $price->planVersion->plan?->is_active
            || $price->billing_interval?->value === 'ONE_TIME') {
            throw ValidationException::withMessages([
                'price_id' => ['السعر أو إصدار الخطة غير متاحين للاشتراك.'],
            ]);
        }

        if ((int) $price->currency_id !== (int) $account->default_currency_id) {
            throw ValidationException::withMessages([
                'price_id' => ['عملة السعر لا تطابق العملة التعاقدية لحساب الفوترة.'],
            ]);
        }

        $trialVersion = $price->trialPolicyVersion
            ?? $price->planVersion->trialPolicyVersion
            ?? $this->policies->defaultTrialPolicy();

        $trialEnabled = $trialVersion instanceof BillingTrialPolicyVersion
            && $trialVersion->status === 'PUBLISHED'
            && $trialVersion->policy?->is_active
            && $trialVersion->is_enabled
            && (int) $trialVersion->duration_value > 0;

        $trialEligible = $trialEnabled
            && $this->policies->isEligible(
                $trialVersion,
                $account,
                $account->network,
                $price->planVersion->plan,
            );

        $dunningVersion = $price->dunningPolicyVersion
            ?? $price->planVersion->dunningPolicyVersion
            ?? $this->policies->defaultDunningPolicy();

        $dunningReady = $dunningVersion
            && $dunningVersion->status === 'PUBLISHED'
            && $dunningVersion->policy?->is_active;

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

        return [
            'billing_account_id' => (int) $account->billing_account_id,
            'network' => [
                'network_id' => (int) $account->network->network_id,
                'network_name' => (string) $account->network->network_name,
                'status' => $account->network->status->value,
            ],
            'plan' => [
                'plan_id' => (int) $price->planVersion->plan_id,
                'plan_version_id' => (int) $price->plan_version_id,
                'name' => (string) $price->planVersion->plan->name,
                'version_number' => (int) $price->planVersion->version_number,
            ],
            'price' => [
                'price_id' => (int) $price->price_id,
                'billing_interval' => $price->billing_interval->value,
                'interval_count' => (int) $price->interval_count,
                'unit_amount_minor' => (int) $price->unit_amount_minor,
                'setup_fee_minor' => (int) $price->setup_fee_minor,
            ],
            'currency' => [
                'currency_id' => (int) $price->currency->currency_id,
                'code' => (string) $price->currency->code,
                'symbol' => (string) $price->currency->symbol,
                'decimal_places' => (int) $price->currency->decimal_places,
            ],
            'trial' => [
                'eligible' => (bool) $trialEligible,
                'reason_code' => ! $trialEnabled
                    ? 'TRIAL_NOT_AVAILABLE'
                    : ($trialEligible ? null : 'TRIAL_ALREADY_REDEEMED'),
                'policy' => $trialEligible ? $this->policies->snapshot($trialVersion) : null,
            ],
            'dunning' => [
                'ready' => (bool) $dunningReady,
                'policy_version_id' => $dunningReady
                    ? (int) $dunningVersion->dunning_policy_version_id
                    : null,
            ],
            'existing_subscription' => $existingSubscription ? [
                'billing_subscription_id' => (int) $existingSubscription->billing_subscription_id,
                'status' => $existingSubscription->status->value,
                'plan_name' => $existingSubscription->plan?->name,
                'plan_version_number' => $existingSubscription->planVersion?->version_number,
            ] : null,
            'purchase_ready' => $purchaseBlockers === [],
            'purchase_blockers' => $purchaseBlockers,
        ];
    }
}
