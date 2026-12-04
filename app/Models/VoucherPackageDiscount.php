<?php

namespace App\Models;

use App\Traits\ExactDateSerialization;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

/** @property int|null $pos_id */
class VoucherPackageDiscount extends Model
{
    use ExactDateSerialization;
    use SoftDeletes;

    protected $table = 'voucher_package_discounts';

    protected $primaryKey = 'discount_id';

    protected $keyType = 'int';

    public $incrementing = true;

    public $timestamps = true;

    protected $fillable = [
        'network_id',
        'package_id',
        'pos_id',
        'created_by',
        'discount_cash',
        'discount_credit',
        'status',
        'discount_start_date',
        'discount_end_date',
    ];

    protected function casts(): array
    {
        return [
            'discount_cash' => 'decimal:2',
            'discount_credit' => 'decimal:2',
            'status' => 'boolean',
            'discount_start_date' => 'datetime',
            'discount_end_date' => 'datetime',
        ];
    }

    // Relationships
    public function network(): BelongsTo
    {
        return $this->belongsTo(Network::class, 'network_id', 'network_id');
    }

    public function pos(): BelongsTo
    {
        return $this->belongsTo(Pos::class, 'pos_id', 'pos_id');
    }

    public function voucherPackage(): BelongsTo
    {
        return $this->belongsTo(VoucherPackage::class, 'package_id', 'package_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'user_id');
    }

    // Scopes
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', true);
    }

    public function scopeInactive(Builder $query): Builder
    {
        return $query->where('status', false);
    }

    public function scopeForNetwork(Builder $query, int $networkId): Builder
    {
        return $query->where('network_id', $networkId);
    }

    public function scopeForPos(Builder $query, int $posId): Builder
    {
        return $query->where('pos_id', $posId);
    }

    public function scopeForPackageAndPos(Builder $query, int $packageId, int $posId): Builder
    {
        return $query->where('package_id', $packageId)->where('pos_id', $posId);
    }

    public function scopeEffective(Builder $query, ?CarbonInterface $now = null): Builder
    {
        $currentTime = $now ?? now('Asia/Aden');

        return $query->where('status', true)
            ->where(function (Builder $q) use ($currentTime): void {
                $q->whereNull('discount_start_date')
                    ->orWhere('discount_start_date', '<=', $currentTime);
            })
            ->where(function (Builder $q) use ($currentTime): void {
                $q->whereNull('discount_end_date')
                    ->orWhere('discount_end_date', '>', $currentTime);
            });
    }

    // Checkers
    public function isActive(): bool
    {
        return (bool) $this->status;
    }

    public function isEffectiveNow(?CarbonInterface $now = null): bool
    {
        if (! $this->isActive() || $this->trashed()) {
            return false;
        }

        $currentTime = $now ?? now('Asia/Aden');

        $started = $this->discount_start_date === null || $currentTime->gte($this->discount_start_date);
        $notExpired = $this->discount_end_date === null || $currentTime->lt($this->discount_end_date);

        return $started && $notExpired;
    }

    public function resolveValidityState(?CarbonInterface $now = null): string
    {
        if ($this->trashed()) {
            return 'DELETED';
        }

        if (! $this->isActive()) {
            return 'DISABLED';
        }

        $currentTime = $now ?? now('Asia/Aden');

        if ($this->discount_start_date && $currentTime->lt($this->discount_start_date)) {
            return 'SCHEDULED';
        }

        if ($this->discount_end_date && $currentTime->gte($this->discount_end_date)) {
            return 'EXPIRED';
        }

        return 'EFFECTIVE';
    }

    public function getValidityStateAttribute(): string
    {
        return $this->resolveValidityState();
    }

    public function getDisplayEndDateAttribute(): ?string
    {
        if (! $this->discount_end_date) {
            return null;
        }

        $end = Carbon::parse($this->discount_end_date)->timezone('Asia/Aden');

        return $end->format('H:i:s') === '00:00:00'
            ? $end->copy()->subDay()->toDateString()
            : $end->toDateString();
    }

    public function ensureActive(): void
    {
        if (! $this->isActive()) {
            throw ValidationException::withMessages([
                'discount' => ['خصم باقة الكروت المحدد معطل حالياً.'],
            ]);
        }
    }

    // Calculations
    public function effectiveDiscount(bool $isCash = true): float
    {
        return (float) ($isCash ? $this->discount_cash : $this->discount_credit);
    }

    public function calculateDiscountAmount(float $basePrice, bool $isCash = true): float
    {
        $discountPercent = $this->effectiveDiscount($isCash);

        return round($basePrice * ($discountPercent / 100), 2);
    }

    public function calculateFinalPrice(float $basePrice, bool $isCash = true): float
    {
        $discountAmount = $this->calculateDiscountAmount($basePrice, $isCash);

        return max(0.0, round($basePrice - $discountAmount, 2));
    }
}
