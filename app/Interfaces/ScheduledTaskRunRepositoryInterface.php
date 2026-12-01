<?php

namespace App\Interfaces;

use App\Enums\ScheduledTaskStatus;
use App\Enums\ScheduledTaskType;
use App\Models\ScheduledTaskRun;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Collection;

interface ScheduledTaskRunRepositoryInterface extends BaseRepositoryInterface
{
    public function getFiltered(array $filters = [], array $relations = []): Collection|CursorPaginator;
    public function getSummaryStats(): array;
    public function wasExecuted(ScheduledTaskType|string $taskType, ?int $networkId, string $targetDate, string $scheduleSlot = 'default'): bool;
    public function recordRun(ScheduledTaskType|string $taskType, ?int $networkId, string $targetDate, ScheduledTaskStatus|string $status, ?array $extra = null, string $scheduleSlot = 'default'): ScheduledTaskRun;
    public function getLatestScheduledSlot(ScheduledTaskType $taskType): ?ScheduledTaskRun;

    /** Returns a monotonically increasing fencing token, or null when another worker owns/completed the slot. */
    public function claimScheduledSlot(ScheduledTaskType $taskType, Carbon $scheduledAt, int $leaseSeconds = 1800): ?int;

    /** A stale worker cannot finish a slot after its lease has been taken over. */
    public function finishScheduledSlot(ScheduledTaskType $taskType, Carbon $scheduledAt, int $leaseToken, ScheduledTaskStatus $status, ?array $extra = null): bool;
}
