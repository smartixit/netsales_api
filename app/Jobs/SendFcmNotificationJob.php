<?php

namespace App\Jobs;

use App\Services\NotificationDeliveryService;
use App\Services\Support\FcmService;
use Illuminate\Support\Str;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * وظيفة طابور لإرسال إشعارات FCM الفورية بشكل غير متزامن (Asynchronous FCM Push Job).
 */
class SendFcmNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * عدد محاولات إعادة التشغيل في حال فشل الاتصال المؤقت
     */
    public int $tries = 3;

    /**
     * فترات التراجع التدريجي قبل إعادة المحاولة بالثواني
     *
     * @var array<int, int>
     */
    public array $backoff = [10, 30, 60];

    /**
     * الحد الأقصى للمهلة الزمنية لتنفيذ الوظيفة بالثواني
     */
    public int $timeout = 30;

    /**
     * Create a new job instance.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, string>|string|null  $tokens
     */
    public function __construct(
        public ?int $userId,
        public string $title,
        public string $body,
        public array $data = [],
        public ?string $image = null,
        public array|string|null $tokens = null,
        public ?string $deliveryKey = null,
    ) {
        $this->deliveryKey ??= (string) Str::uuid();
    }

    /**
     * Execute the job.
     */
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

    public function handle(FcmService $fcmService, NotificationDeliveryService $deliveries): void
    {
        $key = $this->deliveryKey ?? $this->legacyDeliveryKey();
        $token = $deliveries->claim($key, 'fcm');
        if ($token === null) {
            return;
        }

        try {
            if ($this->userId !== null) {
                $result = $fcmService->sendToUser(
                    userId: $this->userId,
                    title: $this->title,
                    body: $this->body,
                    data: $this->data,
                    image: $this->image
                );
            } elseif (! empty($this->tokens)) {
                $tokensList = is_array($this->tokens) ? $this->tokens : [$this->tokens];
                $result = $fcmService->sendToTokens(
                    tokens: $tokensList,
                    title: $this->title,
                    body: $this->body,
                    data: $this->data,
                    image: $this->image
                );
            } else {
                $result = ['sent' => 0, 'failed' => 0, 'total' => 0];
            }

            $status = $result['sent'] > 0 && $result['failed'] === 0
                ? 'sent'
                : ($result['total'] === 0 ? 'skipped' : 'uncertain');

            $deliveries->finish($key, 'fcm', $token, $status, [
                ...$result,
                'reconciliation_required' => $status === 'uncertain',
            ]);
        } catch (\Throwable $exception) {
            $deliveries->finish($key, 'fcm', $token, 'uncertain', [
                'error' => $exception->getMessage(),
                'reconciliation_required' => true,
            ]);

            throw $exception;
        }
    }
}
