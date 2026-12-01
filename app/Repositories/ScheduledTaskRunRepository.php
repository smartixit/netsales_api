<?php

namespace App\Repositories;

use App\Enums\ScheduledTaskStatus;
use App\Enums\ScheduledTaskType;
use App\Interfaces\ScheduledTaskRunRepositoryInterface;
use App\Models\ScheduledTaskRun;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class ScheduledTaskRunRepository extends BaseRepository implements ScheduledTaskRunRepositoryInterface
{
    public function __construct(ScheduledTaskRun $model) { parent::__construct($model); }

    public function getFiltered(array $filters = [], array $relations = []): Collection|CursorPaginator
    {
        $query = $this->model->newQuery()->with($relations ?: ['network']);
        if (!empty($filters['task_type'])) {
            $value = $filters['task_type'] instanceof ScheduledTaskType ? $filters['task_type']->value : (string)$filters['task_type'];
            $query->where('task_type', $value);
        }
        if (isset($filters['network_id'])) {
            $filters['network_id'] === 'null' || $filters['network_id'] === null
                ? $query->whereNull('network_id') : $query->forNetwork((int)$filters['network_id']);
        }
        if (!empty($filters['target_date'])) $query->whereDate('target_date', $filters['target_date']);
        if (!empty($filters['status'])) $query->status($filters['status']);
        $perPage = min(max(1, (int)($filters['per_page'] ?? 15)), 50);
        return !empty($filters['all']) ? $query->orderBy('id', 'desc')->get() : $query->orderBy('id', 'desc')->cursorPaginate($perPage);
    }

    public function getSummaryStats(): array
    {
        $today = Carbon::now('Asia/Aden')->toDateString();
        return [
            'today_total' => $this->model->newQuery()->targetDate($today)->count(),
            'today_sent' => $this->model->newQuery()->targetDate($today)->successful()->count(),
            'today_failed' => $this->model->newQuery()->failed()->count(),
            'total_records' => $this->model->newQuery()->count(),
            'total_failed' => $this->model->newQuery()->failed()->count(),
            'server_time' => Carbon::now('Asia/Aden')->toDateTimeString(),
        ];
    }

    public function wasExecuted(ScheduledTaskType|string $taskType, ?int $networkId, string $targetDate, string $scheduleSlot = 'default'): bool
    {
        $value = $taskType instanceof ScheduledTaskType ? $taskType->value : $taskType;
        return $this->model->newQuery()->where('task_type', $value)->where('scope_key', $this->scopeKey($networkId))
            ->where('schedule_slot', $scheduleSlot)->targetDate($targetDate)->successful()->exists();
    }

    public function recordRun(ScheduledTaskType|string $taskType, ?int $networkId, string $targetDate, ScheduledTaskStatus|string $status, ?array $extra = null, string $scheduleSlot = 'default'): ScheduledTaskRun
    {
        $type = $taskType instanceof ScheduledTaskType ? $taskType->value : $taskType;
        $statusValue = $status instanceof ScheduledTaskStatus ? $status->value : $status;
        return $this->model->newQuery()->updateOrCreate([
            'task_type' => $type, 'scope_key' => $this->scopeKey($networkId), 'target_date' => $targetDate, 'schedule_slot' => $scheduleSlot,
        ], [
            'network_id' => $networkId, 'status' => $statusValue, 'extra' => $extra,
            'sent_at' => Carbon::now('Asia/Aden'), 'finished_at' => Carbon::now('Asia/Aden'), 'locked_until' => null,
        ]);
    }

    public function getLatestScheduledSlot(ScheduledTaskType $taskType): ?ScheduledTaskRun
    {
        return $this->model->newQuery()->where('task_type', $taskType->value)->where('scope_key', 'global')
            ->whereRaw('LENGTH(schedule_slot) = 19')->whereRaw("SUBSTRING(schedule_slot, 5, 1) = '-'")
            ->orderByDesc('schedule_slot')->first();
    }

    public function claimScheduledSlot(ScheduledTaskType $taskType, Carbon $scheduledAt, int $leaseSeconds = 1800): ?int
    {
        return DB::transaction(function () use ($taskType, $scheduledAt, $leaseSeconds): ?int {
            $now = Carbon::now('Asia/Aden');
            $date = $scheduledAt->toDateString();
            $slot = $scheduledAt->format('Y-m-d H:i:s');
            $inserted = DB::table($this->model->getTable())->insertOrIgnore([
                'task_type' => $taskType->value, 'network_id' => null, 'scope_key' => 'global',
                'target_date' => $date, 'schedule_slot' => $slot, 'status' => ScheduledTaskStatus::RUNNING->value,
                'lease_token' => 1, 'started_at' => $now, 'locked_until' => $now->copy()->addSeconds(max(60, $leaseSeconds)),
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $run = $this->model->newQuery()->where('task_type', $taskType->value)->where('scope_key', 'global')
                ->whereDate('target_date', $date)->where('schedule_slot', $slot)->lockForUpdate()->firstOrFail();
            if ($inserted > 0) return (int)$run->lease_token;

            $status = $run->status instanceof ScheduledTaskStatus ? $run->status : ScheduledTaskStatus::tryFrom((string)$run->status);
            if ($status?->isSuccess() || ($run->locked_until?->isFuture()
                && in_array($status, [ScheduledTaskStatus::RUNNING, ScheduledTaskStatus::FAILED], true))) return null;

            $token = (int)$run->lease_token + 1;
            $run->forceFill([
                'status' => ScheduledTaskStatus::RUNNING, 'lease_token' => $token,
                'started_at' => $now, 'finished_at' => null, 'locked_until' => $now->copy()->addSeconds(max(60, $leaseSeconds)),
                'sent_at' => null, 'extra' => null,
            ])->save();
            return $token;
        }, 3);
    }

    public function finishScheduledSlot(ScheduledTaskType $taskType, Carbon $scheduledAt, int $leaseToken, ScheduledTaskStatus $status, ?array $extra = null): bool
    {
        $now = Carbon::now('Asia/Aden');
        return $this->model->newQuery()->where('task_type', $taskType->value)->where('scope_key', 'global')
            ->whereDate('target_date', $scheduledAt->toDateString())->where('schedule_slot', $scheduledAt->format('Y-m-d H:i:s'))
            ->where('lease_token', $leaseToken)->where('status', ScheduledTaskStatus::RUNNING)
            ->update([
                'status' => $status->value, 'extra' => $extra, 'sent_at' => $now, 'finished_at' => $now,
                'locked_until' => $status === ScheduledTaskStatus::FAILED ? $now->copy()->addMinute() : null,
                'updated_at' => $now,
            ]) === 1;
    }

    private function scopeKey(?int $networkId): string { return $networkId === null ? 'global' : 'network:'.$networkId; }
}
