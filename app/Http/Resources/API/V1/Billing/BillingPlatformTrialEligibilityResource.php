<?php

namespace App\Http\Resources\API\V1\Billing;

use App\Data\Billing\BillingTrialEligibilityInspection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin BillingTrialEligibilityInspection
 */
final class BillingPlatformTrialEligibilityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var BillingTrialEligibilityInspection $inspection */
        $inspection = $this->resource;
        $account = $inspection->account;
        $network = $account->network;
        $price = $inspection->price;
        $planVersion = $price->planVersion;
        $plan = $planVersion?->plan;
        $currency = $price->currency;
        $existing = $inspection->existingSubscription;

        return [
            'billing_account_id' => (int) $account->billing_account_id,
            'network' => [
                'network_id' => (int) $account->network_id,
                'network_name' => (string) ($network?->network_name ?? ''),
                'status' => $network?->status?->value,
            ],
            'plan' => [
                'plan_id' => (int) ($planVersion?->plan_id ?? 0),
                'plan_version_id' => (int) $price->plan_version_id,
                'name' => (string) ($plan?->name ?? ''),
                'version_number' => (int) ($planVersion?->version_number ?? 0),
            ],
            'price' => [
                'price_id' => (int) $price->price_id,
                'billing_interval' => $price->billing_interval?->value,
                'interval_count' => (int) $price->interval_count,
                'unit_amount_minor' => (int) $price->unit_amount_minor,
                'setup_fee_minor' => (int) $price->setup_fee_minor,
            ],
            'currency' => [
                'currency_id' => (int) ($currency?->currency_id ?? 0),
                'code' => (string) ($currency?->code ?? ''),
                'symbol' => (string) ($currency?->symbol ?? ''),
                'decimal_places' => (int) ($currency?->decimal_places ?? 0),
            ],
            'trial' => [
                'eligible' => $inspection->trialEligible,
                'reason_code' => $inspection->trialReasonCode(),
                'policy' => $inspection->trialEligible && $inspection->trialVersion
                    ? new BillingTrialPolicyVersionResource($inspection->trialVersion)
                    : null,
            ],
            'dunning' => [
                'ready' => $inspection->dunningReady,
                'policy_version_id' => $inspection->dunningReady
                    ? $inspection->dunningVersion?->dunning_policy_version_id
                    : null,
            ],
            'existing_subscription' => $existing ? [
                'billing_subscription_id' => (int) $existing->billing_subscription_id,
                'status' => $existing->status?->value,
                'plan_name' => $existing->plan?->name,
                'plan_version_number' => $existing->planVersion?->version_number,
            ] : null,
            'purchase_ready' => $inspection->purchaseReady(),
            'purchase_blockers' => $inspection->purchaseBlockers,
        ];
    }
}
