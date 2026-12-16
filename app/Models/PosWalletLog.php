<?php

namespace App\Models;

use App\Enums\WalletOperationType;
use App\Traits\ExactDateSerialization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PosWalletLog extends Model
{
    use ExactDateSerialization;
    use SoftDeletes;

    protected $table = 'pos_wallet_logs';

    protected $primaryKey = 'log_id';

    protected $keyType = 'int';

    public $incrementing = true;

    public $timestamps = true;

    protected $fillable = [
        'wallet_id',
        'transfer_id',
        'source_type',
        'source_id',
        'source_uuid',
        'origin_type',
        'log_operation_type',
        'log_amount',
        'balance_before',
        'balance_after',
        'balance_snapshot_source',
        'currency_code',
        'log_statement',
        'log_date',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'log_date' => 'datetime',
            'log_amount' => 'decimal:2',
            'balance_before' => 'decimal:2',
            'balance_after' => 'decimal:2',
            'log_operation_type' => WalletOperationType::class,
        ];
    }

    // Relationships
    public function wallet(): BelongsTo
    {
        return $this->belongsTo(PosWallet::class, 'wallet_id', 'wallet_id');
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(WalletTransfer::class, 'transfer_id', 'transfer_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'user_id');
    }

    // Scopes
    public function scopeDeposits(Builder $query): Builder
    {
        return $query->where('log_operation_type', WalletOperationType::DEPOSIT);
    }

    public function scopeWithdrawals(Builder $query): Builder
    {
        return $query->where('log_operation_type', WalletOperationType::WITHDRAW);
    }

    public function scopeForWallet(Builder $query, int $walletId): Builder
    {
        return $query->where('wallet_id', $walletId);
    }

    // Checkers
    public function isDeposit(): bool
    {
        return $this->log_operation_type === WalletOperationType::DEPOSIT;
    }

    public function isWithdrawal(): bool
    {
        return $this->log_operation_type === WalletOperationType::WITHDRAW;
    }
}
