<?php

namespace App\Models;

use App\Traits\ExactDateSerialization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property int $amount_minor
 * @property-read BillingUsageMeter|null $meter
 */
class BillingUsageEvent extends Model
{
    use ExactDateSerialization;

    protected $table = 'billing_usage_events';

    protected $primaryKey = 'usage_event_id';

    protected $fillable = [
        'billing_subscription_id', 'meter_id', 'idempotency_key', 'quantity', 'amount_minor',
        'occurred_at', 'period_start', 'period_end', 'dimensions', 'source_type', 'source_id',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:6',
            'amount_minor' => 'integer',
            'occurred_at' => 'datetime',
            'period_start' => 'date',
            'period_end' => 'date',
            'dimensions' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('أحداث الاستهلاك سجل تاريخي غير قابل للتعديل.');
        });

        static::deleting(function (): void {
            throw new LogicException('أحداث الاستهلاك لا تحذف؛ صحّحها بحدث تسوية مستقل عند الحاجة.');
        });
    }

    /** @return BelongsTo<BillingSubscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(BillingSubscription::class, 'billing_subscription_id', 'billing_subscription_id');
    }

    /** @return BelongsTo<BillingUsageMeter, $this> */
    public function meter(): BelongsTo
    {
        return $this->belongsTo(BillingUsageMeter::class, 'meter_id', 'meter_id');
    }
}
