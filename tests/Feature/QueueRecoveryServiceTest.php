<?php

namespace Tests\Feature;

use App\Services\QueueRecoveryService;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class QueueRecoveryServiceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_it_drains_each_configured_durable_connection_and_skips_non_durable_drivers(): void
    {
        config([
            'queue.default' => 'database',
            'queue.recovery_connections' => ['redis', 'beanstalkd', 'sqs'],
            'queue.connections' => [
                'sync' => ['driver' => 'sync'],
                'database' => ['driver' => 'database', 'queue' => 'critical,default', 'retry_after' => 360],
                'redis' => ['driver' => 'redis', 'queue' => 'high', 'retry_after' => 360],
                'beanstalkd' => ['driver' => 'beanstalkd', 'host' => 'queue.internal', 'queue' => 'alerts', 'retry_after' => 360],
                'sqs' => [
                    'driver' => 'sqs',
                    'key' => 'test-key',
                    'secret' => 'test-secret',
                    'prefix' => 'https://sqs.us-east-1.amazonaws.com/123456789',
                    'region' => 'us-east-1',
                    'queue' => 'mail',
                    'visibility_timeout' => 360,
                ],
                'deferred' => ['driver' => 'deferred'],
                'background' => ['driver' => 'background'],
            ],
        ]);

        foreach ([['database', 'critical'], ['database', 'default'], ['redis', 'high'], ['beanstalkd', 'alerts'], ['sqs', 'mail']] as [$connection, $queueName]) {
            $queue = Mockery::mock();
            $queue->shouldReceive('size')->once()->with($queueName)->andReturn(5);
            Queue::shouldReceive('connection')->once()->with($connection)->andReturn($queue);
        }

        $lock = Mockery::mock(Lock::class);
        $lock->shouldReceive('get')->times(5)->andReturn(true);
        $lock->shouldReceive('release')->times(5)->andReturn(true);
        Cache::shouldReceive('lock')->times(5)->andReturn($lock);

        Artisan::shouldReceive('call')->times(5)->andReturn(0);
        Artisan::shouldReceive('output')->times(5)->andReturn('');

        $result = app(QueueRecoveryService::class)->drainConfiguredConnections();

        $this->assertCount(5, $result['workers_started']);
        $this->assertCount(3, $result['skipped']);
        $this->assertSame([], $result['failed']);
        $this->assertEqualsCanonicalizing(
            ['database', 'database', 'redis', 'beanstalkd', 'sqs'],
            array_column($result['workers_started'], 'connection')
        );
    }


    public function test_it_drains_a_thousand_jobs_from_a_large_backlog_and_leaves_the_remainder_queued(): void
    {
        config([
            'queue.default' => 'database',
            'queue.connections' => [
                'database' => [
                    'driver' => 'database',
                    'connection' => (string) config('database.default', 'mysql'),
                    'table' => 'jobs',
                    'queue' => 'default',
                    'retry_after' => 360,
                    'after_commit' => false,
                ],
            ],
            'cache.default' => 'array',
        ]);

        QueueRecoveryProbeJob::$handled = 0;
        $connection = Queue::connection('database');
        for ($index = 0; $index < 1500; $index++) {
            $connection->push(new QueueRecoveryProbeJob());
        }

        $this->assertSame(1500, $connection->size('default'));

        $result = app(QueueRecoveryService::class)->drainConfiguredConnections();

        $this->assertCount(1, $result['workers_started']);
        $this->assertSame(1000, QueueRecoveryProbeJob::$handled);
        $this->assertSame(500, $connection->size('default'));
    }


    public function test_it_reclaims_a_reserved_job_after_its_visibility_timeout_expires(): void
    {
        config([
            'queue.default' => 'database',
            'queue.connections' => [
                'database' => [
                    'driver' => 'database',
                    'connection' => (string) config('database.default', 'mysql'),
                    'table' => 'jobs',
                    'queue' => 'default',
                    'retry_after' => 360,
                    'after_commit' => false,
                ],
            ],
            'cache.default' => 'array',
        ]);

        QueueRecoveryProbeJob::$handled = 0;
        $connection = Queue::connection('database');
        $connection->push(new QueueRecoveryProbeJob());

        $reserved = $connection->pop('default');
        $this->assertNotNull($reserved);
        DB::table('jobs')->where('id', $reserved->getJobId())->update([
            'reserved_at' => now('Asia/Aden')->subSeconds(600)->timestamp,
        ]);

        $this->assertSame(1, $connection->size('default'));

        $result = app(QueueRecoveryService::class)->drainConfiguredConnections();

        $this->assertCount(1, $result['workers_started']);
        $this->assertSame(1, QueueRecoveryProbeJob::$handled);
        $this->assertSame(0, $connection->size('default'));
    }

    public function test_it_does_not_start_a_worker_when_the_configured_queue_visibility_timeout_is_unsafe(): void
    {
        config([
            'queue.default' => 'database',
            'queue.connections' => [
                'database' => ['driver' => 'database', 'queue' => 'default', 'retry_after' => 120],
            ],
        ]);

        Queue::shouldReceive('connection')->never();
        Artisan::shouldReceive('call')->never();

        $result = app(QueueRecoveryService::class)->drainConfiguredConnections();

        $this->assertSame([], $result['workers_started']);
        $this->assertSame([], $result['skipped']);
        $this->assertSame('visibility_timeout_below_max_job_timeout', $result['failed'][0]['reason']);
    }

    public function test_it_does_not_start_a_second_worker_when_the_connection_queue_lock_is_held(): void
    {
        config([
            'queue.default' => 'database',
            'queue.connections' => [
                'database' => ['driver' => 'database', 'queue' => 'default', 'retry_after' => 360],
            ],
        ]);

        $queue = Mockery::mock();
        $queue->shouldReceive('size')->once()->with('default')->andReturn(10);
        Queue::shouldReceive('connection')->once()->with('database')->andReturn($queue);

        $lock = Mockery::mock(Lock::class);
        $lock->shouldReceive('get')->once()->andReturn(false);
        Cache::shouldReceive('lock')->once()->andReturn($lock);
        Artisan::shouldReceive('call')->never();

        $result = app(QueueRecoveryService::class)->drainConfiguredConnections();

        $this->assertSame([], $result['workers_started']);
        $this->assertSame([], $result['failed']);
        $this->assertSame('worker_already_running', $result['skipped'][0]['reason']);
    }
}

/**
 * Minimal queue probe used to exercise the real database queue worker in tests.
 */
class QueueRecoveryProbeJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public static int $handled = 0;

    public int $tries = 3;

    public function handle(): void
    {
        self::$handled++;
    }
}
