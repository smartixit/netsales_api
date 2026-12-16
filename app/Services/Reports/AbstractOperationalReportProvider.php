<?php

namespace App\Services\Reports;

use App\Contracts\Reports\OperationalReportProvider;
use App\Enums\OperationalReportType;
use App\Models\NetworkWallet;
use App\Support\DecimalAmount;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

abstract class AbstractOperationalReportProvider implements OperationalReportProvider
{
    abstract protected function label(): string;

    abstract protected function description(): string;

    abstract protected function viewPermission(): string;

    abstract protected function exportPermission(): string;

    /** @return list<string> */
    abstract protected function scopes(): array;

    abstract protected function posSelection(): string;

    /** @return list<array<string, mixed>> */
    abstract protected function columns(): array;

    /**
     * Public field IDs mapped to safe, direct query columns.
     *
     * @return array<string, string>
     */
    protected function sortableColumns(): array
    {
        return [];
    }

    public function resolveSortColumn(string $fieldId): ?string
    {
        return $this->sortableColumns()[$fieldId] ?? null;
    }


    /** @return list<array<string, mixed>> */
    abstract protected function metricSlots(): array;

    /** @return list<string> */
    protected function pageProfileIds(): array
    {
        return ['a4-portrait'];
    }

    /** @return list<string> */
    protected function supportedLocaleTags(): array
    {
        return ['ar'];
    }

    /** @return list<array<string, mixed>> */
    abstract protected function summaryCharts(): array;

    /** @return list<string> */
    abstract protected function statusChoices(): array;

    protected function statusFilterLabel(): string
    {
        return 'الحالة';
    }

    protected function saleTypeFilterLabel(): string
    {
        return 'نوع البيع';
    }

    protected function choiceLabel(string $filterId, string $value): string
    {
        return match ($filterId) {
            'sale_type' => match ($value) {
                'CASH' => 'نقدي',
                'CREDIT' => 'آجل',
                default => $value,
            },
            'status' => match ($value) {
                'PAID' => 'مدفوعة',
                'PARTIALLY_PAID' => 'مدفوعة جزئياً',
                'UNPAID' => 'غير مدفوعة',
                'PENDING' => 'قيد الانتظار',
                'APPROVED' => 'معتمدة',
                'REJECTED' => 'مرفوضة',
                'CANCELLED' => 'ملغاة',
                'DEPOSIT' => 'إيداع',
                'WITHDRAW' => 'سحب',
                'COMPLETED' => 'مكتمل',
                'REVERSED' => 'معكوس',
                default => $value,
            },
            default => $value,
        };
    }

    /** @return list<string> */
    protected function saleTypeChoices(): array
    {
        return [];
    }

    public function definition(): array
    {
        $type = $this->type();
        $filters = [
            ['id' => 'from_date', 'label' => 'من تاريخ', 'kind' => 'date', 'required' => false],
            ['id' => 'to_date', 'label' => 'إلى تاريخ', 'kind' => 'date', 'required' => false],
            ['id' => 'search', 'label' => 'بحث', 'kind' => 'text', 'required' => false, 'max_length' => 120],
        ];
        if ($statuses = $this->statusChoices()) {
            $filters[] = ['id' => 'status', 'label' => $this->statusFilterLabel(), 'kind' => 'single_choice', 'required' => false, 'choices' => array_map(fn (string $value): array => ['value' => $value, 'label' => $this->choiceLabel('status', $value)], $statuses)];
        }
        if ($saleTypes = $this->saleTypeChoices()) {
            $filters[] = ['id' => 'sale_type', 'label' => $this->saleTypeFilterLabel(), 'kind' => 'single_choice', 'required' => false, 'choices' => array_map(fn (string $value): array => ['value' => $value, 'label' => $this->choiceLabel('sale_type', $value)], $saleTypes)];
        }
        $charts = $this->summaryCharts();
        $columns = $this->columns();
        $metrics = $this->metricSlots();
        $category = match ($type) {
            OperationalReportType::SALES => 'المبيعات والفواتير',
            OperationalReportType::EXPENSES => 'المصروفات',
            OperationalReportType::NETWORK_WALLET,
            OperationalReportType::POS_WALLET => 'المحافظ وكشوف الحساب',
            OperationalReportType::DEBT_AGING => 'الديون والتحصيل',
            OperationalReportType::REQUESTS => 'الطلبات',
        };
        $sections = [
            [
                'id' => 'criteria',
                'label' => 'الفلاتر والمعايير المطبقة',
                'description' => 'النطاق والفلاتر والترتيب المستخدمة لاستخراج التقرير.',
                'visible_by_default' => true,
            ],
            [
                'id' => 'table',
                'label' => 'جدول النتائج',
                'description' => 'السجلات المطابقة لمعايير التقرير.',
                'visible_by_default' => $columns !== [],
            ],
        ];

        if ($metrics !== []) {
            $sections[] = [
                'id' => 'metrics',
                'label' => 'المؤشرات الملخصة',
                'description' => 'المؤشرات والقيم الإجمالية للتقرير.',
                'visible_by_default' => true,
            ];
        }

        if ($charts !== []) {
            $sections[] = [
                'id' => 'charts',
                'label' => 'الرسوم البيانية',
                'description' => 'التوزيعات والاتجاهات المستخرجة من نتائج التقرير.',
                'visible_by_default' => true,
            ];
        }

        $sections[] = [
            'id' => 'cover',
            'label' => 'صفحة الغلاف',
            'description' => 'إضافة صفحة افتتاحية مستقلة للمستند.',
            'visible_by_default' => false,
        ];
        $sections[] = [
            'id' => 'notes',
            'label' => 'الملاحظات',
            'description' => 'تُضاف إلى ملف PDF الحالي فقط ولا تُحفظ على الخادم.',
            'visible_by_default' => false,
        ];
        $sections[] = [
            'id' => 'signatures',
            'label' => 'التوقيعات',
            'description' => 'مساحة فارغة للتوقيع اليدوي ولا تمثل اعتماداً إلكترونياً.',
            'visible_by_default' => false,
        ];
        return [
            'id' => $type->value,
            'schema_version' => 1,
            'title_key' => 'operational_reports.'.$type->value.'.title',
            'description_key' => 'operational_reports.'.$type->value.'.description',
            'supported_locale_tags' => $this->supportedLocaleTags(),
            'label' => $this->label(),
            'description' => $this->description(),
            'category' => $category,
            'permissions' => ['view' => $this->viewPermission(), 'export' => $this->exportPermission()],
            'supported_scopes' => $this->scopes(),
            'pos_selection' => $this->posSelection(),
            'filters' => $filters,
            'columns' => array_map(
                function (array $column): array {
                    $columnId = (string) ($column['id'] ?? '');

                    return array_merge([
                        'visible_by_default' => true,
                        'hideable' => true,
                        'sortable' => false,
                        'groupable' => false,
                    ], $column, [
                        // Sort capability is derived exclusively from the server allowlist.
                        'sortable' => $columnId !== ''
                            && array_key_exists($columnId, $this->sortableColumns()),
                        // Grouping remains unavailable until providers expose a safe aggregate contract.
                        'groupable' => false,
                    ]);
                },
                $columns
            ),
            'metric_slots' => $metrics,
            'sections' => $sections,
            'max_page_size' => 100,
            'chart_slots' => $charts,
            'templates' => [['id' => 'netsales.operational-report.'.$type->value.'.executive', 'version' => '1.0.0']],
            'page_profile_ids' => $this->pageProfileIds(),
            'execution_policy' => 'server',
            'client_row_limit' => null,
            'charts_available' => $charts !== [],
            'export_formats' => ['CSV'],
        ];
    }

    /**
     * @template TModel of Model
     * @param Builder<TModel> $query
     * @param array<string, mixed> $filters
     * @return Builder<TModel>
     */
    protected function applyDates(Builder $query, string $column, array $filters): Builder
    {
        return $query
            ->when($filters['from_date'] ?? null, fn (Builder $q, string $date): Builder => $q->where($column, '>=', Carbon::parse($date)->startOfDay()))
            ->when($filters['to_date'] ?? null, fn (Builder $q, string $date): Builder => $q->where($column, '<=', Carbon::parse($date)->endOfDay()));
    }

    /**
     * @template TModel of Model
     * @param Builder<TModel> $query
     * @param array<string, mixed> $filters
     * @return CursorPaginator<int, TModel>
     */
    protected function paginate(
        Builder $query,
        array $filters,
        string $dateColumn,
        string $key,
        string $defaultDirection = 'desc'
    ): CursorPaginator {
        $sortFieldId = $filters['sort_by'] ?? null;
        $sortColumn = is_string($sortFieldId)
            ? $this->resolveSortColumn($sortFieldId)
            : null;
        $sortDirection = ($filters['sort_direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        if ($sortColumn !== null) {
            $query->orderBy($sortColumn, $sortDirection);
            if ($sortColumn !== $key) {
                $query->orderBy($key, $sortDirection);
            }
        } else {
            $query
                ->orderBy($dateColumn, $defaultDirection)
                ->orderBy($key, $defaultDirection);
        }

        return $query->cursorPaginate(
            (int) ($filters['per_page'] ?? 25),
            ['*'],
            'cursor',
            $filters['cursor'] ?? null
        );
    }

    /** @param array<string, mixed> $filters */
    protected function pattern(array $filters): ?string
    {
        $search = trim((string) ($filters['search'] ?? ''));

        return $search === '' ? null : '%'.$search.'%';
    }

    protected function enumValue(mixed $value): mixed
    {
        return $value instanceof \BackedEnum ? $value->value : $value;
    }

    protected function dateValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return $value instanceof \DateTimeInterface ? $value->format('Y-m-d H:i:s') : (string) $value;
    }

    protected function currencyCode(int $networkId): string
    {
        $currencyCode = NetworkWallet::withTrashed()
            ->where('network_id', $networkId)
            ->value('currency_code');

        if (! is_string($currencyCode)) {
            throw new \LogicException('The operational network currency is not configured.');
        }

        $normalized = strtoupper(trim($currencyCode));
        if (preg_match('/^[A-Z]{3}$/D', $normalized) !== 1) {
            throw new \LogicException('The operational network currency code is invalid.');
        }

        return $normalized;
    }

    protected function amountValue(mixed $value): string
    {
        return DecimalAmount::format($value);
    }

    protected function toMinorUnits(mixed $value): int
    {
        return DecimalAmount::toMinorUnits($value);
    }

    protected function fromMinorUnits(int $minorUnits): string
    {
        return DecimalAmount::fromMinorUnits($minorUnits);
    }

    protected function addMinorUnits(int $left, int $right): int
    {
        return DecimalAmount::add($left, $right);
    }

    /** @return array<string, string|int|float> */
    protected function chartPoint(string $label, string|int|float $value, ?string $series = null): array
    {
        return array_filter(['label' => $label, 'value' => $value, 'series' => $series], static fn ($v) => $v !== null);
    }
}
