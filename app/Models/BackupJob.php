<?php

namespace App\Models;

use App\Enums\BackupStatus;
use App\Enums\BackupType;
use App\Traits\ExactDateSerialization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property BackupStatus $status
 * @property BackupType $backup_type
 */
class BackupJob extends Model
{
    use ExactDateSerialization;
    use SoftDeletes;

    protected $table = 'backup_jobs';

    protected $primaryKey = 'backup_job_id';

    protected $fillable = [
        'job_uuid',
        'backup_type',
        'status',
        'stage',
        'file_name',
        'file_size_bytes',
        'archive_sha256',
        'drive_file_id',
        'drive_web_view_link',
        'drive_folder_id',
        'manifest_summary',
        'extra',
        'error_message',
        'started_at',
        'finished_at',
        'duration_ms',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'backup_type' => BackupType::class,
            'status' => BackupStatus::class,
            'file_size_bytes' => 'integer',
            'manifest_summary' => 'array',
            'extra' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'duration_ms' => 'integer',
            'created_by' => 'integer',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'user_id');
    }

    public function isFinalized(): bool
    {
        return in_array($this->status, [BackupStatus::SUCCESS, BackupStatus::FAILED], true);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', [BackupStatus::QUEUED->value, BackupStatus::RUNNING->value]);
    }

    public function scopeSuccessful(Builder $query): Builder
    {
        return $query->where('status', BackupStatus::SUCCESS->value);
    }

    public function scopeStatus(Builder $query, BackupStatus|string $status): Builder
    {
        $val = $status instanceof BackupStatus ? $status : BackupStatus::tryFrom((string) $status);

        return $val ? $query->where('status', $val->value) : $query->where('status', $status);
    }

    public function scopeStale(Builder $query, \DateTimeInterface $threshold): Builder
    {
        return $query->whereIn('status', [BackupStatus::QUEUED->value, BackupStatus::RUNNING->value])
            ->where('started_at', '<', $threshold);
    }
}
