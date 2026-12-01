<?php

namespace App\Console\Commands;

use App\Services\SmartSchedulerCatchupService;
use Illuminate\Console\Command;

/**
 * أمر تشغيل محرك التعويض الذكي للمهام المجدولة الفائتة.
 */
class RunScheduleCatchup extends Command
{
    protected $signature = 'schedule:catchup 
                            {--force : Force execution of all tasks regardless of last run time}
                            {--task= : Run only a specific task key or command}
                            {--max-slots=100 : Maximum number of scheduled occurrences to process per tick}';

    protected $description = 'ينفذ المهام المجدولة الفائتة تلقائياً عبر محرك التعويض الذكي (Smart Scheduler Catch-up Engine)';

    public function handle(SmartSchedulerCatchupService $service): int
    {
        $force = (bool) $this->option('force');
        $task = $this->option('task');
        $maxSlots = max(1, min((int) $this->option('max-slots'), 1000));

        $this->info('🚀 بدء فحص وتشغيل محرك التعويض الذكي للمهام المجدولة...');
        if ($force) {
            $this->warn('⚠️ تم تفعيل وضع الإجبار (--force): سيتم تشغيل المهام بغض النظر عن تاريخ التنفيذ السابق.');
        }

        $result = $service->runAllCatchupTasks($force, $task, $maxSlots);

        if (! empty($result['executed'])) {
            $this->info('✅ المهام التي تم تنفيذها:');
            foreach ($result['executed'] as $item) {
                $statusIcon = $item['status'] === 'success' ? '✔' : '✖';
                $this->line("  [{$statusIcon}] {$item['name']} ({$item['command']}): {$item['status']}");
                if (! empty($item['output'])) {
                    $this->comment('      المخرجات: '.$item['output']);
                }
            }
        } else {
            $this->info('ℹ️ لا توجد أي مهام مجدولة فائتة أو مستحقة حالياً.');
        }

        $queue = $result['queue_recovery'];
        $this->line(sprintf('Queue recovery: %d bounded workers started, %d skipped, %d failed.', count($queue['workers_started']), count($queue['skipped']), count($queue['failed'])));

        return empty($queue['failed']) ? self::SUCCESS : self::FAILURE;
    }
}
