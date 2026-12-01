<?php

namespace App\Services;

use App\Enums\ScheduledTaskStatus;
use App\Enums\ScheduledTaskType;
use App\Interfaces\ScheduledTaskRunRepositoryInterface;
use App\Models\ScheduledTaskRun;
use App\Services\Backup\BackupSettingsService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Throwable;

class SmartSchedulerCatchupService
{
    public function __construct(
        protected ScheduledTaskRunRepositoryInterface $taskRunRepository,
        protected BackupSettingsService $backupSettings,
        protected QueueRecoveryService $queueRecovery
    ) {}

    public function getTasks(): array
    {
        $tasks = [];
        foreach (ScheduledTaskType::cases() as $type) {
            $tasks[$type->value] = [
                'type' => $type, 'name' => $type->label(),
                'command' => $type->command(), 'schedule' => $type->schedule(),
                'catch_up_mode' => $type->catchUpMode(),
            ];
        }
        return $tasks;
    }

    public function runActivityTick(): array
    {
        return $this->runAllCatchupTasks(false, null, 2, false);
    }

    public function runAllCatchupTasks(bool $force = false, ?string $singleTask = null, int $maxTasks = 100, bool $drainQueue = true): array
    {
        $now = Carbon::now('Asia/Aden');
        $executed = [];
        $skipped = [];
        $due = [];
        $maxTasks = max(1, min($maxTasks, 1000));

        foreach ($this->getTasks() as $key => $config) {
            if ($singleTask !== null && $key !== $singleTask && $config['command'] !== $singleTask) continue;
            if ($config['type'] === ScheduledTaskType::BACKUP_AUTO && ! $this->backupSettings->enabled()) {
                $skipped[$key] = ['name' => $config['name'], 'reason' => 'disabled_by_backup_settings'];
                continue;
            }
            $occurrences = $force
                ? [$now->copy()]
                : $this->scheduledOccurrences($config['type'], $config['schedule'], $now, $maxTasks);
            foreach ($occurrences as $scheduledAt) {
                $due[] = ['key' => $key.'@'.$scheduledAt->format('Y-m-d H:i:s'), 'config' => $config, 'scheduled_at' => $scheduledAt];
            }
        }

        usort($due, static function (array $a, array $b): int {
            return ($a['scheduled_at']->getTimestamp() <=> $b['scheduled_at']->getTimestamp())
                ?: strcmp($a['key'], $b['key']);
        });

        $processed = 0;
        $blocked = [];
        foreach ($due as $task) {
            if ($processed >= $maxTasks) break;
            $type = $task['config']['type'];
            if (isset($blocked[$type->value])) continue;
            $scheduledAt = $task['scheduled_at'];
            $token = $this->taskRunRepository->claimScheduledSlot($type, $scheduledAt);
            if ($token === null) {
                $skipped[$task['key']] = ['name' => $task['config']['name'], 'reason' => 'slot_leased_or_already_completed'];
                $blocked[$type->value] = true;
                continue;
            }

            $processed++;
            $arguments = $this->commandArguments($type, $scheduledAt);
            try {
                $exitCode = Artisan::call($task['config']['command'], $arguments);
                $output = trim(Artisan::output());
                $status = $exitCode === 0 ? ScheduledTaskStatus::COMPLETED : ScheduledTaskStatus::FAILED;
                $finished = $this->taskRunRepository->finishScheduledSlot($type, $scheduledAt, $token, $status, [
                    'command' => $task['config']['command'], 'arguments' => $arguments,
                    'scheduled_for' => $scheduledAt->toDateTimeString(), 'exit_code' => $exitCode, 'output' => $output,
                ]);
                $executed[$task['key']] = [
                    'name' => $task['config']['name'], 'command' => $task['config']['command'],
                    'status' => $finished ? ($exitCode === 0 ? 'success' : 'failed') : 'lease_lost',
                    'exit_code' => $exitCode, 'output' => $output, 'scheduled_for' => $scheduledAt->toDateTimeString(),
                ];
                if ($exitCode !== 0 || ! $finished) $blocked[$type->value] = true;
            } catch (Throwable $exception) {
                Log::error('Scheduled command failed: '.$task['config']['command'], [
                    'scheduled_for' => $scheduledAt->toDateTimeString(), 'exception' => $exception->getMessage(),
                ]);
                $this->taskRunRepository->finishScheduledSlot($type, $scheduledAt, $token, ScheduledTaskStatus::FAILED, [
                    'command' => $task['config']['command'], 'scheduled_for' => $scheduledAt->toDateTimeString(),
                    'error' => $exception->getMessage(),
                ]);
                $executed[$task['key']] = [
                    'name' => $task['config']['name'], 'command' => $task['config']['command'],
                    'status' => 'error', 'error' => $exception->getMessage(),
                ];
                $blocked[$type->value] = true;
            }
        }

        $queue = $drainQueue ? $this->queueRecovery->drainConfiguredConnections()
            : ['processed' => [], 'skipped' => [], 'failed' => []];

        return ['executed' => $executed, 'skipped' => $skipped, 'server_time' => $now->toDateTimeString(), 'queue_recovery' => $queue];
    }

    private function scheduledOccurrences(ScheduledTaskType $type, array $schedule, Carbon $now, int $limit): array
    {
        $latestDue = $this->resolveScheduledOccurrence($schedule, $now);
        if ($latestDue === null) return [];
        /** @var ScheduledTaskRun|null $latest */
        $latest = $this->taskRunRepository->getLatestScheduledSlot($type);
        if ($latest === null) return [$latestDue];

        $lastAt = Carbon::parse((string) $latest->schedule_slot, 'Asia/Aden');
        $status = $latest->status instanceof ScheduledTaskStatus ? $latest->status : ScheduledTaskStatus::tryFrom((string) $latest->status);
        if ($status?->isSuccess() === false) return [$lastAt];
        if ($lastAt->gt($now)) return [];

        $next = $this->nextScheduledOccurrence($schedule, $lastAt);
        if ($next->gt($latestDue)) return [];
        if ($type->catchUpMode() === 'coalesce') return [$latestDue];

        $slots = [];
        while ($next->lte($latestDue) && count($slots) < $limit) {
            $slots[] = $next;
            $next = $this->nextScheduledOccurrence($schedule, $next);
        }
        return $slots;
    }

    private function nextScheduledOccurrence(array $schedule, Carbon $previous): Carbon
    {
        return match ($schedule['kind'] ?? null) {
            'every_minute' => $previous->copy()->startOfMinute()->addMinute(),
            'every_fifteen_minutes' => $previous->copy()->startOfMinute()->addMinutes(15),
            'twice_daily' => $this->nextTwiceDaily($schedule, $previous),
            'daily_at' => $this->atTime($previous->copy()->startOfDay()->addDay(), (string) ($schedule['time'] ?? $this->backupSettings->scheduleTime())),
            'weekly_on' => $this->nextWeekly($schedule, $previous),
            'monthly_on' => $this->nextMonthly($schedule, $previous),
            default => throw new \InvalidArgumentException('Unsupported schedule kind.'),
        };
    }

    private function nextTwiceDaily(array $schedule, Carbon $previous): Carbon
    {
        $times = array_values($schedule['times'] ?? []);
        sort($times);
        for ($offset = 0; $offset <= 1; $offset++) {
            $date = $previous->copy()->startOfDay()->addDays($offset);
            foreach ($times as $time) {
                $candidate = $this->atTime($date, (string) $time);
                if ($candidate->gt($previous)) return $candidate;
            }
        }
        throw new \LogicException('No next twice-daily occurrence found.');
    }

    private function nextWeekly(array $schedule, Carbon $previous): Carbon
    {
        $date = $previous->copy()->startOfDay()->addDay();
        $day = (int) ($schedule['day'] ?? 0);
        while ($date->dayOfWeek !== $day) $date->addDay();
        return $this->atTime($date, (string) ($schedule['time'] ?? '00:00'));
    }

    private function nextMonthly(array $schedule, Carbon $previous): Carbon
    {
        $month = $previous->copy()->startOfMonth()->addMonthNoOverflow();
        $day = max(1, (int) ($schedule['day'] ?? 1));
        return $this->atTime($month->day(min($day, $month->daysInMonth)), (string) ($schedule['time'] ?? '00:00'));
    }

    private function resolveScheduledOccurrence(array $schedule, Carbon $now): ?Carbon
    {
        $kind = $schedule['kind'] ?? null;
        if ($kind === 'every_minute') return $now->copy()->startOfMinute();
        if ($kind === 'every_fifteen_minutes') return $now->copy()->setTime($now->hour, intdiv($now->minute, 15) * 15, 0);
        if ($kind === 'twice_daily') {
            $times = $schedule['times'] ?? [];
            sort($times);
            foreach (array_reverse($times) as $time) {
                $candidate = $this->atTime($now, (string) $time);
                if ($candidate->lte($now)) return $candidate;
            }
            return $this->atTime($now->copy()->subDay(), (string) (end($times) ?: '00:00'));
        }
        $time = $schedule['time'] ?? $this->backupSettings->scheduleTime();
        if ($kind === 'daily_at') {
            $candidate = $this->atTime($now, (string) $time);
            return $candidate->gt($now) ? $candidate->subDay() : $candidate;
        }
        if ($kind === 'weekly_on') {
            $day = (int) ($schedule['day'] ?? 0);
            $date = $now->copy()->startOfDay()->subDays(($now->dayOfWeek - $day + 7) % 7);
            $candidate = $this->atTime($date, (string) $time);
            return $candidate->gt($now) ? $candidate->subWeek() : $candidate;
        }
        if ($kind === 'monthly_on') {
            $day = max(1, (int) ($schedule['day'] ?? 1));
            $month = $now->copy()->startOfMonth();
            $candidate = $this->atTime($month->day(min($day, $month->daysInMonth)), (string) $time);
            if ($candidate->gt($now)) {
                $month = $now->copy()->subMonthNoOverflow()->startOfMonth();
                $candidate = $this->atTime($month->day(min($day, $month->daysInMonth)), (string) $time);
            }
            return $candidate;
        }
        return null;
    }

    private function atTime(Carbon $date, string $time): Carbon
    {
        [$hour, $minute] = array_pad(array_map('intval', explode(':', $time)), 2, 0);
        return $date->copy()->setTime($hour, $minute, 0);
    }

    private function commandArguments(ScheduledTaskType $type, Carbon $scheduledAt): array
    {
        return match ($type) {
            ScheduledTaskType::BACKUP_AUTO, ScheduledTaskType::REPORTS_DAILY_SMS => ['--date' => $scheduledAt->toDateString()],
            ScheduledTaskType::REPORTS_MONTHLY_SMS => ['--month' => $scheduledAt->format('Y-m')],
            ScheduledTaskType::ALERTS_LOW_BALANCE => ['--date' => $scheduledAt->toDateString(), '--slot' => $scheduledAt->format('H:i')],
            default => [],
        };
    }
}
