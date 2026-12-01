<?php

namespace Tests\Unit;

use App\Enums\BackupStatus;
use App\Models\BackupJob;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BackupJobStatusTest extends TestCase
{
    #[DataProvider('backupStatusProvider')]
    public function test_is_finalized_uses_the_enum_cast(BackupStatus $status, bool $expected): void
    {
        $job = new BackupJob(['status' => $status->value]);

        $this->assertSame($status, $job->status);
        $this->assertSame($expected, $job->isFinalized());
    }

    public static function backupStatusProvider(): array
    {
        return [
            'queued is not final' => [BackupStatus::QUEUED, false],
            'running is not final' => [BackupStatus::RUNNING, false],
            'success is final' => [BackupStatus::SUCCESS, true],
            'failed is final' => [BackupStatus::FAILED, true],
        ];
    }
}
