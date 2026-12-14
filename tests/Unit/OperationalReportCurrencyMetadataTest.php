<?php

namespace Tests\Unit;

use App\Enums\OperationalReportType;
use App\Services\Reports\OperationalReportProviderRegistry;
use Tests\TestCase;

final class OperationalReportCurrencyMetadataTest extends TestCase
{
    public function test_financial_report_fields_declare_currency_data_types_explicitly(): void
    {
        $registry = app(OperationalReportProviderRegistry::class);

        $expectedCurrencyFields = [
            'sales' => [
                'invoice_total_amount',
                'paid_amount',
                'remaining_amount',
                'total_amount',
            ],
            'expenses' => [
                'expense_total_amount',
                'total_amount',
            ],
            'requests' => [
                'request_total_amount',
                'total_amount',
            ],
            'network_wallet_statement' => [
                'log_amount',
                'balance_before',
                'balance_after',
                'opening_balance',
                'deposits',
                'withdrawals',
                'closing_balance',
            ],
            'pos_wallet_statement' => [
                'log_amount',
                'balance_before',
                'balance_after',
                'opening_balance',
                'deposits',
                'withdrawals',
                'closing_balance',
                'credit_limit',
            ],
            'debt_aging' => [
                'invoice_total_amount',
                'paid_amount',
                'remaining_amount',
                'total_outstanding',
                'bucket_0_30',
                'bucket_31_60',
                'bucket_61_90',
                'bucket_over_90',
            ],
        ];

        foreach (OperationalReportType::cases() as $type) {
            $definition = $registry->get($type)->definition();
            $actualCurrencyFields = [];

            foreach (['columns', 'metric_slots'] as $section) {
                foreach ($definition[$section] as $field) {
                    if (($field['data_type'] ?? null) === 'currency') {
                        $actualCurrencyFields[$field['id']] = true;
                    }
                }
            }

            $this->assertEqualsCanonicalizing(
                $expectedCurrencyFields[$type->value] ?? [],
                array_keys($actualCurrencyFields),
                sprintf(
                    'Unexpected currency metadata for report [%s].',
                    $type->value
                )
            );

            foreach (['columns', 'metric_slots'] as $section) {
                foreach ($definition[$section] as $field) {
                    if (str_ends_with($field['id'], '_count')) {
                        $this->assertSame(
                            'integer',
                            $field['data_type'],
                            sprintf(
                                'Count field [%s] must remain an integer.',
                                $field['id']
                            )
                        );
                    }
                }
            }
        }
    }
}
