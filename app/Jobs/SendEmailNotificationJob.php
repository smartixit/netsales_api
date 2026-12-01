<?php

namespace App\Jobs;

use App\Services\NotificationDeliveryService;
use App\Services\Support\EmailNotificationService;
use Illuminate\Support\Str;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendEmailNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Retry transient failures that occur before the email provider is invoked.
     * After dispatch begins, the durable delivery ledger prevents duplicate sends.
     */
    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 30];

    public int $timeout = 60;

    public function __construct(
        public string $toEmail,
        public string $subject,
        public string $userName = '',
        public string $ctaLink = '',
        public string $body = '',
        public ?string $deliveryKey = null
    ) {
        $this->deliveryKey ??= (string) Str::uuid();
    }

    private function legacyDeliveryKey(): string
    {
        $jobId = (string) $this->job->getJobId();
        return 'legacy:'.hash('sha256', implode('|', [
            (string) $this->job->getConnectionName(),
            (string) $this->job->getQueue(),
            (string) $jobId,
        ]));
    }

    public function handle(EmailNotificationService $emailService, NotificationDeliveryService $deliveries): void
    {
        $key = $this->deliveryKey ?? $this->legacyDeliveryKey();
        $token = $deliveries->claim($key, 'email');
        if ($token === null) {
            return;
        }

        $providerAttempted = false;

        try {
            if (! $emailService->isEmailEnabled()) {
                $deliveries->finish($key, 'email', $token, 'skipped', ['reason' => 'email_disabled']);

                return;
            }

            $providerAttempted = true;
            $sent = $emailService->sendEmail(
                recipients: $this->toEmail,
                subject: $this->subject,
                body: $this->body,
                userName: $this->userName,
                ctaLink: $this->ctaLink
            );

            $deliveries->finish(
                $key,
                'email',
                $token,
                $sent ? 'sent' : 'uncertain',
                ['provider_accepted' => $sent, 'reconciliation_required' => ! $sent]
            );
        } catch (\Throwable $exception) {
            $deliveries->finish($key, 'email', $token, $providerAttempted ? 'uncertain' : 'failed', [
                'error' => $exception->getMessage(),
                'reconciliation_required' => $providerAttempted,
                'retryable_before_provider' => ! $providerAttempted,
            ]);

            throw $exception;
        }
    }
}
