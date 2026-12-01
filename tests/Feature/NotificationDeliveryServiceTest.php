<?php

namespace Tests\Feature;

use App\Jobs\SendEmailNotificationJob;
use App\Jobs\SendFcmNotificationJob;
use App\Jobs\SendSmsNotificationJob;
use App\Services\NotificationDeliveryService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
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
