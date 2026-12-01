<?php

namespace App\Services;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Throwable;

/**
 * تصريف محدود للطوابير الدائمة المعرفة فعلياً في queue.connections.
 *
 * This is a scheduler fallback, not a replacement for supervised long-running
 * queue workers. Failed jobs are deliberately not replayed automatically.
 */
class QueueRecoveryService
{
    private const NON_DURABLE_DRIVERS = ['sync', 'null', 'deferred', 'background'];

    /**
     * Start a bounded worker for each configured durable connection/queue.
     *
     * @return array{workers_started:array<int,array<string,mixed>>,skipped:array<int,array<string,mixed>>,failed:array<int,array<string,mixed>>}
     */
    public function drainConfiguredConnections(): array
    {
        $connections = (array) config('queue.connections', []);
        $defaultConnection = (string) config('queue.default', '');
        $summary = ['workers_started' => [], 'skipped' => [], 'failed' => []];

        foreach ($connections as $connectionName => $connectionConfig) {
            if (! is_array($connectionConfig)) {
                continue;
            }

            $driver = (string) ($connectionConfig['driver'] ?? '');
            if (in_array($driver, self::NON_DURABLE_DRIVERS, true)) {
                $summary['skipped'][] = [
                    'connection' => $connectionName,
                    'reason' => 'non_durable_driver',
                ];

                continue;
            }

            if (! $this->isConfiguredConnection(
                (string) $connectionName,
                $connectionConfig,
                $defaultConnection
            )) {
                $summary['skipped'][] = [
                    'connection' => $connectionName,
                    'reason' => 'connection_not_configured',
                ];

                continue;
            }

            $queues = array_values(array_filter(array_map(
                'trim',
                explode(',', (string) ($connectionConfig['queue'] ?? 'default'))
            )));

            foreach ($queues as $queueName) {
                $this->drainOne(
                    (string) $connectionName,
                    $queueName,
                    $connectionConfig,
                    $summary
                );
            }
        }

        return $summary;
    }

    /**
     * @param  array<string,mixed>  $connectionConfig
     * @param  array{workers_started:array<int,array<string,mixed>>,skipped:array<int,array<string,mixed>>,failed:array<int,array<string,mixed>>}  $summary
     */
    private function drainOne(
        string $connectionName,
        string $queueName,
        array $connectionConfig,
        array &$summary
    ): void {
        $visibilityTimeout = (int) ($connectionConfig['retry_after'] ?? $connectionConfig['visibility_timeout'] ?? 0);
        $requiredVisibilityTimeout = 360; // Longest declared job timeout (300s) plus 60s safety margin.

        if ($visibilityTimeout < $requiredVisibilityTimeout) {
            $summary['failed'][] = [
                'connection' => $connectionName,
                'queue' => $queueName,
                'reason' => 'visibility_timeout_below_max_job_timeout',
                'configured_seconds' => $visibilityTimeout,
                'required_seconds' => $requiredVisibilityTimeout,
            ];
            Log::warning('تم تجاوز طابور لأن visibility timeout لا يغطي أطول مهلة وظيفة.', [
                'connection' => $connectionName,
                'queue' => $queueName,
                'configured_seconds' => $visibilityTimeout,
                'required_seconds' => $requiredVisibilityTimeout,
            ]);

            return;
        }

        try {
            $size = Queue::connection($connectionName)->size($queueName);
        } catch (Throwable $exception) {
            $summary['failed'][] = [
                'connection' => $connectionName,
                'queue' => $queueName,
                'reason' => 'queue_size_unavailable',
            ];
            Log::warning('تعذر فحص حجم طابور NetSales.', [
                'connection' => $connectionName,
                'queue' => $queueName,
                'exception' => $exception->getMessage(),
            ]);

            return;
        }

        if ($size < 1) {
            $summary['skipped'][] = [
                'connection' => $connectionName,
                'queue' => $queueName,
                'reason' => 'no_pending_jobs',
            ];

            return;
        }

        $leaseSeconds = max(
            420,
            $visibilityTimeout + 60
        );

        try {
            $lock = Cache::lock(
                'netsales:queue-recovery:'.$connectionName.':'.$queueName,
                $leaseSeconds
            );
        } catch (Throwable $exception) {
            $summary['failed'][] = [
                'connection' => $connectionName,
                'queue' => $queueName,
                'reason' => 'worker_lock_unavailable',
            ];
            Log::warning('تعذر إنشاء قفل عامل الطابور.', [
                'connection' => $connectionName,
                'queue' => $queueName,
                'exception' => $exception->getMessage(),
            ]);

            return;
        }

        if (! $lock->get()) {
            $summary['skipped'][] = [
                'connection' => $connectionName,
                'queue' => $queueName,
                'reason' => 'worker_already_running',
            ];

            return;
        }

        try {
            $exitCode = Artisan::call('queue:work', [
                'connection' => $connectionName,
                '--queue' => $queueName,
                '--stop-when-empty' => true,
                '--max-time' => 60,
                '--max-jobs' => 1000,
                '--timeout' => 300,
                '--sleep' => 0,
            ]);

            $item = [
                'connection' => $connectionName,
                'queue' => $queueName,
                'exit_code' => $exitCode,
                'output' => trim(Artisan::output()),
                'max_jobs' => 1000,
                'max_time_seconds' => 60,
            ];

            if ($exitCode === 0) {
                $summary['workers_started'][] = $item;
            } else {
                $summary['failed'][] = $item;
            }
        } catch (Throwable $exception) {
            $summary['failed'][] = [
                'connection' => $connectionName,
                'queue' => $queueName,
                'reason' => 'worker_execution_failed',
            ];
            Log::warning('تعذر تشغيل عامل طابور NetSales.', [
                'connection' => $connectionName,
                'queue' => $queueName,
                'exception' => $exception->getMessage(),
            ]);
        } finally {
            $lock->release();
        }
    }

    /**
     * Avoid attempting Laravel's sample placeholder integrations unless they
     * are the selected default or contain real connection settings.
     *
     * @param  array<string,mixed>  $connectionConfig
     */
    private function isConfiguredConnection(
        string $connectionName,
        array $connectionConfig,
        string $defaultConnection
    ): bool {
        $driver = (string) ($connectionConfig['driver'] ?? '');
        if ($driver === 'failover') {
            return false;
        }

        if ($connectionName === $defaultConnection
            || in_array($connectionName, (array) config('queue.recovery_connections', []), true)) {
            return true;
        }

        return match ($driver) {
            'database' => true,
            'redis' => $this->isRedisConfigured($connectionConfig),
            'beanstalkd' => (string) ($connectionConfig['host'] ?? 'localhost') !== 'localhost',
            'sqs' => ! str_contains((string) ($connectionConfig['prefix'] ?? ''), 'your-account-id')
                && ! empty($connectionConfig['region']),
                default => false,
        };
    }

    /** @param array<string, mixed> $connectionConfig */
    private function isRedisConfigured(array $connectionConfig): bool
    {
        $redisConnection = (string) ($connectionConfig['connection'] ?? 'default');
        $redis = (array) config('database.redis.'.$redisConnection, []);
        $host = strtolower((string) ($redis['host'] ?? ''));

        return ! in_array($host, ['', 'localhost', '127.0.0.1'], true)
            || ! empty(config('database.redis.clusters', []));

    }
}
