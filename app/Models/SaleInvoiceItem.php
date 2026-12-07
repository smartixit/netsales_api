<?php

namespace App\Models;

use App\Support\DecimalAmount;
use App\Traits\ExactDateSerialization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class SaleInvoiceItem extends Model
{
    use ExactDateSerialization;
    use SoftDeletes;

    protected $table = 'sale_invoice_items';

    protected $primaryKey = 'item_id';

    protected $keyType = 'int';

    public $incrementing = true;

    public $timestamps = true;

    protected $fillable = [
        'invoice_id',
        'package_id',
        'voucher_price',
        'voucher_count',
        'item_discount',
        'is_custom_discount',
        'item_total_amount',
    ];

    protected function casts(): array
    {
        return [
            'voucher_price' => 'decimal:2',
            'voucher_count' => 'integer',
            'item_discount' => 'decimal:2',
            'is_custom_discount' => 'boolean',
            'item_total_amount' => 'decimal:2',
        ];
    }

    // Relationships
    public function saleInvoice(): BelongsTo
    {
        return $this->belongsTo(SaleInvoice::class, 'invoice_id', 'invoice_id');
    }

    public function voucherPackage(): BelongsTo
    {
        return $this->belongsTo(VoucherPackage::class, 'package_id', 'package_id');
    }

    // Calculations in Minor Units (Integers) for Absolute Financial Accuracy
    public function grossAmountMinor(): int
    {
        $priceMinor = DecimalAmount::toMinorUnits($this->voucher_price);

        return $priceMinor * (int) $this->voucher_count;
    }

    public function calculateDiscountAmountMinor(): int
    {
        $grossMinor = $this->grossAmountMinor();
        $discountBasisPoints = (int) round(((float) ($this->item_discount ?? 0.0)) * 100);

        return intdiv($grossMinor * $discountBasisPoints + 5000, 10000);
    }

    public function calculateLineTotalMinor(): int
    {
        return max(0, $this->grossAmountMinor() - $this->calculateDiscountAmountMinor());
    }

    public function grossAmount(): float
    {
        return (float) DecimalAmount::fromMinorUnits($this->grossAmountMinor());
    }

    public function calculateDiscountAmount(): float
    {
        return (float) DecimalAmount::fromMinorUnits($this->calculateDiscountAmountMinor());
    }

    public function calculateLineTotal(): float
    {
        return (float) DecimalAmount::fromMinorUnits($this->calculateLineTotalMinor());
    }
}
