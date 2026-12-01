<?php

namespace Tests\Feature;

use App\Jobs\SendEmailNotificationJob;
use App\Jobs\SendFcmNotificationJob;
use App\Jobs\SendSmsNotificationJob;
use App\Services\NotificationDeliveryService;
use App\Services\Support\SMSGateService;
use App\Services\QueueRecoveryService;
use App\Services\SmartSchedulerCatchupService;
use App\Services\Backup\BackupSettingsService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class NotificationDeliveryServiceTest extends TestCase
{
    use DatabaseTransactions;


    public function test_notification_job_delivery_keys_survive_queue_serialization_retries(): void
    {
        $jobs = [
            new SendSmsNotificationJob('777000000', 'test'),
            new SendFcmNotificationJob(12, 'title', 'body'),
            new SendEmailNotificationJob('user@example.com', 'subject', body: 'body'),
        ];

        foreach ($jobs as $job) {
            $deliveryKey = $job->deliveryKey;
            $this->assertNotEmpty($deliveryKey);
            $restored = unserialize(serialize($job));
            $this->assertSame($deliveryKey, $restored->deliveryKey);
        }
    }


    public function test_scheduler_reconciles_expired_notification_leases_without_replaying_them(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 12:00:00', 'Asia/Aden'));
        $deliveryService = app(NotificationDeliveryService::class);
        $this->assertSame(1, $deliveryService->claim('notification:903:sms:12', 'sms', 30));
        DB::table('notification_deliveries')
            ->where('delivery_key', 'notification:903:sms:12')
            ->where('channel', 'sms')
            ->update(['locked_until' => now('Asia/Aden')->subMinute()]);

        Artisan::shouldReceive('call')->once()->andReturn(0);
        Artisan::shouldReceive('output')->once()->andReturn('');

        $service = new SmartSchedulerCatchupService(
            app(\App\Interfaces\ScheduledTaskRunRepositoryInterface::class),
            app(\App\Services\Backup\BackupSettingsService::class),
            new QueueRecoveryService(),
            $deliveryService
        );

        $service->runAllCatchupTasks(false, 'reports:daily-summary-sms', 1, false);

        $this->assertDatabaseHas('notification_deliveries', [
            'delivery_key' => 'notification:903:sms:12',
            'channel' => 'sms',
            'status' => 'uncertain',
        ]);
        $this->assertNull($deliveryService->claim('notification:903:sms:12', 'sms'));
    }


    public function test_legacy_queued_sms_payload_uses_its_broker_job_id_as_a_stable_delivery_key(): void
    {
        $job = new SendSmsNotificationJob('777000000', 'legacy message');
        $job->deliveryKey = null;

        $queueJob = \Mockery::mock(\Illuminate\Contracts\Queue\Job::class);
        $queueJob->shouldReceive('getJobId')->twice()->andReturn('legacy-job-42');
        $queueJob->shouldReceive('getConnectionName')->twice()->andReturn('database');
        $queueJob->shouldReceive('getQueue')->twice()->andReturn('default');
        $job->setJob($queueJob);

        $sms = \Mockery::mock(SMSGateService::class);
        $sms->shouldReceive('smsAllowedFor')->once()->with(null, null)->andReturn(true);
        $sms->shouldReceive('sendSms')->once()->andReturn(true);

        $deliveries = app(NotificationDeliveryService::class);
        $job->handle($sms, $deliveries);
        $job->handle($sms, $deliveries);

        $expectedKey = 'legacy:'.hash('sha256', 'database|default|legacy-job-42');
        $this->assertDatabaseHas('notification_deliveries', [
            'delivery_key' => $expectedKey,
            'channel' => 'sms',
            'status' => 'sent',
        ]);
    }

    public function test_sms_and_email_jobs_retry_only_through_their_stable_delivery_keys(): void
    {
        $sms = new SendSmsNotificationJob('777000000', 'retry policy');
        $email = new SendEmailNotificationJob('user@example.com', 'retry policy');

        foreach ([$sms, $email] as $job) {
            $this->assertSame(3, $job->tries);
            $this->assertSame([10, 30], $job->backoff);
            $this->assertSame(60, $job->timeout);
            $this->assertNotEmpty($job->deliveryKey);
        }
    }

    public function test_a_pre_provider_failure_is_reclaimed_after_its_short_retry_cooldown(): void
    {
        $service = app(NotificationDeliveryService::class);
        $key = 'notification:preflight:sms:12';
        $firstToken = $service->claim($key, 'sms');

        $this->assertSame(1, $firstToken);
        $this->assertTrue($service->finish(
            $key,
            'sms',
            (int) $firstToken,
            'failed',
            ['retryable_before_provider' => true]
        ));
        $this->assertNull($service->claim($key, 'sms'));

        Carbon::setTestNow(now('Asia/Aden')->addSeconds(6));

        try {
            $secondToken = $service->claim($key, 'sms');
            $this->assertSame(2, $secondToken);
        } finally {
            Carbon::setTestNow();
        }

        $this->assertDatabaseHas('notification_deliveries', [
            'delivery_key' => $key,
            'channel' => 'sms',
            'status' => 'processing',
            'lease_token' => 2,
        ]);
    }

    public function test_sms_job_retries_a_policy_lookup_failure_before_the_provider_is_called(): void
    {
        $job = new SendSmsNotificationJob('777000000', 'retryable message', deliveryKey: 'notification:preflight-job:sms:12');
        $calls = 0;
        $sms = \Mockery::mock(SMSGateService::class);
        $sms->shouldReceive('smsAllowedFor')->twice()->andReturnUsing(function () use (&$calls): bool {
            $calls++;
            if ($calls === 1) {
                throw new \RuntimeException('Policy service temporarily unavailable.');
            }

            return true;
        });
        $sms->shouldReceive('sendSms')->once()->andReturn(true);

        $deliveries = app(NotificationDeliveryService::class);

        try {
            $job->handle($sms, $deliveries);
            $this->fail('The first pre-provider policy failure must be rethrown for the queue retry.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Policy service temporarily unavailable.', $exception->getMessage());
        }

        Carbon::setTestNow(now('Asia/Aden')->addSeconds(11));
        try {
            $job->handle($sms, $deliveries);
        } finally {
            Carbon::setTestNow();
        }

        $this->assertDatabaseHas('notification_deliveries', [
            'delivery_key' => 'notification:preflight-job:sms:12',
            'channel' => 'sms',
            'status' => 'sent',
            'lease_token' => 2,
        ]);
    }

    public function test_a_successful_external_delivery_cannot_be_claimed_or_sent_again(): void
    {
        $service = app(NotificationDeliveryService::class);
        $token = $service->claim('notification:900:fcm:12', 'fcm');

        $this->assertSame(1, $token);
        $this->assertTrue($service->finish(
            'notification:900:fcm:12',
            'fcm',
            (int) $token,
            'sent',
            ['sent' => 1, 'failed' => 0]
        ));

        $this->assertNull($service->claim('notification:900:fcm:12', 'fcm'));
        $this->assertDatabaseHas('notification_deliveries', [
            'delivery_key' => 'notification:900:fcm:12',
            'channel' => 'fcm',
            'status' => 'sent',
        ]);
    }

    public function test_an_expired_in_flight_delivery_becomes_uncertain_and_is_not_replayed(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 12:00:00', 'Asia/Aden'));
        $service = app(NotificationDeliveryService::class);
        $token = $service->claim('notification:901:sms:12', 'sms', 30);

        $this->assertSame(1, $token);
        DB::table('notification_deliveries')
            ->where('delivery_key', 'notification:901:sms:12')
            ->where('channel', 'sms')
            ->update(['locked_until' => now('Asia/Aden')->subMinute()]);

        $this->assertNull($service->claim('notification:901:sms:12', 'sms'));
        $this->assertDatabaseHas('notification_deliveries', [
            'delivery_key' => 'notification:901:sms:12',
            'channel' => 'sms',
            'status' => 'uncertain',
        ]);
        $this->assertNull($service->claim('notification:901:sms:12', 'sms'));
    }

    public function test_a_stale_worker_cannot_overwrite_the_terminal_delivery_state(): void
    {
        $service = app(NotificationDeliveryService::class);
        $token = $service->claim('notification:902:email:12', 'email');

        $this->assertSame(1, $token);
        $this->assertFalse($service->finish(
            'notification:902:email:12',
            'email',
            99,
            'sent'
        ));
        $this->assertTrue($service->finish(
            'notification:902:email:12',
            'email',
            (int) $token,
            'sent'
        ));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }
}
