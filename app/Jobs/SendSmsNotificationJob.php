<?php

namespace App\Jobs;

use App\Enums\SmsMessageType;
use App\Services\NotificationDeliveryService;
use App\Services\Support\SMSGateService;
use Illuminate\Support\Str;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendSmsNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Retry transient failures that occur before the SMS provider is invoked.
     * Once provider dispatch begins, the delivery ledger moves to UNCERTAIN
     * and these retries become no-ops rather than duplicate external messages.
     */
    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 30];

    public int $timeout = 60;

    /**
     * Create a new job instance.
     *
     * @param  string|array<int, string>  $phoneNumbers  One or more destination phone numbers.
     * @param  int|null  $recipientId  معرف الشبكة صاحبة الرسالة لتطبيق سياساتها وبوابتها الخاصة.
     */
    public function __construct(
        public string|array $phoneNumbers,
        public string $message,
        public int $priority = 0,
        public int $ttl = 1440,
        public ?int $recipientId = null,
        public SmsMessageType|string|null $messageType = null,
        public ?string $deliveryKey = null,
    ) {
        $this->deliveryKey ??= (string) Str::uuid();
    }

    /**
     * Execute the job.
     */
    private function legacyDeliveryKey(): string
    {
        $jobId = (string) $this->job->getJobId();
        return 'legacy:'.hash('sha256', implode('|', [
            (string) $this->job->getConnectionName(),
            (string) $this->job->getQueue(),
            (string) $jobId,
        ]));
    }

    public function handle(SMSGateService $smsGateService, NotificationDeliveryService $deliveries): void
    {
        $key = $this->deliveryKey ?? $this->legacyDeliveryKey();
        $token = $deliveries->claim($key, 'sms');
        if ($token === null) {
            return;
        }

        $providerAttempted = false;

        try {
            if (! $smsGateService->smsAllowedFor($this->recipientId, $this->messageType)) {
                $deliveries->finish($key, 'sms', $token, 'skipped', ['reason' => 'sms_policy_disabled']);

                return;
            }

            $providerAttempted = true;
            $sent = $smsGateService->sendSms(
                $this->phoneNumbers,
                $this->message,
                $this->priority,
                $this->ttl,
                recipientId: $this->recipientId,
                messageType: $this->messageType,
            );

            $deliveries->finish(
                $key,
                'sms',
                $token,
                $sent ? 'sent' : 'uncertain',
                ['provider_accepted' => $sent, 'reconciliation_required' => ! $sent]
            );
        } catch (\Throwable $exception) {
            $deliveries->finish($key, 'sms', $token, $providerAttempted ? 'uncertain' : 'failed', [
                'error' => $exception->getMessage(),
                'reconciliation_required' => $providerAttempted,
                'retryable_before_provider' => ! $providerAttempted,
            ]);

            throw $exception;
        }
    }
}
