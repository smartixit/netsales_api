<?php

namespace App\Repositories;

use App\Enums\WalletOperationType;
use App\Interfaces\NetworkWalletLogRepositoryInterface;
use App\Models\NetworkWallet;
use App\Models\NetworkWalletLog;
use App\Support\DecimalAmount;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Collection;

/**
 * مستودع دفتر أستاذ وسجلات محافظ مزودي الشبكات (Network Wallet Log Repository).
 *
 * @property NetworkWalletLog $model
 */
class NetworkWalletLogRepository extends BaseRepository implements NetworkWalletLogRepositoryInterface
{
    public function __construct(NetworkWalletLog $model)
    {
        parent::__construct($model);
    }

    /**
     * جلب قائمة سجلات المحافظ مع الفلترة والترقيم بالمؤشر.
     */
    public function getFiltered(array $filters = [], array $relations = ['wallet', 'createdBy']): Collection|CursorPaginator
    {
        $query = $this->model->newQuery()->with($relations);

        if (! empty($filters['wallet_id'])) {
            $query->forWallet((int) $filters['wallet_id']);
        }

        if (! empty($filters['log_operation'])) {
            $op = $filters['log_operation'] instanceof WalletOperationType ? $filters['log_operation'] : WalletOperationType::tryFrom($filters['log_operation']);
            if ($op === WalletOperationType::DEPOSIT) {
                $query->deposits();
            } elseif ($op === WalletOperationType::WITHDRAW) {
                $query->withdrawals();
            } else {
                $query->where('log_operation', $filters['log_operation']);
            }
        }

        if (! empty($filters['created_by'])) {
            $query->where('created_by', (int) $filters['created_by']);
        }

        if (! empty($filters['from_date'])) {
            $query->whereDate('log_date', '>=', $filters['from_date']);
        }

        if (! empty($filters['to_date'])) {
            $query->whereDate('log_date', '<=', $filters['to_date']);
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($q) use ($search) {
                $q->where('log_statement', 'like', "%{$search}%")
                    ->orWhereHas('createdBy', function ($userQuery) use ($search) {
                        $userQuery->where('user_full_name', 'like', "%{$search}%");
                    });

                if (ctype_digit($search)) {
                    $q->orWhere('log_id', (int) $search);
                }
            });
        }

        $perPage = min(max(1, (int) ($filters['per_page'] ?? 15)), 50);

        if (! empty($filters['all'])) {
            return $query->orderBy('log_id', 'desc')->get();
        }

        return $query->orderBy('log_id', 'desc')->cursorPaginate($perPage);
    }

    /**
     * جلب سجلات محفظة شبكة محددة مع الفلترة والترقيم بالمؤشر.
     */
    public function getLogsForWallet(int $walletId, array $filters = [], array $relations = ['createdBy']): Collection|CursorPaginator
    {
        $filters['wallet_id'] = $walletId;

        return $this->getFiltered($filters, $relations);
    }

    /**
     * إنشاء قيد مالي جديد في دفتر أستاذ محفظة الشبكة.
     */
    public function createLog(int $walletId, WalletOperationType|string $operation, float $amount, string $statement, ?int $createdBy = null, ?string $date = null, ?int $transferId = null, string $originType = 'LEGACY', ?string $sourceType = null, ?int $sourceId = null, ?string $sourceUuid = null): NetworkWalletLog
    {
        $wallet = NetworkWallet::query()->lockForUpdate()->findOrFail($walletId);
        $operationValue = $operation instanceof WalletOperationType ? $operation->value : $operation;
        $amountMinor = DecimalAmount::toMinorUnits($amount);
        if ($amountMinor < 0) {
            throw new \InvalidArgumentException('Wallet log amounts cannot be negative.');
        }

        $balanceAfterMinor = DecimalAmount::toMinorUnits($wallet->wallet_balance);
        $balanceBeforeMinor = match ($operationValue) {
            WalletOperationType::DEPOSIT->value => DecimalAmount::add($balanceAfterMinor, -$amountMinor),
            WalletOperationType::WITHDRAW->value => DecimalAmount::add($balanceAfterMinor, $amountMinor),
            default => $balanceAfterMinor,
        };
        $currencyCode = strtoupper(trim((string) $wallet->currency_code));
        if (preg_match('/^[A-Z]{3}$/D', $currencyCode) !== 1) {
            throw new \LogicException('The network wallet currency code is invalid.');
        }

        return $this->create([
            'wallet_id' => $walletId,
            'transfer_id' => $transferId,
            'origin_type' => $originType,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'source_uuid' => $sourceUuid,
            'log_operation' => $operationValue,
            'log_amount' => DecimalAmount::fromMinorUnits($amountMinor),
            'balance_before' => DecimalAmount::fromMinorUnits($balanceBeforeMinor),
            'balance_after' => DecimalAmount::fromMinorUnits($balanceAfterMinor),
            'balance_snapshot_source' => 'LIVE',
            'currency_code' => $currencyCode,
            'log_statement' => $statement,
            'log_date' => $date ?? now('Asia/Aden'),
            'created_by' => $createdBy,
        ]);
    }
}
