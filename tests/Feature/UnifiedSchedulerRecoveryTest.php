<?php

namespace Tests\Feature;

use App\Enums\ScheduledTaskStatus;
use App\Enums\ScheduledTaskType;
use App\Models\ScheduledTaskRun;
use App\Services\Backup\BackupSettingsService;
use App\Services\QueueRecoveryService;
use App\Services\SmartSchedulerCatchupService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Mockery;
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

    public function test_a_twenty_seven_hour_downtime_coalesces_billing_renewals_into_one_due_work_sweep(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 03:00:00', 'Asia/Aden'));
        ScheduledTaskRun::query()->create([
            'task_type' => ScheduledTaskType::BILLING_PROCESS_RENEWALS,
            'network_id' => null,
            'scope_key' => 'global',
            'target_date' => '2026-11-30',
            'schedule_slot' => '2026-11-30 00:00:00',
            'status' => ScheduledTaskStatus::COMPLETED,
            'lease_token' => 1,
        ]);

        $scheduledCalls = [];
        Artisan::shouldReceive('call')->once()->andReturnUsing(function (string $command, array $arguments) use (&$scheduledCalls): int {
            $this->assertSame('billing:process-renewals', $command);
            $scheduledCalls[] = $arguments;

            return 0;
        });
        Artisan::shouldReceive('output')->once()->andReturn('');

        $service = new SmartSchedulerCatchupService(
            app(\App\Interfaces\ScheduledTaskRunRepositoryInterface::class),
            app(BackupSettingsService::class),
            new QueueRecoveryService()
        );

        $result = $service->runAllCatchupTasks(false, 'billing:process-renewals', 100, false);

        $this->assertCount(1, $result['executed']);
        $this->assertCount(1, $scheduledCalls);
        $this->assertSame([['--limit' => 500]], $scheduledCalls);
        $this->assertDatabaseHas('scheduled_task_runs', [
            'task_type' => ScheduledTaskType::BILLING_PROCESS_RENEWALS->value,
            'scope_key' => 'global',
            'schedule_slot' => '2026-12-01 03:00:00',
            'status' => ScheduledTaskStatus::COMPLETED->value,
        ]);
    }




    public function test_backup_retry_backoff_is_respected_after_a_failed_scheduled_slot(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 12:00:00', 'Asia/Aden'));
        $slot = Carbon::parse('2026-12-01 03:00:00', 'Asia/Aden');
        ScheduledTaskRun::query()->create([
            'task_type' => ScheduledTaskType::BACKUP_AUTO,
            'network_id' => null,
            'scope_key' => 'global',
            'target_date' => '2026-12-01',
            'schedule_slot' => $slot->toDateTimeString(),
            'status' => ScheduledTaskStatus::FAILED,
            'lease_token' => 1,
            'locked_until' => now('Asia/Aden')->subMinute(),
        ]);

        $backupSettings = Mockery::mock(BackupSettingsService::class);
        $backupSettings->shouldReceive('enabled')->twice()->andReturn(true);
        $backupSettings->shouldReceive('scheduleTime')->twice()->andReturn('03:00');
        $backupSettings->shouldReceive('runtime')->twice()->andReturn([
            'next_run_at' => '2026-12-01 12:15:00',
        ]);

        Artisan::shouldReceive('call')
            ->once()
            ->with('backup:auto', ['--date' => '2026-12-01'])
            ->andReturn(0);
        Artisan::shouldReceive('output')->once()->andReturn('');

        $service = new SmartSchedulerCatchupService(
            app(\App\Interfaces\ScheduledTaskRunRepositoryInterface::class),
            $backupSettings,
            new QueueRecoveryService()
        );

        $early = $service->runAllCatchupTasks(false, 'backup:auto', 100, false);
        $this->assertSame([], $early['executed']);

        Carbon::setTestNow(Carbon::parse('2026-12-01 12:16:00', 'Asia/Aden'));
        $due = $service->runAllCatchupTasks(false, 'backup:auto', 100, false);

        $this->assertCount(1, $due['executed']);
        $this->assertDatabaseHas('scheduled_task_runs', [
            'task_type' => ScheduledTaskType::BACKUP_AUTO->value,
            'scope_key' => 'global',
            'schedule_slot' => '2026-12-01 03:00:00',
            'status' => ScheduledTaskStatus::COMPLETED->value,
            'lease_token' => 2,
        ]);
    }

    public function test_expired_network_scoped_delivery_leases_are_reconciled_as_uncertain(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 12:00:00', 'Asia/Aden'));
        ScheduledTaskRun::query()->create([
            'task_type' => ScheduledTaskType::REPORTS_DAILY_SMS,
            'network_id' => null,
            'scope_key' => 'network:55',
            'target_date' => '2026-12-01',
            'schedule_slot' => 'daily-summary',
            'status' => ScheduledTaskStatus::RUNNING,
            'lease_token' => 1,
            'locked_until' => now('Asia/Aden')->subMinute(),
        ]);

        $repository = app(\App\Repositories\ScheduledTaskRunRepository::class);

        $this->assertSame(1, $repository->expireStaleDeliverySlots());
        $this->assertDatabaseHas('scheduled_task_runs', [
            'task_type' => ScheduledTaskType::REPORTS_DAILY_SMS->value,
            'scope_key' => 'network:55',
            'schedule_slot' => 'daily-summary',
            'status' => ScheduledTaskStatus::UNCERTAIN->value,
        ]);
        $this->assertSame(0, $repository->expireStaleDeliverySlots());
    }

    public function test_each_task_uses_a_recovery_policy_that_matches_its_business_semantics(): void
    {
        foreach ([
            ScheduledTaskType::OUTBOX_PROCESS,
            ScheduledTaskType::BILLING_PROCESS_RENEWALS,
            ScheduledTaskType::BILLING_PROCESS_DUNNING,
            ScheduledTaskType::BILLING_RECOGNIZE_REVENUE,
            ScheduledTaskType::ALERTS_LOW_BALANCE,
            ScheduledTaskType::BACKUP_AUTO,
            ScheduledTaskType::NETWORK_POS_EXPIRE_AGREEMENTS,
            ScheduledTaskType::CLEANUP_USER_SESSIONS,
            ScheduledTaskType::CLEANUP_EXPIRED_OTP,
            ScheduledTaskType::SECURITY_LIFT_BANS,
            ScheduledTaskType::SYSTEM_PRUNE_LOGS,
            ScheduledTaskType::REPORTS_PURGE_EXPIRED_ARTIFACTS,
        ] as $type) {
            $this->assertSame('coalesce', $type->catchUpMode(), $type->value);
        }

        $this->assertSame('replay', ScheduledTaskType::REPORTS_DAILY_SMS->catchUpMode());
        $this->assertSame('replay', ScheduledTaskType::REPORTS_MONTHLY_SMS->catchUpMode());
    }


    public function test_backlog_commands_use_their_maximum_safe_batch_sizes(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 12:00:00', 'Asia/Aden'));
        $calls = [];

        Artisan::shouldReceive('call')->times(3)->andReturnUsing(function (string $command, array $arguments) use (&$calls): int {
            $calls[$command] = $arguments;

            return 0;
        });
        Artisan::shouldReceive('output')->times(3)->andReturn('');

        $service = new SmartSchedulerCatchupService(
            app(\App\Interfaces\ScheduledTaskRunRepositoryInterface::class),
            app(BackupSettingsService::class),
            new QueueRecoveryService()
        );

        $service->runAllCatchupTasks(false, 'outbox:process', 100, false);
        $service->runAllCatchupTasks(false, 'billing:process-renewals', 100, false);
        $service->runAllCatchupTasks(false, 'billing:recognize-revenue', 100, false);

        $this->assertSame(['--batch-size' => 500, '--lease-seconds' => 60], $calls['outbox:process']);
        $this->assertSame(['--limit' => 500], $calls['billing:process-renewals']);
        $this->assertSame(['--limit' => 500, '--date' => '2026-12-01'], $calls['billing:recognize-revenue']);
    }

    public function test_three_days_of_daily_summary_cycles_are_replayed_with_their_original_dates(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-04 21:00:00', 'Asia/Aden'));
        ScheduledTaskRun::query()->create([
            'task_type' => ScheduledTaskType::REPORTS_DAILY_SMS,
            'network_id' => null,
            'scope_key' => 'global',
            'target_date' => '2026-12-01',
            'schedule_slot' => '2026-12-01 20:00:00',
            'status' => ScheduledTaskStatus::COMPLETED,
            'lease_token' => 1,
        ]);

        $scheduledDates = [];
        Artisan::shouldReceive('call')->times(3)->andReturnUsing(function (string $command, array $arguments) use (&$scheduledDates): int {
            $this->assertSame('reports:daily-summary-sms', $command);
            $scheduledDates[] = $arguments['--date'];

            return 0;
        });
        Artisan::shouldReceive('output')->times(3)->andReturn('');

        $service = new SmartSchedulerCatchupService(
            app(\App\Interfaces\ScheduledTaskRunRepositoryInterface::class),
            app(BackupSettingsService::class),
            new QueueRecoveryService()
        );

        $result = $service->runAllCatchupTasks(false, 'reports:daily-summary-sms', 100, false);

        $this->assertCount(3, $result['executed']);
        $this->assertSame(['2026-12-02', '2026-12-03', '2026-12-04'], $scheduledDates);
        $this->assertDatabaseHas('scheduled_task_runs', [
            'task_type' => ScheduledTaskType::REPORTS_DAILY_SMS->value,
            'scope_key' => 'global',
            'schedule_slot' => '2026-12-04 20:00:00',
            'status' => ScheduledTaskStatus::COMPLETED->value,
        ]);
    }


    public function test_uncertain_external_delivery_is_terminal_and_the_scheduler_advances_to_the_next_cycle(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-02 21:00:00', 'Asia/Aden'));
        ScheduledTaskRun::query()->create([
            'task_type' => ScheduledTaskType::REPORTS_DAILY_SMS,
            'network_id' => null,
            'scope_key' => 'global',
            'target_date' => '2026-12-01',
            'schedule_slot' => '2026-12-01 20:00:00',
            'status' => ScheduledTaskStatus::UNCERTAIN,
            'lease_token' => 1,
        ]);

        $dates = [];
        Artisan::shouldReceive('call')->once()->andReturnUsing(function (string $command, array $arguments) use (&$dates): int {
            $this->assertSame('reports:daily-summary-sms', $command);
            $dates[] = $arguments['--date'];

            return 0;
        });
        Artisan::shouldReceive('output')->once()->andReturn('');

        $service = new SmartSchedulerCatchupService(
            app(\App\Interfaces\ScheduledTaskRunRepositoryInterface::class),
            app(BackupSettingsService::class),
            new QueueRecoveryService()
        );

        $result = $service->runAllCatchupTasks(false, 'reports:daily-summary-sms', 100, false);

        $this->assertCount(1, $result['executed']);
        $this->assertSame(['2026-12-02'], $dates);
        $this->assertDatabaseHas('scheduled_task_runs', [
            'task_type' => ScheduledTaskType::REPORTS_DAILY_SMS->value,
            'scope_key' => 'global',
            'schedule_slot' => '2026-12-01 20:00:00',
            'status' => ScheduledTaskStatus::UNCERTAIN->value,
        ]);
    }

    public function test_occurrence_lease_is_exclusive_and_fences_a_stale_worker(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 12:00:00', 'Asia/Aden'));
        $repository = app(\App\Repositories\ScheduledTaskRunRepository::class);
        $slot = Carbon::parse('2026-12-01 11:45:00', 'Asia/Aden');

        $firstToken = $repository->claimScheduledSlot(ScheduledTaskType::BILLING_PROCESS_RENEWALS, $slot, 1800);
        $this->assertSame(1, $firstToken);
        $this->assertNull($repository->claimScheduledSlot(ScheduledTaskType::BILLING_PROCESS_RENEWALS, $slot, 1800));

        Carbon::setTestNow(Carbon::parse('2026-12-01 12:31:00', 'Asia/Aden'));
        $secondToken = $repository->claimScheduledSlot(ScheduledTaskType::BILLING_PROCESS_RENEWALS, $slot, 1800);
        $this->assertSame(2, $secondToken);

        $this->assertFalse($repository->finishScheduledSlot(
            ScheduledTaskType::BILLING_PROCESS_RENEWALS, $slot, (int) $firstToken, ScheduledTaskStatus::COMPLETED
        ));
        $this->assertTrue($repository->finishScheduledSlot(
            ScheduledTaskType::BILLING_PROCESS_RENEWALS, $slot, (int) $secondToken, ScheduledTaskStatus::COMPLETED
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
