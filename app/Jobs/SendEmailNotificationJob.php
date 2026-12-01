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
        $jobId = $this->job?->getJobId();
        if ($jobId === null) {
            return (string) Str::uuid();
        }

        return 'legacy:'.hash('sha256', implode('|', [
            (string) $this->job?->getConnectionName(),
            (string) $this->job?->getQueue(),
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

        if (! $emailService->isEmailEnabled()) {
            $deliveries->finish($key, 'email', $token, 'skipped', ['reason' => 'email_disabled']);

            return;
        }

        try {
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
            $deliveries->finish($key, 'email', $token, 'uncertain', [
                'error' => $exception->getMessage(),
                'reconciliation_required' => true,
            ]);

            throw $exception;
        }
    }
}
