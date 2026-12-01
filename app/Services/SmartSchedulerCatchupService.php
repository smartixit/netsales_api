<?php

namespace App\Services;

use App\Enums\ScheduledTaskStatus;
use App\Enums\ScheduledTaskType;
use App\Interfaces\ScheduledTaskRunRepositoryInterface;
use App\Services\Backup\BackupSettingsService;
use App\Models\ScheduledTaskRun;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * محرك الجدولة المركزي والاستدراك الذكي لجميع مهام NetSales.
 *
 * مصدر الحقيقة لدورات التنفيذ هو سجل قاعدة البيانات schedule_slot؛ ويستخدم
 * Cache فقط للتخفيف من التنافس وتصريف Queue، وليس لتحديد آخر تشغيل ناجح.
 */
class SmartSchedulerCatchupService
{
    public function __construct(
        protected ScheduledTaskRunRepositoryInterface $taskRunRepository,
        protected BackupSettingsService $backupSettings,
        protected QueueRecoveryService $queueRecovery,
        protected ?NotificationDeliveryService $notificationDeliveries = null
    ) {}

    /**
     * @return array<string, array{type: ScheduledTaskType, name: string, command: string, schedule: array}>
     */
    public function getTasks(): array
    {
        $tasks = [];

        foreach (ScheduledTaskType::cases() as $type) {
            $tasks[$type->value] = [
                'type' => $type,
                'name' => $type->label(),
                'command' => $type->command(),
                'schedule' => $type->schedule(),
                'catch_up_mode' => $type->catchUpMode(),
            ];
        }

        return $tasks;
    }

    /**
     * HTTP activity fallback is deliberately bounded and never starts queue workers.
     */
    public function runActivityTick(): array
    {
        return $this->runAllCatchupTasks(false, null, 2, false);
    }

    /**
     * يشغل الدورات المستحقة بترتيب موعدها، مع إمكانية تحديد المهمة أو فرض تشغيل يدوي.
     *
     * @return array{executed:array<string,array>,skipped:array<string,array>,server_time:string,queue_recovery:array}
     */
    public function runAllCatchupTasks(
        bool $force = false,
        ?string $singleTask = null,
        int $maxTasks = 100,
        bool $drainQueue = true
    ): array {
        $now = Carbon::now('Asia/Aden');
        $expiredDeliveries = ($this->notificationDeliveries ?? app(NotificationDeliveryService::class))
            ->expireStaleDeliveries();
        $expiredScheduledDeliveries = $this->taskRunRepository->expireStaleDeliverySlots();
        if ($expiredDeliveries > 0 || $expiredScheduledDeliveries > 0) {
            Log::warning('تم تحويل عمليات إرسال معلقة إلى حالة غير مؤكدة وتحتاج إلى تسوية.', [
                'queued_deliveries' => $expiredDeliveries,
                'scheduled_network_deliveries' => $expiredScheduledDeliveries,
            ]);
        }

        $maxTasks = max(1, min($maxTasks, 1000));
        $executedTasks = [];
        $skippedTasks = [];
        $dueTasks = [];
        $tasks = $this->getTasks();
        $selectedTasks = $singleTask === null
            ? $tasks
            : array_filter($tasks, fn (array $config, string $key): bool => $key === $singleTask || $config['command'] === $singleTask, ARRAY_FILTER_USE_BOTH);
        $perTaskLimit = max(1, (int) ceil($maxTasks / max(1, count($selectedTasks))));

        foreach ($selectedTasks as $key => $config) {
            if ($singleTask !== null && $key !== $singleTask && $config['command'] !== $singleTask) {
                continue;
            }

            if ($key === ScheduledTaskType::BACKUP_AUTO->value && ! $this->backupSettings->enabled()) {
                $skippedTasks[$key] = [
                    'name' => $config['name'],
                    'reason' => 'disabled_by_backup_settings',
                ];

                continue;
            }

            $schedule = $config['schedule'];
            $scheduledOccurrences = $force ? [$now->copy()] : $this->scheduledOccurrences($config['type'], $schedule, $now, $perTaskLimit);

            foreach ($scheduledOccurrences as $scheduledAt) {
                $dueTasks[] = [
                    'key' => $key.'@'.$scheduledAt->format('Y-m-d H:i:s'),
                    'config' => $config,
                    'scheduled_at' => $scheduledAt,
                ];
            }
        }

        usort($dueTasks, static function (array $left, array $right): int {
            $timeComparison = $left['scheduled_at']->getTimestamp() <=> $right['scheduled_at']->getTimestamp();

            return $timeComparison !== 0
                ? $timeComparison
                : strcmp($left['key'], $right['key']);
        });

        $processedSlots = 0;
        $blockedTypes = [];

        foreach ($dueTasks as $task) {
            if ($processedSlots >= max(0, $maxTasks)) {
                break;
            }
            $key = $task['key'];
            $config = $task['config'];
            /** @var Carbon $scheduledAt */
            $scheduledAt = $task['scheduled_at'];
            $type = $config['type'];
            if (isset($blockedTypes[$type->value])) {
                continue;
            }

            $leaseToken = $this->taskRunRepository->claimScheduledSlot($type, $scheduledAt);
            if ($leaseToken === null) {
                $skippedTasks[$key] = [
                    'name' => $config['name'],
                    'reason' => 'slot_already_claimed_or_completed',
                    'scheduled_for' => $scheduledAt->toDateTimeString(),
                ];
                $blockedTypes[$type->value] = true;

                continue;
            }

            $processedSlots++;
            $arguments = $this->commandArguments($type, $scheduledAt);

            try {
                $exitCode = Artisan::call($config['command'], $arguments);
                $output = trim(Artisan::output());
                $status = $exitCode === 0
                    ? ScheduledTaskStatus::COMPLETED
                    : ScheduledTaskStatus::FAILED;

                $finished = $this->taskRunRepository->finishScheduledSlot($type, $scheduledAt, $leaseToken, $status, [
                    'command' => $config['command'],
                    'arguments' => $arguments,
                    'scheduled_for' => $scheduledAt->toDateTimeString(),
                    'exit_code' => $exitCode,
                    'output' => $output,
                ]);

                $executedTasks[$key] = [
                    'name' => $config['name'],
                    'command' => $config['command'],
                    'status' => ! $finished ? 'lease_lost' : ($exitCode === 0 ? 'success' : 'failed'),
                    'exit_code' => $exitCode,
                    'output' => $output,
                    'scheduled_for' => $scheduledAt->toDateTimeString(),
                    'executed_at' => Carbon::now('Asia/Aden')->toDateTimeString(),
                ];

                try {
                    SystemLoggerService::log(
                        module: 'scheduler',
                        action: 'catchup_task_executed',
                        newData: [
                            'task' => $config['name'],
                            'command' => $config['command'],
                            'scheduled_for' => $scheduledAt->toDateTimeString(),
                            'exit_code' => $exitCode,
                            'output' => $output,
                        ]
                    );
                } catch (Throwable $loggingException) {
                    Log::warning('تعذر تسجيل أثر تنفيذ المهمة المجدولة: '.$loggingException->getMessage());
                }
                if ($exitCode !== 0 || ! $finished) {
                    $blockedTypes[$type->value] = true;
                }
            } catch (Throwable $exception) {
                Log::error("فشل تنفيذ {$config['command']}: ".$exception->getMessage(), [
                    'scheduled_for' => $scheduledAt->toDateTimeString(),
                    'trace' => $exception->getTraceAsString(),
                ]);

                try {
                    $this->taskRunRepository->finishScheduledSlot(
                        $type,
                        $scheduledAt,
                        $leaseToken,
                        ScheduledTaskStatus::FAILED,
                        [
                            'command' => $config['command'],
                            'scheduled_for' => $scheduledAt->toDateTimeString(),
                            'error' => $exception->getMessage(),
                        ]
                    );
                } catch (Throwable $recordException) {
                    Log::critical('تعذر تثبيت فشل المهمة في سجل الجدولة: '.$recordException->getMessage());
                }

                $executedTasks[$key] = [
                    'name' => $config['name'],
                    'command' => $config['command'],
                    'status' => 'error',
                    'error' => $exception->getMessage(),
                    'scheduled_for' => $scheduledAt->toDateTimeString(),
                    'executed_at' => Carbon::now('Asia/Aden')->toDateTimeString(),
                ];
                $blockedTypes[$type->value] = true;
            }
        }

        $queueRecovery = $drainQueue
            ? $this->queueRecovery->drainConfiguredConnections()
            : ['workers_started' => [], 'skipped' => [], 'failed' => []];

        return [
            'executed' => $executedTasks,
            'skipped' => $skippedTasks,
            'server_time' => $now->toDateTimeString(),
            'queue_recovery' => $queueRecovery,
        ];
    }

    private function scheduledOccurrences(ScheduledTaskType $type, array $schedule, Carbon $now, int $limit): array
    {
        $latestDue = $this->resolveScheduledOccurrence($schedule, $now);
        if ($latestDue === null) return [];
        /** @var ScheduledTaskRun|null $latestRun */
        $latestRun = $this->taskRunRepository->getLatestScheduledSlot($type);
        if ($latestRun === null) return [$latestDue];
        $lastAt = Carbon::parse((string) $latestRun->schedule_slot, 'Asia/Aden');
        $status = $latestRun->status instanceof ScheduledTaskStatus ? $latestRun->status : ScheduledTaskStatus::tryFrom((string) $latestRun->status);
        if ($lastAt->gt($now)) return [];
        if ($type === ScheduledTaskType::BACKUP_AUTO && $status === ScheduledTaskStatus::FAILED) {
            $retryAt = $this->backupSettings->runtime()['next_run_at'] ?? null;
            if (is_string($retryAt) && $retryAt !== '' && Carbon::parse($retryAt, 'Asia/Aden')->gt($now)) {
                return [];
            }
        }
        if ($status !== null && ! $status->isTerminal()) return [$lastAt];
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
            default => throw new \InvalidArgumentException('Unsupported scheduled task kind.'),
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

        if ($kind === 'every_minute') {
            return $now->copy()->startOfMinute();
        }

        if ($kind === 'every_fifteen_minutes') {
            $minute = intdiv($now->minute, 15) * 15;

            return $now->copy()->setTime($now->hour, $minute, 0);
        }

        if ($kind === 'twice_daily') {
            $times = $schedule['times'] ?? [];
            sort($times);

            $todayOccurrences = [];
            foreach ($times as $time) {
                $todayOccurrences[] = $this->atTime($now, $time);
            }

            foreach (array_reverse($todayOccurrences) as $occurrence) {
                if ($occurrence->lte($now)) {
                    return $occurrence;
                }
            }

            return $this->atTime($now->copy()->subDay(), end($times) ?: '00:00');
        }

        $time = $schedule['time'] ?? null;
        if ($time === null) {
            $time = $this->backupSettings->scheduleTime();
        }

        if ($kind === 'daily_at') {
            $occurrence = $this->atTime($now, $time);

            return $occurrence->gt($now) ? $occurrence->subDay() : $occurrence;
        }

        if ($kind === 'weekly_on') {
            $day = (int) ($schedule['day'] ?? 0);
            $daysBack = ($now->dayOfWeek - $day + 7) % 7;
            $occurrence = $now->copy()->startOfDay()->subDays($daysBack);
            $occurrence = $this->atTime($occurrence, $time);

            return $occurrence->gt($now) ? $occurrence->subWeek() : $occurrence;
        }

        if ($kind === 'monthly_on') {
            $day = max(1, (int) ($schedule['day'] ?? 1));
            $monthStart = $now->copy()->startOfMonth();
            $occurrence = $this->atTime($monthStart, $time)
                ->day(min($day, $monthStart->daysInMonth));

            if ($occurrence->gt($now)) {
                $previousMonth = $now->copy()->subMonthNoOverflow()->startOfMonth();
                $occurrence = $this->atTime($previousMonth, $time)
                    ->day(min($day, $previousMonth->daysInMonth));
            }

            return $occurrence;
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
            ScheduledTaskType::OUTBOX_PROCESS => [
                '--batch-size' => 500,
                '--lease-seconds' => 60,
            ],
            ScheduledTaskType::BILLING_PROCESS_RENEWALS,
            ScheduledTaskType::BILLING_PROCESS_DUNNING => [
                '--limit' => 500,
            ],
            ScheduledTaskType::BILLING_RECOGNIZE_REVENUE => [
                '--limit' => 500,
                '--date' => $scheduledAt->toDateString(),
            ],
            ScheduledTaskType::BACKUP_AUTO,
            ScheduledTaskType::REPORTS_DAILY_SMS => [
                '--date' => $scheduledAt->toDateString(),
            ],
            ScheduledTaskType::REPORTS_MONTHLY_SMS => [
                '--month' => $scheduledAt->format('Y-m'),
            ],
            ScheduledTaskType::ALERTS_LOW_BALANCE => [
                '--date' => $scheduledAt->toDateString(),
                '--slot' => $scheduledAt->format('H:i'),
            ],
            default => [],
        };
    }

}
