<?php

namespace App\Services;

use App\Enums\RequestStatus;
use App\Enums\SaleType;
use App\Models\Expense;
use App\Models\Network;
use App\Models\NetworkWallet;
use App\Models\Request as ProcurementRequest;
use App\Models\SaleInvoice;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class NetworkWorkspaceOverviewService
{
    private const TIMEZONE = 'Asia/Aden';

    /**
     * Build an overview using only records and permissions in the requested network.
     *
     * @return array<string, mixed>
     */
    public function getOverview(
        User $user,
        Network $network,
        string $period,
        ?string $customFrom = null,
        ?string $customTo = null
    ): array {
        $now = CarbonImmutable::now(self::TIMEZONE);
        [$from, $to, $days] = $this->resolvePeriodWindow($now, $period, $customFrom, $customTo);
        $granularity = $days > 90 ? 'month' : 'day';
        $networkId = (int) $network->network_id;
        $can = static fn (string $permission): bool => $user->hasPermission($permission, $networkId);

        $metrics = [];
        $recentPendingRequests = [];

        if ($can('pos.view')) {
            $links = DB::table('network_pos')
                ->join('pos', 'pos.pos_id', '=', 'network_pos.pos_id')
                ->whereNull('pos.deleted_at')
                ->where('network_pos.network_id', $networkId)
                ->selectRaw(
                    'COUNT(*) as total,
                    COALESCE(SUM(CASE WHEN network_pos.status = 1 THEN 1 ELSE 0 END), 0) as active,
                    COALESCE(SUM(CASE WHEN network_pos.status = 0 THEN 1 ELSE 0 END), 0) as inactive'
                )
                ->first();

            $metrics['points_of_sale'] = [
                'total' => (int) ($links->total ?? 0),
                'active' => (int) ($links->active ?? 0),
                'inactive' => (int) ($links->inactive ?? 0),
            ];
        }

        if ($can('requests.view')) {
            $requestCounts = DB::table('requests')
                ->where('network_id', $networkId)
                ->whereNull('deleted_at')
                ->select('status')
                ->selectRaw('COUNT(*) as aggregate')
                ->groupBy('status')
                ->pluck('aggregate', 'status');

            $metrics['requests'] = [
                'total' => (int) $requestCounts->sum(),
                'pending' => (int) ($requestCounts[RequestStatus::PENDING->value] ?? 0),
                'approved' => (int) ($requestCounts[RequestStatus::APPROVED->value] ?? 0),
                'rejected' => (int) ($requestCounts[RequestStatus::REJECTED->value] ?? 0),
                'cancelled' => (int) ($requestCounts[RequestStatus::CANCELLED->value] ?? 0),
            ];

            $pendingRequests = ProcurementRequest::query()
                ->where('network_id', $networkId)
                ->where('status', RequestStatus::PENDING->value)
                ->with(['pos:pos_id,pos_name'])
                ->orderByDesc('request_date')
                ->orderByDesc('request_id')
                ->limit(5)
                ->get([
                    'request_id',
                    'request_uuid',
                    'network_id',
                    'pos_id',
                    'sale_type',
                    'request_date',
                    'request_total_amount',
                    'status',
                ]);

            $recentPendingRequests = $pendingRequests->map(
                static function (ProcurementRequest $request): array {
                    $saleType = $request->sale_type instanceof SaleType
                        ? $request->sale_type
                        : SaleType::tryFrom((string) $request->sale_type);

                    return [
                        'request_id' => (int) $request->request_id,
                        'request_uuid' => $request->request_uuid,
                        'pos_id' => (int) $request->pos_id,
                        'pos_name' => $request->pos?->pos_name ?? 'نقطة بيع غير متاحة',
                        'sale_type' => $saleType?->value,
                        'sale_type_label' => $saleType?->label(),
                        'request_date' => $request->request_date?->toIso8601String(),
                        'request_total_amount' => number_format((float) $request->request_total_amount, 2, '.', ''),
                        'status' => RequestStatus::PENDING->value,
                        'status_label' => RequestStatus::PENDING->label(),
                    ];
                }
            )->values()->all();
        }

        if ($can('voucher_packages.view')) {
            $packages = DB::table('voucher_packages')
                ->where('network_id', $networkId)
                ->whereNull('deleted_at')
                ->selectRaw(
                    'COUNT(*) as total,
                    COALESCE(SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END), 0) as active,
                    COALESCE(SUM(CASE WHEN status = 0 THEN 1 ELSE 0 END), 0) as inactive'
                )
                ->first();

            $metrics['packages'] = [
                'total' => (int) ($packages->total ?? 0),
                'active' => (int) ($packages->active ?? 0),
                'inactive' => (int) ($packages->inactive ?? 0),
            ];
        }

        $salesTotal = 0.0;
        $paidTotal = 0.0;
        $outstandingTotal = 0.0;
        $salesSeriesByBucket = [];

        if ($can('sales.view')) {
            $sales = SaleInvoice::query()
                ->where('network_id', $networkId)
                ->whereBetween('invoice_date', [$from, $to])
                ->selectRaw(
                    'COUNT(*) as invoice_count,
                    COALESCE(SUM(invoice_total_amount), 0) as total_amount,
                    COALESCE(SUM(paid_amount), 0) as paid_amount,
                    COALESCE(SUM(remaining_amount), 0) as outstanding_amount'
                )
                ->first();

            $salesTotal = (float) ($sales?->total_amount ?? 0);
            $paidTotal = (float) ($sales?->paid_amount ?? 0);
            $outstandingTotal = (float) ($sales?->outstanding_amount ?? 0);

            $previousFrom = $from->subDays($days);
            $previousTotal = (float) SaleInvoice::query()
                ->where('network_id', $networkId)
                ->whereBetween('invoice_date', [$previousFrom, $from])
                ->sum('invoice_total_amount');

            $growthRate = $previousTotal > 0
                ? round((($salesTotal - $previousTotal) / $previousTotal) * 100, 1)
                : ($salesTotal > 0 ? 100.0 : 0.0);

            $todayStart = $now->startOfDay();
            $yesterdayStart = $now->subDay()->startOfDay();
            $yesterdayEnd = $now->subDay()->endOfDay();

            $todayRecord = SaleInvoice::query()
                ->where('network_id', $networkId)
                ->whereBetween('invoice_date', [$todayStart, $now])
                ->selectRaw('COUNT(*) as count, COALESCE(SUM(invoice_total_amount), 0) as total')
                ->first();

            $todayTotal = (float) ($todayRecord?->total ?? 0);
            $todayInvoiceCount = (int) ($todayRecord?->count ?? 0);

            $yesterdayTotal = (float) SaleInvoice::query()
                ->where('network_id', $networkId)
                ->whereBetween('invoice_date', [$yesterdayStart, $yesterdayEnd])
                ->sum('invoice_total_amount');

            $todayGrowthRate = $yesterdayTotal > 0
                ? round((($todayTotal - $yesterdayTotal) / $yesterdayTotal) * 100, 1)
                : ($todayTotal > 0 ? 100.0 : 0.0);

            $dateExpr = $granularity === 'month'
                ? "DATE_FORMAT(invoice_date, '%Y-%m')"
                : 'DATE(invoice_date)';

            $trendRows = SaleInvoice::query()
                ->where('network_id', $networkId)
                ->whereBetween('invoice_date', [$from, $to])
                ->groupBy(DB::raw($dateExpr))
                ->orderBy(DB::raw($dateExpr), 'asc')
                ->selectRaw(
                    "{$dateExpr} as bucket,
                    COUNT(*) as count,
                    COALESCE(SUM(invoice_total_amount), 0) as total,
                    COALESCE(SUM(paid_amount), 0) as paid_amount,
                    COALESCE(SUM(remaining_amount), 0) as outstanding_amount"
                )
                ->get();

            $trend = [];
            foreach ($trendRows as $row) {
                $bucket = (string) $row->bucket;
                $salesSeriesByBucket[$bucket] = [
                    'count' => (int) $row->count,
                    'total' => (float) $row->total,
                    'paid' => (float) $row->paid_amount,
                    'outstanding' => (float) $row->outstanding_amount,
                ];
                $trend[] = [
                    'date' => $bucket,
                    'count' => (int) $row->count,
                    'total' => (float) $row->total,
                ];
            }

            $metrics['sales'] = [
                'invoice_count' => (int) ($sales?->invoice_count ?? 0),
                'total_amount' => $this->formatAmount($salesTotal),
                'paid_amount' => $this->formatAmount($paidTotal),
                'outstanding_amount' => $this->formatAmount($outstandingTotal),
                'growth_rate' => $growthRate,
                'trend' => $trend,
                'today_sales' => [
                    'amount' => $this->formatAmount($todayTotal),
                    'invoice_count' => $todayInvoiceCount,
                    'yesterday_amount' => $this->formatAmount($yesterdayTotal),
                    'growth_rate' => $todayGrowthRate,
                ],
            ];
        }

        $expensesTotal = 0.0;
        $expensesSeriesByBucket = [];

        if ($can('expenses.view')) {
            $expenses = Expense::query()
                ->where('network_id', $networkId)
                ->whereBetween('expense_date', [$from, $to])
                ->selectRaw(
                    'COUNT(*) as expense_count,
                    COALESCE(SUM(expense_total_amount), 0) as total_amount'
                )
                ->first();

            $expensesTotal = (float) ($expenses?->total_amount ?? 0);

            $metrics['expenses'] = [
                'count' => (int) ($expenses?->expense_count ?? 0),
                'total_amount' => $this->formatAmount($expensesTotal),
            ];

            $expenseDateExpr = $granularity === 'month'
                ? "DATE_FORMAT(expense_date, '%Y-%m')"
                : 'DATE(expense_date)';

            $expenseRows = Expense::query()
                ->where('network_id', $networkId)
                ->whereBetween('expense_date', [$from, $to])
                ->groupBy(DB::raw($expenseDateExpr))
                ->orderBy(DB::raw($expenseDateExpr), 'asc')
                ->selectRaw("{$expenseDateExpr} as bucket, COALESCE(SUM(expense_total_amount), 0) as total")
                ->get();

            foreach ($expenseRows as $row) {
                $expensesSeriesByBucket[(string) $row->bucket] = (float) $row->total;
            }
        }

        if ($can('sales.view') || $can('expenses.view')) {
            $buckets = array_values(array_unique(array_merge(
                array_keys($salesSeriesByBucket),
                array_keys($expensesSeriesByBucket)
            )));
            sort($buckets);

            $analyticsTrend = [];
            foreach ($buckets as $bucket) {
                $s = $salesSeriesByBucket[$bucket] ?? ['count' => 0, 'total' => 0.0, 'paid' => 0.0, 'outstanding' => 0.0];
                $exp = $expensesSeriesByBucket[$bucket] ?? 0.0;
                $net = $s['total'] - $exp;

                $analyticsTrend[] = [
                    'period' => $bucket,
                    'granularity' => $granularity,
                    'invoice_count' => $s['count'],
                    'sales_total' => round($s['total'], 2),
                    'paid_amount' => round($s['paid'], 2),
                    'outstanding_amount' => round($s['outstanding'], 2),
                    'expenses_total' => round($exp, 2),
                    'net_cashflow' => round($net, 2),
                ];
            }

            $netCashflow = $salesTotal - $expensesTotal;
            $collectionRate = $salesTotal > 0 ? round(($paidTotal / $salesTotal) * 100, 1) : 0.0;
            $expenseRatio = $salesTotal > 0 ? round(($expensesTotal / $salesTotal) * 100, 1) : 0.0;

            $metrics['analytics_trend'] = $analyticsTrend;
            $metrics['financial_breakdown'] = [
                'sales_total' => $this->formatAmount($salesTotal),
                'collected_amount' => $this->formatAmount($paidTotal),
                'outstanding_amount' => $this->formatAmount($outstandingTotal),
                'expenses_amount' => $this->formatAmount($expensesTotal),
                'net_cashflow' => $this->formatAmount($netCashflow),
                'collection_rate' => $collectionRate,
                'expense_ratio' => $expenseRatio,
            ];
        }

        if ($can('network_wallets.view')) {
            $wallet = NetworkWallet::query()
                ->where('network_id', $networkId)
                ->first(['wallet_id', 'network_id', 'wallet_balance', 'status']);

            $todayStart = $now->startOfDay();
            $todayCashCollected = 0.0;
            if ($wallet !== null) {
                $todayCashCollected = (float) DB::table('network_wallet_logs')
                    ->where('wallet_id', $wallet->wallet_id)
                    ->where('log_operation', 'DEPOSIT')
                    ->whereBetween('log_date', [$todayStart, $now])
                    ->sum('log_amount');
            }

            $metrics['wallet'] = $wallet === null
                ? null
                : [
                    'wallet_id' => (int) $wallet->wallet_id,
                    'balance' => $this->formatAmount($wallet->wallet_balance),
                    'is_active' => (bool) $wallet->status,
                    'today_cash_collected' => $this->formatAmount($todayCashCollected),
                ];
        }

        $network->loadMissing('owner');

        return [
            'generated_at' => $now->toIso8601String(),
            'timezone' => self::TIMEZONE,
            'period' => [
                'key' => $period,
                'granularity' => $granularity,
                'days' => $days,
                'from' => $from->toIso8601String(),
                'to' => $to->toIso8601String(),
            ],
            'network' => $network,
            'metrics' => $metrics,
            'recent_pending_requests' => $recentPendingRequests,
        ];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: int}
     */
    private function resolvePeriodWindow(
        CarbonImmutable $now,
        string $period,
        ?string $customFrom,
        ?string $customTo
    ): array {
        if ($period === 'custom' && $customFrom !== null && $customTo !== null) {
            $from = CarbonImmutable::parse($customFrom, self::TIMEZONE)->startOfDay();
            $to = CarbonImmutable::parse($customTo, self::TIMEZONE)->endOfDay();
            $days = max(1, (int) $from->diffInDays($to) + 1);

            return [$from, $to, $days];
        }

        if ($period === 'this_year') {
            $from = $now->startOfYear()->startOfDay();
            $days = max(1, (int) $from->diffInDays($now) + 1);

            return [$from, $now, $days];
        }

        $days = match ($period) {
            '7d' => 7,
            '90d' => 90,
            '6m' => 180,
            '12m' => 365,
            default => 30,
        };

        return [$now->subDays($days - 1)->startOfDay(), $now, $days];
    }

    private function formatAmount(mixed $amount): string
    {
        return number_format((float) ($amount ?? 0), 2, '.', '');
    }
}
