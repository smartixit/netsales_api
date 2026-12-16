<?php

namespace App\Services\Reports\Providers;

use App\Enums\OperationalReportType;
use App\Models\NetworkWallet;
use App\Models\NetworkWalletLog;
use App\Models\User;
use App\Services\Reports\AbstractOperationalReportProvider;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;

final class NetworkWalletReportProvider extends AbstractOperationalReportProvider
{
    public function type(): OperationalReportType
    {
        return OperationalReportType::NETWORK_WALLET;
    }

    protected function label(): string
    {
        return 'كشف حساب محفظة الشبكة';
    }

    protected function description(): string
    {
        return 'كشف حركات محفظة الشبكة مع الرصيد السابق واللاحق والعملة.';
    }

    protected function viewPermission(): string
    {
        return 'network_wallets.report';
    }

    protected function exportPermission(): string
    {
        return 'network_wallets.export';
    }

    protected function scopes(): array
    {
        return ['network'];
    }

    protected function posSelection(): string
    {
        return 'forbidden';
    }

    protected function pageProfileIds(): array
    {
        return ['a4-landscape'];
    }

    protected function statusChoices(): array
    {
        return ['DEPOSIT', 'WITHDRAW'];
    }

    protected function statusFilterLabel(): string
    {
        return 'نوع الحركة';
    }

    protected function columns(): array
    {
        return [
            ['id' => 'log_id', 'label' => 'رقم الحركة', 'data_type' => 'integer'],
            ['id' => 'log_date', 'label' => 'التاريخ', 'data_type' => 'date'],
            ['id' => 'log_operation', 'label' => 'نوع الحركة', 'data_type' => 'text'],
            ['id' => 'log_amount', 'label' => 'المبلغ', 'data_type' => 'currency'],
            ['id' => 'balance_before', 'label' => 'الرصيد وقت الترحيل قبل الحركة', 'data_type' => 'currency'],
            ['id' => 'balance_after', 'label' => 'الرصيد وقت الترحيل بعد الحركة', 'data_type' => 'currency'],
            ['id' => 'balance_snapshot_source', 'label' => 'مصدر لقطة الرصيد', 'data_type' => 'text'],
            ['id' => 'transfer_uuid', 'label' => 'مرجع التحويل', 'data_type' => 'text'],
            ['id' => 'transfer_direction', 'label' => 'اتجاه التحويل', 'data_type' => 'text'],
            ['id' => 'transfer_status', 'label' => 'حالة التحويل', 'data_type' => 'text'],
            ['id' => 'is_reversal', 'label' => 'قيد عكسي', 'data_type' => 'boolean'],
            ['id' => 'original_transfer_uuid', 'label' => 'مرجع التحويل الأصلي', 'data_type' => 'text'],
            ['id' => 'created_at', 'label' => 'وقت الترحيل', 'data_type' => 'datetime'],
            ['id' => 'currency_code', 'label' => 'العملة', 'data_type' => 'text'],
            ['id' => 'is_voided', 'label' => 'قيد محذوف ناعماً', 'data_type' => 'boolean'],
            ['id' => 'log_statement', 'label' => 'البيان', 'data_type' => 'text'],
            ['id' => 'created_by_name', 'label' => 'نفذها', 'data_type' => 'text'],
        ];
    }

    protected function sortableColumns(): array
    {
        return [
            'log_id' => 'log_id',
            'log_date' => 'log_date',
            'log_operation' => 'log_operation',
            'log_amount' => 'log_amount',
            'balance_before' => 'balance_before',
            'balance_after' => 'balance_after',
            'created_at' => 'created_at',
        ];
    }

    protected function metricSlots(): array
    {
        return [
            ['id' => 'record_count', 'label' => 'عدد الحركات', 'data_type' => 'integer'],
            ['id' => 'opening_balance', 'label' => 'الرصيد الافتتاحي للفترة', 'data_type' => 'currency'],
            ['id' => 'deposits', 'label' => 'إجمالي الإيداعات', 'data_type' => 'currency'],
            ['id' => 'withdrawals', 'label' => 'إجمالي السحوبات', 'data_type' => 'currency'],
            ['id' => 'closing_balance', 'label' => 'الرصيد الختامي للفترة', 'data_type' => 'currency'],
        ];
    }

    protected function summaryCharts(): array
    {
        return [['id' => 'wallet_movements', 'label' => 'حركة المحفظة', 'chart_type' => 'bar', 'value_key' => 'amount', 'label_key' => 'operation']];
    }

    private function wallet(int $networkId): NetworkWallet
    {
        return NetworkWallet::withTrashed()->where('network_id', $networkId)->firstOrFail();
    }

    private function query(int $networkId, array $filters): Builder
    {
        $pattern = $this->pattern($filters);
        $wallet = $this->wallet($networkId);

        $query = NetworkWalletLog::withTrashed()->with([
            'wallet' => fn ($relation) => $relation->withTrashed(),
            'createdBy',
            'transfer.originalTransfer',
        ])
            ->where('wallet_id', $wallet->wallet_id)
            ->when($filters['status'] ?? null, fn (Builder $q, string $value): Builder => $q->where('log_operation', $value))
            ->when($pattern !== null, fn (Builder $q): Builder => $q->where('log_statement', 'like', $pattern));

        return $this->applyDates($query, 'log_date', $filters);
    }

    private function periodBalances(NetworkWallet $wallet, array $filters): array
    {
        $ledger = NetworkWalletLog::withTrashed()->where('wallet_id', $wallet->wallet_id);
        $openingMinor = $this->toMinorUnits($wallet->opening_balance);

        if (! empty($filters['from_date'])) {
            $beforePeriod = (clone $ledger)->where('log_date', '<', $filters['from_date'].' 00:00:00');
            $deposits = $this->toMinorUnits(
                (clone $beforePeriod)->where('log_operation', 'DEPOSIT')->sum('log_amount')
            );
            $withdrawals = $this->toMinorUnits(
                (clone $beforePeriod)->where('log_operation', 'WITHDRAW')->sum('log_amount')
            );

            $openingMinor = $this->addMinorUnits($openingMinor, $deposits);
            $openingMinor = $this->addMinorUnits($openingMinor, -$withdrawals);
        }

        $closingMinor = $this->toMinorUnits($wallet->wallet_balance);
        if (! empty($filters['to_date'])) {
            $throughPeriod = (clone $ledger)->where('log_date', '<=', $filters['to_date'].' 23:59:59');
            $deposits = $this->toMinorUnits(
                (clone $throughPeriod)->where('log_operation', 'DEPOSIT')->sum('log_amount')
            );
            $withdrawals = $this->toMinorUnits(
                (clone $throughPeriod)->where('log_operation', 'WITHDRAW')->sum('log_amount')
            );

            $closingMinor = $this->addMinorUnits(
                $this->toMinorUnits($wallet->opening_balance),
                $deposits
            );
            $closingMinor = $this->addMinorUnits($closingMinor, -$withdrawals);
        }

        return [
            $this->fromMinorUnits($openingMinor),
            $this->fromMinorUnits($closingMinor),
        ];
    }

    public function build(User $user, int $networkId, ?int $posId, array $filters): CursorPaginator
    {
        return $this->paginate(
            $this->query($networkId, $filters),
            $filters,
            'created_at',
            'log_id',
            'asc'
        );
    }

    public function summary(User $user, int $networkId, ?int $posId, array $filters): array
    {
        $wallet = $this->wallet($networkId);
        $query = $this->query($networkId, $filters);
        [$opening, $closing] = $this->periodBalances($wallet, $filters);
        $groups = (clone $query)->reorder()
            ->selectRaw('log_operation as operation, SUM(log_amount) as amount')
            ->groupBy('log_operation')
            ->get();

        return [
            'record_count' => (clone $query)->count(),
            'opening_balance' => $this->amountValue($opening),
            'opening_balance_source' => $wallet->opening_balance_source,
            'deposits' => $this->amountValue((clone $query)->where('log_operation', 'DEPOSIT')->sum('log_amount')),
            'withdrawals' => $this->amountValue((clone $query)->where('log_operation', 'WITHDRAW')->sum('log_amount')),
            'closing_balance' => $this->amountValue($closing),
            'currency_code' => $wallet->currency_code,
            'wallet_uuid' => $wallet->wallet_uuid,
            'charts' => [
                'wallet_movements' => $groups->map(fn ($row): array => [
                    'operation' => $row->operation,
                    'amount' => $this->amountValue($row->amount),
                ])->all(),
            ],
        ];
    }

    public function exportColumns(): array
    {
        return [
            'log_id' => 'رقم الحركة',
            'log_date' => 'التاريخ',
            'log_operation' => 'نوع الحركة',
            'log_amount' => 'المبلغ',
            'balance_before' => 'الرصيد قبل الحركة',
            'balance_after' => 'الرصيد بعد الحركة',
            'currency_code' => 'العملة',
            'balance_snapshot_source' => 'مصدر لقطة الرصيد',
            'transfer_uuid' => 'مرجع التحويل',
            'transfer_direction' => 'اتجاه التحويل',
            'transfer_status' => 'حالة التحويل',
            'is_reversal' => 'قيد عكسي',
            'original_transfer_uuid' => 'مرجع التحويل الأصلي',
            'created_at' => 'وقت الترحيل',
            'is_voided' => 'قيد محذوف ناعماً',
            'log_statement' => 'البيان',
            'wallet_uuid' => 'مرجع المحفظة',
            'created_by_name' => 'نفذها',
        ];
    }

    public function serializeExportRow(mixed $row): array
    {
        return [
            'log_id' => $row->log_id,
            'log_date' => $this->dateValue($row->log_date),
            'log_operation' => $this->enumValue($row->log_operation),
            'log_amount' => $this->amountValue($row->log_amount),
            'balance_before' => $this->amountValue($row->balance_before),
            'balance_after' => $this->amountValue($row->balance_after),
            'balance_snapshot_source' => $row->balance_snapshot_source,
            'transfer_uuid' => $row->transfer?->transfer_uuid,
            'transfer_direction' => match ($row->transfer?->direction) {
                'NET_TO_POS' => 'من الشبكة إلى نقطة البيع',
                'POS_TO_NET' => 'من نقطة البيع إلى الشبكة',
                default => null,
            },
            'transfer_status' => match ($row->transfer?->status) {
                'COMPLETED' => 'مكتمل',
                'REVERSED' => 'معكوس',
                default => $row->transfer?->status,
            },
            'is_reversal' => $row->transfer?->isReversal() ?? false,
            'original_transfer_uuid' => $row->transfer?->originalTransfer?->transfer_uuid,
            'created_at' => $this->dateValue($row->created_at),
            'currency_code' => $row->currency_code,
            'is_voided' => $row->trashed(),
            'log_statement' => $row->log_statement,
            'wallet_uuid' => $row->wallet?->wallet_uuid,
            'created_by_name' => $row->createdBy?->user_full_name,
        ];
    }
}
