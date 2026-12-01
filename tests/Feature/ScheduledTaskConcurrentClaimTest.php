<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ScheduledTaskConcurrentClaimTest extends TestCase
{
    public function test_two_independent_workers_cannot_claim_the_same_schedule_slot(): void
    {
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('This multi-process row-lock test requires MySQL.');
        }

        $slot = '2099-12-31 23:59:00';
        $taskType = 'billing_process_renewals';

        DB::table('scheduled_task_runs')
            ->where('task_type', $taskType)
            ->where('scope_key', 'global')
            ->where('schedule_slot', $slot)
            ->delete();

        $script = <<<'PHP'
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
usleep(250000);
$repository = $app->make(\App\Interfaces\ScheduledTaskRunRepositoryInterface::class);
$token = $repository->claimScheduledSlot(
    \App\Enums\ScheduledTaskType::BILLING_PROCESS_RENEWALS,
    \Carbon\Carbon::parse('2099-12-31 23:59:00', 'Asia/Aden'),
    1800
);
echo $token === null ? 'null' : (string) $token;
PHP;

        $processes = [
            new Process([PHP_BINARY, '-r', $script], base_path(), null, null, 30),
            new Process([PHP_BINARY, '-r', $script], base_path(), null, null, 30),
        ];

        try {
            foreach ($processes as $process) {
                $process->start();
            }

            $outputs = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
                $outputs[] = trim($process->getOutput());
            }

            sort($outputs);
            $this->assertSame(['1', 'null'], $outputs);
            $this->assertSame(1, DB::table('scheduled_task_runs')
                ->where('task_type', $taskType)
                ->where('scope_key', 'global')
                ->where('schedule_slot', $slot)
                ->count());
        } finally {
            DB::table('scheduled_task_runs')
                ->where('task_type', $taskType)
                ->where('scope_key', 'global')
                ->where('schedule_slot', $slot)
                ->delete();
        }
    }
}
