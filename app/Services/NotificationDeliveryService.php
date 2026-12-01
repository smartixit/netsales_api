<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Durable at-most-once guard for external notification side effects.
 *
 * A worker that disappears while a provider call is in flight leaves an
 * expiring lease. The next attempt closes that lease as uncertain and refuses
 * to send again, because the provider may already have accepted the message.
 */
class NotificationDeliveryService
{
    public function claim(string $deliveryKey, string $channel, int $leaseSeconds = 360): ?int
    {
        return DB::transaction(function () use ($deliveryKey, $channel, $leaseSeconds): ?int {
            $now = now('Asia/Aden');
            $inserted = DB::table('notification_deliveries')->insertOrIgnore([
                'delivery_key' => $deliveryKey,
                'channel' => $channel,
                'status' => 'processing',
                'lease_token' => 1,
                'locked_until' => $now->copy()->addSeconds(max(30, $leaseSeconds)),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $delivery = DB::table('notification_deliveries')
                ->where('delivery_key', $deliveryKey)
                ->where('channel', $channel)
                ->lockForUpdate()
                ->first();

            if ($inserted > 0) {
                return 1;
            }

            if (in_array($delivery->status, ['sent', 'skipped', 'uncertain'], true)) {
                return null;
            }

            if ($delivery->status === 'processing') {
                if ($delivery->locked_until !== null && now('Asia/Aden')->lt(Carbon::parse((string) $delivery->locked_until, 'Asia/Aden'))) {
                    return null;
                }

                DB::table('notification_deliveries')
                    ->where('id', $delivery->id)
                    ->update([
                        'status' => 'uncertain',
                        'locked_until' => null,
                        'finished_at' => $now,
                        'result' => json_encode([
                            'reason' => 'delivery_lease_expired',
                            'reconciliation_required' => true,
                        ], JSON_THROW_ON_ERROR),
                        'updated_at' => $now,
                    ]);

                return null;
            }

            if (
                $delivery->status === 'failed'
                && $delivery->locked_until !== null
                && now('Asia/Aden')->lt(Carbon::parse((string) $delivery->locked_until, 'Asia/Aden'))
            ) {
                return null;
            }

            if (
                $delivery->status === 'failed'
                && $delivery->locked_until !== null
                && now('Asia/Aden')->lt(Carbon::parse((string) $delivery->locked_until, 'Asia/Aden'))
            ) {
                return null;
            }

            $token = (int) $delivery->lease_token + 1;
            DB::table('notification_deliveries')
                ->where('id', $delivery->id)
                ->update([
                    'status' => 'processing',
                    'lease_token' => $token,
                    'locked_until' => $now->copy()->addSeconds(max(30, $leaseSeconds)),
                    'finished_at' => null,
                    'result' => null,
                    'updated_at' => $now,
                ]);

            return $token;
        }, 3);
    }

    /**
     * Convert abandoned external side-effect leases to an explicit reconciliation state.
     * Called by the central scheduler; never re-dispatches an ambiguous provider request.
     */
    public function expireStaleDeliveries(): int
    {
        $now = now('Asia/Aden');

        return DB::table('notification_deliveries')
            ->where('status', 'processing')
            ->whereNotNull('locked_until')
            ->where('locked_until', '<=', $now)
            ->update([
                'status' => 'uncertain',
                'locked_until' => null,
                'finished_at' => $now,
                'result' => json_encode([
                    'reason' => 'delivery_lease_expired',
                    'reconciliation_required' => true,
                ], JSON_THROW_ON_ERROR),
                'updated_at' => $now,
            ]);
    }

    public function finish(
        string $deliveryKey,
        string $channel,
        int $leaseToken,
        string $status,
        array $result = []
    ): bool {
        if (! in_array($status, ['sent', 'skipped', 'uncertain', 'failed'], true)) {
            throw new \InvalidArgumentException('Notification delivery must finish in a terminal state.');
        }

        $now = now('Asia/Aden');

        return DB::table('notification_deliveries')
            ->where('delivery_key', $deliveryKey)
            ->where('channel', $channel)
            ->where('lease_token', $leaseToken)
            ->where('status', 'processing')
            ->update([
                'status' => $status,
                'locked_until' => $status === 'failed' ? $now->copy()->addSeconds(30) : null,
                'finished_at' => $now,
                'result' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'updated_at' => $now,
            ]) === 1;
    }
}
