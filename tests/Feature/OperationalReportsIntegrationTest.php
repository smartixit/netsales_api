<?php

namespace Tests\Feature;

use App\Enums\InvoicePaymentStatus;
use App\Enums\NetworkStatus;
use App\Enums\PosStatus;
use App\Enums\RequestStatus;
use App\Enums\RoleScope;
use App\Enums\SaleType;
use App\Enums\UserStatus;
use App\Models\Expense;
use App\Models\ExpenseItem;
use App\Models\Network;
use App\Models\NetworkPos;
use App\Models\NetworkWallet;
use App\Models\OperationalReportExport;
use App\Models\OperationalReportPreset;
use App\Models\Pos;
use App\Models\PosWallet;
use App\Models\Request as SupplyRequest;
use App\Models\SaleInvoice;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class OperationalReportsIntegrationTest extends TestCase
{
    use DatabaseTransactions;

    private User $owner;
    private Network $network;
    private Pos $pos;
    private NetworkWallet $networkWallet;
    private PosWallet $posWallet;

    /** @var array<string, string> */
    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = bin2hex(random_bytes(3));
        $this->owner = $this->createUserWithScope(RoleScope::NETWORK, [
            'user_full_name' => 'RPT Owner '.$suffix,
            'user_phone_number' => '77'.random_int(10000000, 99999999),
            'user_password' => bcrypt('reports-test-password'),
            'status' => UserStatus::ACTIVE,
        ]);
        $this->headers = $this->createAuthenticatedSession($this->owner)['headers'];

        $posOwner = $this->createUserWithScope(RoleScope::POS, [
            'user_full_name' => 'RPT POS '.$suffix,
            'user_phone_number' => '73'.random_int(10000000, 99999999),
            'user_password' => bcrypt('reports-test-password'),
            'status' => UserStatus::ACTIVE,
        ]);

        $this->network = Network::query()->create([
            'owner_id' => $this->owner->user_id,
            'network_name' => 'Reports Integration Network '.$suffix,
            'network_phone_number' => $this->owner->user_phone_number,
            'governorate_id' => 1,
            'directorate_id' => 1,
            'status' => NetworkStatus::ACTIVE,
        ]);

        $this->pos = Pos::query()->create([
            'owner_id' => $posOwner->user_id,
            'pos_name' => 'Reports Integration POS '.$suffix,
            'pos_phone_number' => $posOwner->user_phone_number,
            'governorate_id' => 1,
            'directorate_id' => 1,
            'status' => PosStatus::ACTIVE,
        ]);

        NetworkPos::query()->create([
            'network_id' => $this->network->network_id,
            'pos_id' => $this->pos->pos_id,
            'status' => true,
        ]);

        $this->networkWallet = NetworkWallet::query()->create([
            'network_id' => $this->network->network_id,
            'wallet_balance' => '1000.00',
            'opening_balance' => '1000.00',
            'currency_code' => 'YER',
            'status' => true,
        ]);

        $this->posWallet = PosWallet::query()->create([
            'network_id' => $this->network->network_id,
            'pos_id' => $this->pos->pos_id,
            'wallet_balance' => '500.00',
            'opening_balance' => '500.00',
            'credit_limit' => '1000.00',
            'currency_code' => 'YER',
            'status' => true,
        ]);

        $this->networkWallet->deposit(20.00, 'Network report deposit 20', $this->owner->user_id);
        $this->networkWallet->deposit(50.00, 'Network report deposit 50', $this->owner->user_id);
        $this->posWallet->deposit(15.00, 'POS report deposit 15', $this->owner->user_id);
        $this->posWallet->deposit(45.00, 'POS report deposit 45', $this->owner->user_id);

        $this->createInvoice('100.00', '100.00', '0.00', InvoicePaymentStatus::PAID, SaleType::CASH, '2026-12-01');
        $this->createInvoice('200.00', '200.00', '0.00', InvoicePaymentStatus::PAID, SaleType::CASH, '2026-12-02');
        $this->createInvoice('300.00', '300.00', '0.00', InvoicePaymentStatus::PAID, SaleType::CASH, '2026-12-03');
        $this->createInvoice('80.00', '20.00', '60.00', InvoicePaymentStatus::PARTIALLY_PAID, SaleType::CREDIT, '2026-12-04');
        $this->createInvoice('120.00', '90.00', '30.00', InvoicePaymentStatus::PARTIALLY_PAID, SaleType::CREDIT, '2026-12-05');

        $expenseHigh = Expense::query()->create([
            'network_id' => $this->network->network_id,
            'expense_total_amount' => '75.00',
            'expense_date' => Carbon::parse('2026-12-03 10:00:00', 'Asia/Aden'),
            'created_by' => $this->owner->user_id,
        ]);
        ExpenseItem::query()->create([
            'expense_id' => $expenseHigh->expense_id,
            'item_amount' => '75.00',
            'item_statement' => 'Printer cartridges',
        ]);

        $expenseLow = Expense::query()->create([
            'network_id' => $this->network->network_id,
            'expense_total_amount' => '25.00',
            'expense_date' => Carbon::parse('2026-12-04 10:00:00', 'Asia/Aden'),
            'created_by' => $this->owner->user_id,
        ]);
        ExpenseItem::query()->create([
            'expense_id' => $expenseLow->expense_id,
            'item_amount' => '25.00',
            'item_statement' => 'Paper supplies',
        ]);

        $this->createRequest('125.00', '2026-12-05', 'Network order 125');
        $this->createRequest('85.00', '2026-12-06', 'Network order 85');
    }

    public function test_catalog_exposes_every_operational_report_and_accurate_sort_capabilities(): void
    {
        $response = $this->withHeaders($this->headers)->getJson(
            '/api/v1/reports/catalog?'.http_build_query([
                'network_id' => $this->network->network_id,
                'pos_id' => $this->pos->pos_id,
            ])
        );

        $response->assertOk()->assertJsonPath('success', true);
        $byId = collect($response->json('data.reports'))->keyBy('id');

        $this->assertEqualsCanonicalizing([
            'sales',
            'expenses',
            'network_wallet_statement',
            'pos_wallet_statement',
            'debt_aging',
            'requests',
        ], $byId->keys()->all());

        $salesColumns = collect($byId->get('sales')['columns'])->keyBy('id');
        $this->assertTrue($salesColumns->get('invoice_total_amount')['sortable']);
        $this->assertFalse($salesColumns->get('pos_name')['sortable']);

        $debtColumns = collect($byId->get('debt_aging')['columns'])->keyBy('id');
        $this->assertFalse($debtColumns->get('age_days')['sortable']);
        $this->assertFalse($debtColumns->get('aging_bucket')['sortable']);

        $walletColumns = collect($byId->get('network_wallet_statement')['columns'])->keyBy('id');
        $this->assertTrue($walletColumns->get('balance_after')['sortable']);
        $this->assertTrue($walletColumns->get('created_at')['sortable']);
        $this->assertFalse($walletColumns->get('created_by_name')['sortable']);
    }

    public function test_sales_filters_sorting_cursor_pages_and_summary_match_the_database(): void
    {
        $filters = [
            'sale_type' => SaleType::CASH->value,
            'from_date' => '2026-12-01',
            'to_date' => '2026-12-03',
        ];
        $params = [
            'report_type' => 'sales',
            'network_id' => $this->network->network_id,
            'pos_id' => $this->pos->pos_id,
            'filters' => $filters,
            'sort_by' => 'invoice_total_amount',
            'sort_direction' => 'asc',
            'per_page' => 2,
        ];

        $firstPage = $this->withHeaders($this->headers)
            ->getJson('/api/v1/reports?'.http_build_query($params));
        $firstPage->assertOk()->assertJsonPath('success', true);
        $this->assertSame(
            ['100.00', '200.00'],
            array_column($firstPage->json('data'), 'invoice_total_amount')
        );

        $cursor = $firstPage->json('next_cursor') ?? $firstPage->json('meta.next_cursor');
        $this->assertNotNull($cursor, 'The first ordered page must expose its next cursor.');

        $secondPageParams = $params;
        $secondPageParams['cursor'] = $cursor;
        $secondPage = $this->withHeaders($this->headers)
            ->getJson('/api/v1/reports?'.http_build_query($secondPageParams));
        $secondPage->assertOk();
        $this->assertSame(['300.00'], array_column($secondPage->json('data'), 'invoice_total_amount'));
        $this->assertNull(
            $secondPage->json('next_cursor') ?? $secondPage->json('meta.next_cursor')
        );

        $descendingParams = $params;
        $descendingParams['sort_direction'] = 'desc';
        $descendingParams['per_page'] = 10;
        $descending = $this->withHeaders($this->headers)
            ->getJson('/api/v1/reports?'.http_build_query($descendingParams));
        $descending->assertOk();
        $this->assertSame(
            ['300.00', '200.00', '100.00'],
            array_column($descending->json('data'), 'invoice_total_amount')
        );

        $summary = $this->withHeaders($this->headers)->getJson(
            '/api/v1/reports/summary?'.http_build_query([
                'report_type' => 'sales',
                'network_id' => $this->network->network_id,
                'pos_id' => $this->pos->pos_id,
                'filters' => $filters,
            ])
        );
        $summary->assertOk()
            ->assertJsonPath('data.record_count', 3)
            ->assertJsonPath('data.total_amount', '600.00');
        $this->assertArrayHasKey('sales_by_day', $summary->json('data.charts'));
        $this->assertArrayHasKey('sales_by_payment_status', $summary->json('data.charts'));

        $invalidColumn = $params;
        $invalidColumn['sort_by'] = 'pos_name';
        $this->withHeaders($this->headers)
            ->getJson('/api/v1/reports?'.http_build_query($invalidColumn))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sort_by']);

        $directionWithoutColumn = $params;
        unset($directionWithoutColumn['sort_by']);
        $this->withHeaders($this->headers)
            ->getJson('/api/v1/reports?'.http_build_query($directionWithoutColumn))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sort_by']);

        $injectionAttempt = $params;
        $injectionAttempt['sort_by'] = 'invoice_total_amount desc, (select sleep(1))';
        $this->withHeaders($this->headers)
            ->getJson('/api/v1/reports?'.http_build_query($injectionAttempt))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sort_by']);

        $invalidDateRange = $params;
        $invalidDateRange['filters']['from_date'] = '2026-12-04';
        $invalidDateRange['filters']['to_date'] = '2026-12-01';
        $this->withHeaders($this->headers)
            ->getJson('/api/v1/reports?'.http_build_query($invalidDateRange))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['filters.to_date']);
    }

    public function test_every_other_provider_filters_sorts_and_returns_full_summary_metrics_and_charts(): void
    {
        $expenses = $this->withHeaders($this->headers)->getJson(
            '/api/v1/reports?'.http_build_query([
                'report_type' => 'expenses',
                'network_id' => $this->network->network_id,
                'sort_by' => 'expense_total_amount',
                'sort_direction' => 'asc',
            ])
        );
        $expenses->assertOk();
        $this->assertSame(['25.00', '75.00'], array_column($expenses->json('data'), 'expense_total_amount'));
        $expenseSummary = $this->withHeaders($this->headers)->getJson(
            '/api/v1/reports/summary?'.http_build_query([
                'report_type' => 'expenses',
                'network_id' => $this->network->network_id,
            ])
        );
        $expenseSummary->assertOk()
            ->assertJsonPath('data.record_count', 2)
            ->assertJsonPath('data.total_amount', '100.00');
        $this->assertArrayHasKey('expenses_by_day', $expenseSummary->json('data.charts'));

        $networkWallet = $this->withHeaders($this->headers)->getJson(
            '/api/v1/reports?'.http_build_query([
                'report_type' => 'network_wallet_statement',
                'network_id' => $this->network->network_id,
                'filters' => ['status' => 'DEPOSIT'],
                'sort_by' => 'log_amount',
                'sort_direction' => 'asc',
            ])
        );
        $networkWallet->assertOk();
        $this->assertSame(['20.00', '50.00'], array_column($networkWallet->json('data'), 'log_amount'));
        $networkSummary = $this->withHeaders($this->headers)->getJson(
            '/api/v1/reports/summary?'.http_build_query([
                'report_type' => 'network_wallet_statement',
                'network_id' => $this->network->network_id,
                'filters' => ['status' => 'DEPOSIT'],
            ])
        );
        $networkSummary->assertOk()
            ->assertJsonPath('data.record_count', 2)
            ->assertJsonPath('data.deposits', '70.00');
        $this->assertArrayHasKey('wallet_movements', $networkSummary->json('data.charts'));

        $posWallet = $this->withHeaders($this->headers)->getJson(
            '/api/v1/reports?'.http_build_query([
                'report_type' => 'pos_wallet_statement',
                'network_id' => $this->network->network_id,
                'pos_id' => $this->pos->pos_id,
                'filters' => ['status' => 'DEPOSIT'],
                'sort_by' => 'log_amount',
                'sort_direction' => 'asc',
            ])
        );
        $posWallet->assertOk();
        $this->assertSame(['15.00', '45.00'], array_column($posWallet->json('data'), 'log_amount'));
        $posSummary = $this->withHeaders($this->headers)->getJson(
            '/api/v1/reports/summary?'.http_build_query([
                'report_type' => 'pos_wallet_statement',
                'network_id' => $this->network->network_id,
                'pos_id' => $this->pos->pos_id,
                'filters' => ['status' => 'DEPOSIT'],
            ])
        );
        $posSummary->assertOk()
            ->assertJsonPath('data.record_count', 2)
            ->assertJsonPath('data.deposits', '60.00');
        $this->assertArrayHasKey('wallet_movements', $posSummary->json('data.charts'));

        $debtAging = $this->withHeaders($this->headers)->getJson(
            '/api/v1/reports?'.http_build_query([
                'report_type' => 'debt_aging',
                'network_id' => $this->network->network_id,
                'pos_id' => $this->pos->pos_id,
                'filters' => ['status' => 'PARTIALLY_PAID'],
                'sort_by' => 'remaining_amount',
                'sort_direction' => 'asc',
            ])
        );
        $debtAging->assertOk();
        $this->assertSame(['30.00', '60.00'], array_column($debtAging->json('data'), 'remaining_amount'));
        $debtSummary = $this->withHeaders($this->headers)->getJson(
            '/api/v1/reports/summary?'.http_build_query([
                'report_type' => 'debt_aging',
                'network_id' => $this->network->network_id,
                'pos_id' => $this->pos->pos_id,
                'filters' => ['status' => 'PARTIALLY_PAID'],
            ])
        );
        $debtSummary->assertOk()
            ->assertJsonPath('data.record_count', 2)
            ->assertJsonPath('data.total_outstanding', '90.00');
        $this->assertArrayHasKey('debt_aging', $debtSummary->json('data.charts'));

        $requests = $this->withHeaders($this->headers)->getJson(
            '/api/v1/reports?'.http_build_query([
                'report_type' => 'requests',
                'network_id' => $this->network->network_id,
                'pos_id' => $this->pos->pos_id,
                'filters' => ['status' => RequestStatus::PENDING->value],
                'sort_by' => 'request_total_amount',
                'sort_direction' => 'asc',
            ])
        );
        $requests->assertOk();
        $this->assertSame(['85.00', '125.00'], array_column($requests->json('data'), 'request_total_amount'));
        $requestSummary = $this->withHeaders($this->headers)->getJson(
            '/api/v1/reports/summary?'.http_build_query([
                'report_type' => 'requests',
                'network_id' => $this->network->network_id,
                'pos_id' => $this->pos->pos_id,
                'filters' => ['status' => RequestStatus::PENDING->value],
            ])
        );
        $requestSummary->assertOk()
            ->assertJsonPath('data.record_count', 2)
            ->assertJsonPath('data.total_amount', '210.00');
        $this->assertArrayHasKey('requests_by_status', $requestSummary->json('data.charts'));
    }

    public function test_column_sort_constraints_and_tenant_ownership_are_enforced_by_api_routes(): void
    {
        $this->withHeaders($this->headers)->getJson(
            '/api/v1/reports?'.http_build_query([
                'report_type' => 'pos_wallet_statement',
                'network_id' => $this->network->network_id,
            ])
        )->assertForbidden()
            ->assertJsonPath('message', 'يتطلب هذا التقرير تحديد نقطة البيع.');

        $this->withHeaders($this->headers)->getJson(
            '/api/v1/reports?'.http_build_query([
                'report_type' => 'network_wallet_statement',
                'network_id' => $this->network->network_id,
                'pos_id' => $this->pos->pos_id,
            ])
        )->assertForbidden()
            ->assertJsonPath('message', 'هذا التقرير لا يقبل تحديد نقطة بيع.');

        $otherNetwork = Network::query()->create([
            'owner_id' => $this->pos->owner_id,
            'network_name' => 'Another Tenant Network '.uniqid(),
            'network_phone_number' => '76'.random_int(10000000, 99999999),
            'governorate_id' => 1,
            'directorate_id' => 1,
            'status' => NetworkStatus::ACTIVE,
        ]);

        $this->withHeaders($this->headers)->getJson(
            '/api/v1/reports?'.http_build_query([
                'report_type' => 'sales',
                'network_id' => $otherNetwork->network_id,
            ])
        )->assertForbidden();
    }

    public function test_saved_report_preset_can_be_created_listed_updated_and_deleted(): void
    {
        $presentation = [
            'visible_column_ids' => ['invoice_id', 'invoice_total_amount'],
            'sorts' => [
                ['field_id' => 'invoice_total_amount', 'direction' => 'ascending'],
            ],
            'group_by_field_id' => null,
            'language_tag' => 'ar',
            'page_profile_id' => 'a4-portrait',
            'include_metrics' => true,
            'include_charts' => false,
        ];
        $payload = [
            'report_type' => 'sales',
            'network_id' => $this->network->network_id,
            'name' => 'Sales descending by amount',
            'report_schema_version' => 1,
            'criteria' => ['filters' => [
                'from_date' => ['type' => 'date', 'value' => '2026-12-01'],
            ]],
            'presentation' => $presentation,
        ];

        $created = $this->withHeaders($this->headers)
            ->postJson('/api/v1/reports/presets/', $payload);
        $created->assertCreated()->assertJsonPath('success', true);
        $presetId = $created->json('data.id');
        $this->assertIsString($presetId);

        $preset = OperationalReportPreset::query()->where('preset_uuid', $presetId)->firstOrFail();
        $this->assertSame('Sales descending by amount', $preset->name);
        $this->assertSame('invoice_total_amount', $preset->presentation['sorts'][0]['field_id']);

        $listed = $this->withHeaders($this->headers)->getJson(
            '/api/v1/reports/presets/?'.http_build_query([
                'report_type' => 'sales',
                'network_id' => $this->network->network_id,
            ])
        );
        $listed->assertOk()->assertJsonPath('data.0.id', $presetId);

        $payload['name'] = 'Sales by total';
        $updated = $this->withHeaders($this->headers)
            ->putJson('/api/v1/reports/presets/'.$presetId, $payload);
        $updated->assertOk()->assertJsonPath('data.name', 'Sales by total');

        $this->withHeaders($this->headers)->deleteJson(
            '/api/v1/reports/presets/'.$presetId.'?'.http_build_query([
                'report_type' => 'sales',
                'network_id' => $this->network->network_id,
            ])
        )->assertOk();

        $this->assertDatabaseMissing('operational_report_presets', [
            'preset_uuid' => $presetId,
        ]);
    }

    public function test_csv_export_uses_the_same_allowlisted_sort_and_exposes_a_downloadable_artifact(): void
    {
        Storage::fake('protected');
        config(['queue.default' => 'sync']);

        $create = $this->withHeaders($this->headers)->postJson('/api/v1/reports/exports/', [
            'report_type' => 'sales',
            'network_id' => $this->network->network_id,
            'pos_id' => $this->pos->pos_id,
            'filters' => ['sale_type' => SaleType::CASH->value],
            'sort_by' => 'invoice_total_amount',
            'sort_direction' => 'asc',
        ]);
        $create->assertStatus(202)->assertJsonPath('success', true);

        $exportId = $create->json('data.export_id');
        $this->assertIsString($exportId);

        $export = OperationalReportExport::query()
            ->where('export_uuid', $exportId)
            ->firstOrFail()
            ->fresh();

        $this->assertSame('READY', $export->status->value);
        $this->assertSame(3, $export->record_count);
        $this->assertNotNull($export->artifact_path);
        Storage::disk('protected')->assertExists($export->artifact_path);

        $csv = Storage::disk('protected')->get($export->artifact_path);
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        $lines = preg_split('/\r\n|\n|\r/', trim($csv));
        $headers = str_getcsv(array_shift($lines));
        $invoiceIdIndex = array_search('رقم الفاتورة', $headers, true);
        $this->assertNotFalse($invoiceIdIndex);

        $actualIds = array_map(
            static fn (string $line): int => (int) str_getcsv($line)[$invoiceIdIndex],
            $lines
        );
        $expectedIds = SaleInvoice::query()
            ->where('network_id', $this->network->network_id)
            ->where('sale_type', SaleType::CASH->value)
            ->orderBy('invoice_total_amount')
            ->orderBy('invoice_id')
            ->pluck('invoice_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
        $this->assertSame($expectedIds, $actualIds);
        $this->assertSame(
            hash('sha256', Storage::disk('protected')->get($export->artifact_path)),
            $export->artifact_sha256
        );

        $status = $this->withHeaders($this->headers)
            ->getJson('/api/v1/reports/exports/'.$exportId);
        $status->assertOk()
            ->assertJsonPath('data.status', 'READY')
            ->assertJsonPath('data.record_count', 3);
        $this->assertNotNull($status->json('data.download_url'));

        $download = $this->withHeaders($this->headers)
            ->get('/api/v1/reports/exports/'.$exportId.'/download');
        $download->assertOk();
        $this->assertStringContainsString('text/csv', (string) $download->headers->get('Content-Type'));

        $invalidSort = $this->withHeaders($this->headers)->postJson('/api/v1/reports/exports/', [
            'report_type' => 'sales',
            'network_id' => $this->network->network_id,
            'filters' => [],
            'sort_by' => 'pos_name',
            'sort_direction' => 'asc',
        ]);
        $invalidSort->assertUnprocessable()->assertJsonValidationErrors(['sort_by']);
    }

    private function createInvoice(
        string $total,
        string $paid,
        string $remaining,
        InvoicePaymentStatus $paymentStatus,
        SaleType $saleType,
        string $date
    ): SaleInvoice {
        return SaleInvoice::query()->create([
            'network_id' => $this->network->network_id,
            'pos_id' => $this->pos->pos_id,
            'sale_type' => $saleType,
            'invoice_total_amount' => $total,
            'paid_amount' => $paid,
            'remaining_amount' => $remaining,
            'payment_status' => $paymentStatus,
            'invoice_date' => Carbon::parse($date.' 12:00:00', 'Asia/Aden'),
            'created_by' => $this->owner->user_id,
        ]);
    }

    private function createRequest(string $total, string $date, string $note): SupplyRequest
    {
        return SupplyRequest::query()->create([
            'network_id' => $this->network->network_id,
            'pos_id' => $this->pos->pos_id,
            'sale_type' => SaleType::CASH,
            'request_total_amount' => $total,
            'request_date' => Carbon::parse($date.' 12:00:00', 'Asia/Aden'),
            'status' => RequestStatus::PENDING,
            'created_by' => $this->owner->user_id,
            'request_note' => $note,
        ]);
    }
}
