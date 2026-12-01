<?php

namespace Tests\Feature;

use App\Enums\NetworkStatus;
use App\Models\BillingDunningAttempt;
use App\Models\BillingInvoice;
use App\Models\BillingSubscription;
use App\Models\Network;
use App\Models\OutboxMessage;
use App\Models\User;
use App\Services\Billing\BillingDunningService;
use App\Services\Billing\BillingRenewalService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesActiveBillingSubscription;
use Tests\TestCase;

class BillingSchedulerRecoveryTest extends TestCase
{
    use CreatesActiveBillingSubscription;
    use DatabaseTransactions;

    public function test_replayed_renewal_and_dunning_cycles_do_not_duplicate_invoices_or_outbox_notifications(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-01 10:00:00', 'Asia/Aden'));
        $actor = User::query()->firstOrFail();

        $network = Network::query()->create([
            'owner_id' => $actor->user_id,
            'network_uuid' => (string) Str::uuid(),
            'network_name' => 'Scheduler Recovery Billing '.Str::random(8),
            'network_phone_number' => '73'.random_int(1000000, 9999999),
            'governorate_id' => 1,
            'directorate_id' => 1,
            'status' => NetworkStatus::ACTIVE,
        ]);

        $subscription = $this->createActiveBillingSubscriptionForNetwork(
            $network,
            currentPeriodEnd: CarbonImmutable::parse('2026-11-30 23:59:59', 'Asia/Aden'),
            actor: $actor
        );

        DB::table('billing_subscriptions')
            ->where('billing_subscription_id', $subscription->billing_subscription_id)
            ->update([
                'dunning_policy_snapshot' => json_encode([
                    'grace_period_days' => 7,
                    'reminder_schedule_days' => [0, 1, 3],
                    'auto_suspend_after_grace' => true,
                ], JSON_THROW_ON_ERROR),
            ]);

        Carbon::setTestNow(Carbon::parse('2026-12-01 12:00:00', 'Asia/Aden'));

        $renewals = app(BillingRenewalService::class);
        $firstRenewal = $renewals->processDueSubscriptions(50);
        $replayedRenewal = $renewals->processDueSubscriptions(50);

        $this->assertSame(1, $firstRenewal['renewal_invoices_created']);
        $this->assertSame(0, $replayedRenewal['renewal_invoices_created']);

        $invoice = BillingInvoice::query()
            ->where('billing_subscription_id', $subscription->billing_subscription_id)
            ->whereDate('period_start', '2026-11-30')
            ->whereDate('period_end', '2026-12-30')
            ->firstOrFail();

        $this->assertSame(1, BillingInvoice::query()
            ->where('billing_subscription_id', $subscription->billing_subscription_id)
            ->whereDate('period_start', '2026-11-30')
            ->whereDate('period_end', '2026-12-30')
            ->count());

        $dunning = app(BillingDunningService::class);
        $firstDunning = $dunning->processDueAttempts(50);
        $replayedDunning = $dunning->processDueAttempts(50);

        $this->assertSame(1, $firstDunning);
        $this->assertSame(0, $replayedDunning);
        $this->assertSame(3, BillingDunningAttempt::query()
            ->where('invoice_id', $invoice->invoice_id)
            ->count());
        $this->assertSame(1, OutboxMessage::query()
            ->where('aggregate_type', 'BILLING_INVOICE')
            ->where('aggregate_id', $invoice->invoice_id)
            ->where('event_type', 'billing.invoice.payment_reminder')
            ->count());

        $subscription->refresh();
        $this->assertSame('PAST_DUE', $subscription->status->value);
        $this->assertSame(1, $subscription->events()
            ->where('event_type', 'RENEWAL_INVOICE_ISSUED')
            ->count());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }
}
