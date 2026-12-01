<?php

namespace App\Data\Billing;

/**
 * Immutable platform trial/purchase preview contract.
 *
 * @phpstan-type NetworkData array{network_id:int,network_name:string,status:string}
 * @phpstan-type PlanData array{plan_id:int,plan_version_id:int,name:string,version_number:int}
 * @phpstan-type PriceData array{price_id:int,billing_interval:string,interval_count:int,unit_amount_minor:int,setup_fee_minor:int}
 * @phpstan-type CurrencyData array{currency_id:int,code:string,symbol:string,decimal_places:int}
 * @phpstan-type TrialData array{eligible:bool,reason_code:?string,policy:array<string,mixed>|null}
 * @phpstan-type DunningData array{ready:bool,policy_version_id:?int}
 */
final readonly class BillingPlatformTrialEligibilityData
{
    /**
     * @param array{network_id:int,network_name:string,status:string} $network
     * @param array{plan_id:int,plan_version_id:int,name:string,version_number:int} $plan
     * @param array{price_id:int,billing_interval:string,interval_count:int,unit_amount_minor:int,setup_fee_minor:int} $price
     * @param array{currency_id:int,code:string,symbol:string,decimal_places:int} $currency
     * @param array{eligible:bool,reason_code:?string,policy:array<string,mixed>|null} $trial
     * @param array{ready:bool,policy_version_id:?int} $dunning
     * @param array{billing_subscription_id:int,status:string,plan_name:?string,plan_version_number:?int}|null $existingSubscription
     * @param list<string> $purchaseBlockers
     */
    public function __construct(
        public int $billingAccountId,
        public array $network,
        public array $plan,
        public array $price,
        public array $currency,
        public array $trial,
        public array $dunning,
        public ?array $existingSubscription,
        public bool $purchaseReady,
        public array $purchaseBlockers,
    ) {}
}
