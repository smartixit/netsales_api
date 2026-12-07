<?php

namespace App\Models;

use App\Traits\ExactDateSerialization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class RequestItem extends Model
{
    use ExactDateSerialization;
    use SoftDeletes;

    protected $table = 'request_items';

    protected $primaryKey = 'item_id';

    protected $keyType = 'int';

    public $incrementing = true;

    public $timestamps = true;

    protected $fillable = [
        'request_id',
        'package_id',
        'voucher_price',
        'voucher_count',
        'item_discount',
        'is_custom_discount',
        'item_cash_discount',
        'item_credit_discount',
        'item_total_amount',
    ];

    protected function casts(): array
    {
        return [
            'voucher_price' => 'decimal:2',
            'voucher_count' => 'integer',
            'item_discount' => 'decimal:2',
            'is_custom_discount' => 'boolean',
            'item_cash_discount' => 'decimal:2',
            'item_credit_discount' => 'decimal:2',
            'item_total_amount' => 'decimal:2',
        ];
    }

    // Relationships
    public function request(): BelongsTo
    {
        return $this->belongsTo(Request::class, 'request_id', 'request_id');
    }

    public function voucherPackage(): BelongsTo
    {
        return $this->belongsTo(VoucherPackage::class, 'package_id', 'package_id');
    }

    // Calculations
    public function grossAmount(): float
    {
        return round((float) $this->voucher_price * (int) $this->voucher_count, 2);
    }

    public function calculateDiscountAmount(): float
    {
        $discountPercent = (float) ($this->item_discount ?? 0.0);

        return round($this->grossAmount() * ($discountPercent / 100), 2);
    }

    public function calculateLineTotal(): float
    {
        return max(0.0, round($this->grossAmount() - $this->calculateDiscountAmount(), 2));
    }
}
