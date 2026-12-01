<?php

namespace Tests\Feature;

use App\Services\QueueRecoveryService;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class QueueRecoveryServiceTest extends TestCase
{
    public function test_it_drains_each_configured_durable_connection_and_skips_non_durable_drivers(): void
    {
        config([
            'queue.default' => 'database',
            'queue.connections' => [
                'sync' => ['driver' => 'sync'],
                'database' => ['driver' => 'database', 'queue' => 'default', 'retry_after' => 360],
                'redis' => ['driver' => 'redis', 'queue' => 'high', 'retry_after' => 360],
                'beanstalkd' => ['driver' => 'beanstalkd', 'host' => 'queue.internal', 'queue' => 'alerts', 'retry_after' => 360],
                'sqs' => [
                    'driver' => 'sqs',
                    'key' => 'test-key',
                    'secret' => 'test-secret',
                    'prefix' => 'https://sqs.us-east-1.amazonaws.com/123456789',
                    'region' => 'us-east-1',
                    'queue' => 'mail',
                ],
                'deferred' => ['driver' => 'deferred'],
                'background' => ['driver' => 'background'],
            ],
        ]);

        foreach (['database' => 'default', 'redis' => 'high', 'beanstalkd' => 'alerts', 'sqs' => 'mail'] as $connection => $queueName) {
            $queue = Mockery::mock();
            $queue->shouldReceive('size')->once()->with($queueName)->andReturn(5);
            Queue::shouldReceive('connection')->once()->with($connection)->andReturn($queue);
        }

        $lock = Mockery::mock(Lock::class);
        $lock->shouldReceive('get')->times(4)->andReturn(true);
        $lock->shouldReceive('release')->times(4)->andReturn(true);
        Cache::shouldReceive('lock')->times(4)->andReturn($lock);

        Artisan::shouldReceive('call')->times(4)->andReturn(0);
        Artisan::shouldReceive('output')->times(4)->andReturn('');

        $result = app(QueueRecoveryService::class)->drainConfiguredConnections();

        $this->assertCount(4, $result['workers_started']);
        $this->assertCount(3, $result['skipped']);
        $this->assertSame([], $result['failed']);
        $this->assertEqualsCanonicalizing(
            ['database', 'redis', 'beanstalkd', 'sqs'],
            array_column($result['workers_started'], 'connection')
        );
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
        Artisan::shouldNotReceive('call');

        $result = app(QueueRecoveryService::class)->drainConfiguredConnections();

        $this->assertSame([], $result['workers_started']);
        $this->assertSame([], $result['failed']);
        $this->assertSame('worker_already_running', $result['skipped'][0]['reason']);
    }
}
