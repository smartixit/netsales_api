<?php

namespace Tests\Feature;

use App\Enums\ScheduledTaskStatus;
use App\Enums\ScheduledTaskType;
use App\Models\ScheduledTaskRun;
use App\Repositories\ScheduledTaskRunRepository;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class UnifiedSchedulerRecoveryTest extends TestCase
{
    use DatabaseTransactions;

    public function test_every_scheduled_task_declares_an_explicit_recovery_policy(): void
    {
        foreach (ScheduledTaskType::cases() as $type) {
            $this->assertContains($type->catchUpMode(), ['replay', 'coalesce'], $type->value);
            $this->assertNotEmpty($type->command(), $type->value);
            $this->assertArrayHasKey('kind', $type->schedule(), $type->value);
        }
    }

    public function test_occurrence_lease_is_exclusive_and_fences_a_stale_worker(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 12:00:00', 'Asia/Aden'));
        $repository = app(ScheduledTaskRunRepository::class);
        $slot = Carbon::parse('2026-12-01 11:45:00', 'Asia/Aden');

        $firstToken = $repository->claimScheduledSlot(ScheduledTaskType::BILLING_PROCESS_RENEWALS, $slot, 1800);
        $this->assertSame(1, $firstToken);

        // A competing worker cannot claim an occurrence while the lease is valid.
        $this->assertNull($repository->claimScheduledSlot(ScheduledTaskType::BILLING_PROCESS_RENEWALS, $slot, 1800));

        // Once the lease expires, recovery takes over with a larger fencing token.
        Carbon::setTestNow(Carbon::parse('2026-12-01 12:31:00', 'Asia/Aden'));
        $secondToken = $repository->claimScheduledSlot(ScheduledTaskType::BILLING_PROCESS_RENEWALS, $slot, 1800);
        $this->assertSame(2, $secondToken);

        // The stale worker cannot overwrite the new owner's result.
        $this->assertFalse($repository->finishScheduledSlot(
            ScheduledTaskType::BILLING_PROCESS_RENEWALS,
            $slot,
            (int) $firstToken,
            ScheduledTaskStatus::COMPLETED
        ));

        $this->assertTrue($repository->finishScheduledSlot(
            ScheduledTaskType::BILLING_PROCESS_RENEWALS,
            $slot,
            (int) $secondToken,
            ScheduledTaskStatus::COMPLETED
        ));

        $run = ScheduledTaskRun::query()->where('task_type', ScheduledTaskType::BILLING_PROCESS_RENEWALS)
            ->where('schedule_slot', $slot->format('Y-m-d H:i:s'))->firstOrFail();
        $this->assertSame(ScheduledTaskStatus::COMPLETED, $run->status);
        $this->assertSame(2, $run->lease_token);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }
}
