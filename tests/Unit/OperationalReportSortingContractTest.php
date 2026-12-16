<?php

namespace Tests\Unit;

use App\Enums\OperationalReportType;
use App\Services\Reports\OperationalReportProviderRegistry;
use Tests\TestCase;

final class OperationalReportSortingContractTest extends TestCase
{
    public function test_each_operational_report_exposes_only_explicitly_allowlisted_sort_fields(): void
    {
        $registry = app(OperationalReportProviderRegistry::class);
        $cases = [
            [
                OperationalReportType::SALES,
                [
                    'invoice_total_amount' => 'invoice_total_amount',
                    'invoice_date' => 'invoice_date',
                ],
            ],
            [
                OperationalReportType::EXPENSES,
                [
                    'expense_total_amount' => 'expense_total_amount',
                    'expense_date' => 'expense_date',
                ],
            ],
            [
                OperationalReportType::NETWORK_WALLET,
                [
                    'log_amount' => 'log_amount',
                    'created_at' => 'created_at',
                ],
            ],
            [
                OperationalReportType::POS_WALLET,
                [
                    'log_amount' => 'log_amount',
                    'log_date' => 'log_date',
                ],
            ],
            [
                OperationalReportType::DEBT_AGING,
                [
                    'remaining_amount' => 'remaining_amount',
                    'invoice_date' => 'invoice_date',
                ],
            ],
            [
                OperationalReportType::REQUESTS,
                [
                    'request_total_amount' => 'request_total_amount',
                    'request_date' => 'request_date',
                ],
            ],
        ];

        foreach ($cases as [$type, $allowedFields]) {
            $provider = $registry->get($type);
            $definition = $provider->definition();
            $columns = collect($definition['columns'])->keyBy('id');
            $sectionIds = array_column($definition['sections'], 'id');

            $sectionsById = collect($definition['sections'])->keyBy('id');
            $this->assertTrue($sectionsById->has('notes'));
            $this->assertTrue($sectionsById->has('signatures'));
            $this->assertFalse($sectionsById->get('notes')['visible_by_default']);
            $this->assertFalse($sectionsById->get('signatures')['visible_by_default']);
            $this->assertNotEmpty($sectionsById->get('notes')['description']);
            $this->assertNotEmpty($sectionsById->get('signatures')['description']);

            foreach ($allowedFields as $fieldId => $databaseColumn) {
                $this->assertSame(
                    $databaseColumn,
                    $provider->resolveSortColumn($fieldId),
                    sprintf(
                        'Unexpected sort mapping for [%s:%s].',
                        $type->value,
                        $fieldId
                    )
                );
                $this->assertTrue(
                    $columns->get($fieldId)['sortable'],
                    sprintf(
                        'Catalog must advertise [%s:%s] as sortable.',
                        $type->value,
                        $fieldId
                    )
                );
            }

            $this->assertNull(
                $provider->resolveSortColumn('created_by_name'),
                sprintf(
                    'Unlisted fields must not be sortable for [%s].',
                    $type->value
                )
            );
        }
    }

    public function test_provider_sort_allowlist_does_not_accept_raw_sql_or_unknown_identifiers(): void
    {
        $provider = app(OperationalReportProviderRegistry::class)
            ->get(OperationalReportType::SALES);

        $this->assertNull($provider->resolveSortColumn('invoice_total_amount desc'));
        $this->assertNull(
            $provider->resolveSortColumn('invoice_total_amount; DROP TABLE users')
        );
        $this->assertNull($provider->resolveSortColumn('unknown_column'));
    }
}
