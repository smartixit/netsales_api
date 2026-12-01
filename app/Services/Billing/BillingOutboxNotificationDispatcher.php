<?php

namespace App\Services\Billing;

use App\Enums\NotificationType;
use App\Models\BillingInvoice;
use App\Models\BillingSubscription;
use App\Models\OutboxMessage;
use App\Models\Notification;
use App\Models\User;
use App\Jobs\SendFcmNotificationJob;
use App\Services\SystemSettingService;
use App\Services\NotificationService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class BillingOutboxNotificationDispatcher
{
    public function __construct(
        private NotificationService $notifications,
        private SystemSettingService $systemSettings
    ) {}

    public function dispatch(OutboxMessage $message): bool
    {
        $payload = (array) $message->payload;
        [$userId, $type, $title, $body, $extra] = match ($message->event_type) {
            'billing.invoice.payment_reminder' => $this->invoiceReminder($payload),
            'billing.subscription.renewal_reminder' => $this->renewalReminder($payload),
            'billing.lifecycle' => $this->lifecycleNotification($payload),
            default => [null, null, null, null, []],
        };

        if (! $userId) {
            return false;
        }

        return DB::transaction(function () use ($message, $userId, $type, $title, $body, $extra): bool {
            $inserted = DB::table('outbox_notification_deliveries')->insertOrIgnore([
                'message_uuid' => $message->message_uuid,
                'created_at' => now('Asia/Aden'),
                'updated_at' => now('Asia/Aden'),
            ]);

            if ($inserted === 0) {
                $delivery = DB::table('outbox_notification_deliveries')
                    ->where('message_uuid', $message->message_uuid)
                    ->first();

                // Re-enqueue the same push key on outbox retry. The notification
                // delivery ledger suppresses duplicates if an earlier enqueue ran.
                if ($delivery?->notification_id
                    && $this->systemSettings->getBool('firebase_enabled', true)
                    && Notification::query()
                        ->where('notification_id', $delivery->notification_id)
                        ->where('user_id', $userId)
                        ->exists()
                    && User::query()->find($userId)?->isActive()) {
                    SendFcmNotificationJob::dispatch(
                        userId: (int) $userId,
                        title: $title,
                        body: $body,
                        data: array_merge([
                            'notification_id' => (int) $delivery->notification_id,
                            'notification_type' => $type->value,
                        ], $extra),
                        deliveryKey: 'notification:'.$delivery->notification_id.':fcm:'.$userId
                    );
                }

                return true;
            }

            $notification = $this->notifications->sendDirect(
                userId: (int) $userId,
                type: $type,
                title: $title,
                message: $body,
                inApp: true,
                push: true,
                sms: false,
                email: false,
                extraData: $extra,
            );

            if (! $notification) {
                throw new RuntimeException('تعذر إنشاء إشعار الفوترة للمستلم المحدد.');
            }

            DB::table('outbox_notification_deliveries')
                ->where('message_uuid', $message->message_uuid)
                ->update([
                    'notification_id' => $notification->notification_id,
                    'delivered_at' => now('Asia/Aden'),
                    'updated_at' => now('Asia/Aden'),
                ]);

            return true;
        }, 3);
    }

    private function lifecycleNotification(array $payload): array
    {
        $type = NotificationType::tryFrom((string) ($payload['notification_type'] ?? ''));
        $userId = (int) ($payload['user_id'] ?? 0);
        $title = trim((string) ($payload['title'] ?? ''));
        $body = trim((string) ($payload['message'] ?? ''));
        $entityType = (string) ($payload['entity_type'] ?? '');
        $entityId = (int) ($payload['entity_id'] ?? 0);

        if (! $type || ! str_starts_with($type->value, 'BILLING_') || $userId <= 0
            || $title === '' || $body === '' || $entityType === '' || $entityId <= 0) {
            return [null, null, null, null, []];
        }

        return [
            $userId,
            $type,
            $title,
            $body,
            array_merge((array) ($payload['extra_data'] ?? []), [
                'entity_type' => $entityType,
                'entity_id' => $entityId,
            ]),
        ];
    }

    private function invoiceReminder(array $payload): array
    {
        $invoice = BillingInvoice::query()
            ->with('billingAccount.network.owner')
            ->find((int) ($payload['invoice_id'] ?? 0));

        $ownerId = $invoice?->billingAccount?->network?->owner_id;
        if (! $invoice || ! $ownerId || $invoice->status->value === 'PAID') {
            return [null, null, null, null, []];
        }

        return [
            (int) $ownerId,
            NotificationType::BILLING_INVOICE_PAYMENT_REMINDER,
            '🧾 تذكير بسداد فاتورة الاشتراك',
            '⏳ الفاتورة '.$invoice->invoice_number.' ما زالت مستحقة. يرجى مراجعة تفاصيل الفاتورة وإتمام السداد.',
            ['entity_type' => 'BILLING_INVOICE', 'entity_id' => $invoice->invoice_id, 'invoice_id' => $invoice->invoice_id],
        ];
    }

    private function renewalReminder(array $payload): array
    {
        $subscription = BillingSubscription::query()
            ->with('billingAccount.network.owner')
            ->find((int) ($payload['billing_subscription_id'] ?? 0));

        $ownerId = $subscription?->billingAccount?->network?->owner_id;
        if (! $subscription || ! $ownerId || $subscription->cancel_at_period_end || ! in_array($subscription->status->value, ['ACTIVE', 'TRIALING'], true)) {
            return [null, null, null, null, []];
        }

        $days = (int) ($payload['days_remaining'] ?? 0);

        return [
            (int) $ownerId,
            NotificationType::BILLING_SUBSCRIPTION_RENEWAL_REMINDER,
            '🔔 اقتراب موعد تجديد الاشتراك',
            $days === 0
                ? '⏳ تنتهي فترة اشتراكك اليوم. يرجى مراجعة خيارات التجديد.'
                : '⏳ يتبقى '.$days.' يوم على انتهاء فترة اشتراكك.',
            ['entity_type' => 'BILLING_SUBSCRIPTION', 'entity_id' => $subscription->billing_subscription_id, 'billing_subscription_id' => $subscription->billing_subscription_id],
        ];
    }
}
