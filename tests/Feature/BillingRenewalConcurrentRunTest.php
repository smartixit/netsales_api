<?php

namespace Tests\Feature;

use App\Enums\NetworkStatus;
use App\Models\BillingDunningAttempt;
use App\Models\BillingInvoice;
use App\Models\Network;
use App\Models\OutboxMessage;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Concerns\CreatesActiveBillingSubscription;
use Tests\TestCase;

class BillingRenewalConcurrentRunTest extends TestCase
{
    use CreatesActiveBillingSubscription;

    public function test_two_independent_workers_do_not_duplicate_a_renewal_invoice_or_dunning_outbox_message(): void
    {
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Financial row-lock contention requires MySQL.');
        }

        Carbon::setTestNow(Carbon::now('Asia/Aden')->subMonth());
        $actor = User::query()->firstOrFail();
        $suffix = Str::random(10);

        $network = Network::query()->create([
            'owner_id' => $actor->user_id,
            'network_uuid' => (string) Str::uuid(),
            'network_name' => 'Concurrent Billing Recovery '.$suffix,
            'network_phone_number' => '73'.random_int(1000000, 9999999),
            'governorate_id' => 1,
            'directorate_id' => 1,
            'status' => NetworkStatus::ACTIVE,
        ]);

        $subscription = $this->createActiveBillingSubscriptionForNetwork(
            $network,
            currentPeriodEnd: CarbonImmutable::now('Asia/Aden')->addDays(29),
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

        Carbon::setTestNow();

        $renewalScript = <<<'PHP'
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
usleep(250000);
$result = $app->make(\App\Services\Billing\BillingRenewalService::class)->processDueSubscriptions(50);
echo json_encode($result, JSON_THROW_ON_ERROR);
PHP;

        $renewalResults = $this->runTwoWorkers($renewalScript);
        $this->assertSame(1, array_sum(array_map(
            static fn (array $result): int => (int) $result['renewal_invoices_created'],
            $renewalResults
        )));

        $invoice = BillingInvoice::query()
            ->where('billing_subscription_id', $subscription->billing_subscription_id)
            ->firstOrFail();

        // This test exercises concurrent claiming, not the 09:00 delivery
        // schedule. Make attempt 1 due independently of the CI runner's clock.
        BillingDunningAttempt::query()
            ->where('invoice_id', $invoice->invoice_id)
            ->where('attempt_number', 1)
            ->where('status', 'PENDING')
            ->update(['scheduled_at' => now('Asia/Aden')->subMinute()]);

        $this->assertSame(1, BillingInvoice::query()
            ->where('billing_subscription_id', $subscription->billing_subscription_id)
            ->count());

        $dunningScript = <<<'PHP'
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
usleep(250000);
$processed = $app->make(\App\Services\Billing\BillingDunningService::class)->processDueAttempts(50);
echo (string) $processed;
PHP;

        $dunningResults = $this->runTwoWorkers($dunningScript);
        $this->assertSame(1, array_sum(array_map('intval', $dunningResults)));

        $this->assertSame(1, OutboxMessage::query()
            ->where('aggregate_type', 'BILLING_INVOICE')
            ->where('aggregate_id', $invoice->invoice_id)
            ->where('event_type', 'billing.invoice.payment_reminder')
            ->count());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function runTwoWorkers(string $script): array
    {
        $processes = [
            new Process([PHP_BINARY, '-r', $script], base_path(), null, null, 60),
            new Process([PHP_BINARY, '-r', $script], base_path(), null, null, 60),
        ];

        foreach ($processes as $process) {
            $process->start();
        }

        $results = [];
        foreach ($processes as $process) {
            $process->wait();
            $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
            $output = trim($process->getOutput());
            $decoded = json_decode($output, true);

            $results[] = is_array($decoded) ? $decoded : (int) $output;
        }

        return $results;
    }
}
