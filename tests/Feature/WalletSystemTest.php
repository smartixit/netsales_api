<?php

namespace Tests\Feature;

use App\Enums\NetworkStatus;
use App\Enums\PosStatus;
use App\Enums\RoleScope;
use App\Enums\UserStatus;
use App\Enums\WalletOperationType;
use App\Jobs\SendSmsNotificationJob;
use App\Models\Network;
use App\Models\NetworkPos;
use App\Models\NetworkWallet;
use App\Models\Pos;
use App\Models\PosWallet;
use App\Models\User;
use App\Models\UserDevice;
use App\Models\UserSession;
use App\Repositories\NetworkWalletLogRepository;
use App\Repositories\PosWalletLogRepository;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WalletSystemTest extends TestCase
{
    use DatabaseTransactions;

    protected User $user;

    protected UserSession $session;

    protected Network $network;

    protected Pos $pos;

    protected array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = uniqid();
        $this->user = $this->createUserWithScope(RoleScope::NETWORK, [
            'role_id' => null,
            'user_full_name' => 'Wallet Network Owner '.$suffix,
            'user_phone_number' => '77'.random_int(10000000, 99999999),
            'user_password' => bcrypt('password'),
            'status' => UserStatus::ACTIVE,
        ]);

        $deviceUuid = 'TEST-DEVICE-WALLET-'.uniqid();
        UserDevice::create([
            'user_id' => $this->user->user_id,
            'device_uuid' => $deviceUuid,
            'device_name' => 'PHPUnit Wallet Device',
            'device_type' => 'ANDROID',
            'status' => 'ACTIVE',
            'is_primary' => true,
        ]);

        $this->session = UserSession::create([
            'user_id' => $this->user->user_id,
            'device_uuid' => $deviceUuid,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'logged_at' => Carbon::now('Asia/Aden'),
            'last_activity_at' => Carbon::now('Asia/Aden'),
            'expires_at' => Carbon::now('Asia/Aden')->addHours(24),
        ]);

        $this->headers = [
            'X-Session-Id' => (string) $this->session->session_id,
            'X-Device-Uuid' => $deviceUuid,
            'X-Bypass-Encryption' => 'true',
        ];

        $posUser = $this->createUserWithScope(RoleScope::POS, [
            'role_id' => null,
            'user_full_name' => 'POS Agent '.$suffix,
            'user_phone_number' => '73'.rand(1000000, 9999999),
            'user_password' => bcrypt('password'),
            'status' => UserStatus::ACTIVE,
        ]);

        $this->network = Network::create([
            'owner_id' => $this->user->user_id,
            'network_name' => 'Net '.$suffix,
            'network_phone_number' => $this->user->user_phone_number,
            'governorate_id' => 1,
            'directorate_id' => 1,
            'status' => NetworkStatus::ACTIVE,
        ]);

        $this->pos = Pos::create([
            'owner_id' => $posUser->user_id,
            'pos_name' => 'POS '.$suffix,
            'pos_phone_number' => $posUser->user_phone_number,
            'governorate_id' => 1,
            'directorate_id' => 1,
            'status' => PosStatus::ACTIVE,
        ]);

        NetworkPos::create([
            'network_id' => $this->network->network_id,
            'pos_id' => $this->pos->pos_id,
            'is_active' => true,
        ]);
    }

    public function test_network_owner_cannot_create_or_fund_the_platform_managed_network_wallet(): void
    {
        $response = $this->withHeaders($this->headers)
            ->postJson('/api/v1/network-wallets', [
                'network_id' => $this->network->network_id,
                'wallet_balance' => 50000.00,
                'status' => true,
            ]);

        $response->assertForbidden();
        $this->assertDatabaseMissing('network_wallets', [
            'network_id' => $this->network->network_id,
        ]);
    }

    public function test_can_perform_atomic_transfer_between_network_and_pos_wallets(): void
    {
        // 1. Create network wallet with 100,000 balance
        $netWallet = NetworkWallet::create([
            'network_id' => $this->network->network_id,
            'wallet_balance' => 100000.00,
            'status' => true,
        ]);

        // 2. Create POS wallet with 0 balance
        $posWallet = PosWallet::create([
            'network_id' => $this->network->network_id,
            'pos_id' => $this->pos->pos_id,
            'wallet_balance' => 0.00,
            'status' => true,
        ]);

        // 3. Transfer 30,000 from Network to POS
        $transferResponse = $this->withHeaders($this->headers)
            ->postJson('/api/v1/pos-wallets/transfer-from-network', [
                'network_id' => $this->network->network_id,
                'pos_id' => $this->pos->pos_id,
                'amount' => 30000.00,
                'statement' => 'تغذية رصيد للوكيل',
            ]);

        $transferResponse->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.network_wallet.wallet_balance', 70000)
            ->assertJsonPath('data.pos_wallet.wallet_balance', 30000)
            ->assertJsonPath('data.network_log.origin_type', 'TRANSFER')
            ->assertJsonPath('data.pos_log.origin_type', 'TRANSFER');

        $transferId = $transferResponse->json('data.network_log.transfer_id');
        $this->assertNotNull($transferId);
        $this->assertSame($transferId, $transferResponse->json('data.pos_log.transfer_id'));

        $networkLedger = $this->withHeaders($this->headers)
            ->getJson("/api/v1/network-wallets/{$netWallet->wallet_id}/logs");
        $networkLedger->assertOk()
            ->assertJsonPath('data.0.origin_type', 'TRANSFER')
            ->assertJsonPath('data.0.transfer.transfer_id', $transferId)
            ->assertJsonPath('data.0.transfer.direction', 'NET_TO_POS')
            ->assertJsonPath('data.0.transfer.network_name', $this->network->network_name)
            ->assertJsonPath('data.0.transfer.pos_name', $this->pos->pos_name);

        $posLedger = $this->withHeaders($this->headers)
            ->getJson("/api/v1/pos-wallets/{$posWallet->wallet_id}/logs");
        $posLedger->assertOk()
            ->assertJsonPath('data.0.origin_type', 'TRANSFER')
            ->assertJsonPath('data.0.transfer.transfer_id', $transferId)
            ->assertJsonPath('data.0.transfer.direction', 'NET_TO_POS')
            ->assertJsonPath('data.0.transfer.network_name', $this->network->network_name)
            ->assertJsonPath('data.0.transfer.pos_name', $this->pos->pos_name);

        // 4. Refund / Transfer 10,000 from POS back to Network
        $refundResponse = $this->withHeaders($this->headers)
            ->postJson('/api/v1/pos-wallets/transfer-to-network', [
                'network_id' => $this->network->network_id,
                'pos_id' => $this->pos->pos_id,
                'amount' => 10000.00,
                'statement' => 'استرجاع فائض الرصيد',
            ]);

        $refundResponse->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.pos_wallet.wallet_balance', 20000)
            ->assertJsonPath('data.network_wallet.wallet_balance', 80000);

        $refundTransferId = $refundResponse->json('data.pos_log.transfer_id');
        $this->assertNotNull($refundTransferId);
        $this->assertSame($refundTransferId, $refundResponse->json('data.network_log.transfer_id'));
    }

    public function test_sms_notification_is_sent_with_exact_templates_on_deposit_and_withdrawal(): void
    {
        Queue::fake([SendSmsNotificationJob::class]);

        $posWallet = PosWallet::create([
            'network_id' => $this->network->network_id,
            'pos_id' => $this->pos->pos_id,
            'wallet_balance' => 2000.00,
            'status' => true,
        ]);

        // 1. Deposit 1,000 -> balance becomes 3,000
        $depositResponse = $this->withHeaders($this->headers)
            ->postJson("/api/v1/pos-wallets/{$posWallet->wallet_id}/deposit", [
                'amount' => 1000.00,
                'statement' => 'إيداع نقدي',
            ]);

        $depositResponse->assertStatus(200);

        // Credit SMS template:
        // نقطة {اسم_النقطة} - شبكة {اسم_الشبكة}: لكم سند قبض بمبلغ 1,000.00YER رصيدكم 3,000.00YER
        $expectedReceiptMsg = "{$this->pos->pos_name} - {$this->network->network_name}: لكم سند قبض بمبلغ 1,000.00YER رصيدكم 3,000.00YER";

        Queue::assertPushed(SendSmsNotificationJob::class, function ($job) use ($expectedReceiptMsg) {
            return $job->phoneNumbers === $this->pos->pos_phone_number && $job->message === $expectedReceiptMsg;
        });

        // 2. Withdraw 1,000 -> balance becomes 2,000
        $withdrawResponse = $this->withHeaders($this->headers)
            ->postJson("/api/v1/pos-wallets/{$posWallet->wallet_id}/withdraw", [
                'amount' => 1000.00,
                'statement' => 'سحب نقدي',
            ]);

        $withdrawResponse->assertStatus(200);

        // Debit SMS template:
        // نقطة {اسم_النقطة} - شبكة {اسم_الشبكة}: عليكم سند دفع بمبلغ 1,000.00YER رصيدكم 2,000.00YER
        $expectedPaymentMsg = "{$this->pos->pos_name} - {$this->network->network_name}: عليكم سند صرف بمبلغ 1,000.00YER رصيدكم 2,000.00YER";

        Queue::assertPushed(SendSmsNotificationJob::class, function ($job) use ($expectedPaymentMsg) {
            return $job->phoneNumbers === $this->pos->pos_phone_number && $job->message === $expectedPaymentMsg;
        });
    }

    public function test_wallet_ledger_search_matches_statement_log_id_and_creator_for_both_wallet_types(): void
    {
        $posWallet = PosWallet::create([
            'network_id' => $this->network->network_id,
            'pos_id' => $this->pos->pos_id,
            'wallet_balance' => 2000.00,
            'status' => true,
        ]);

        $statement = 'Ledger Search Marker '.uniqid();
        $depositResponse = $this->withHeaders($this->headers)
            ->postJson("/api/v1/pos-wallets/{$posWallet->wallet_id}/deposit", [
                'amount' => 250.00,
                'statement' => $statement,
            ]);

        $depositResponse->assertOk()
            ->assertJsonPath('data.log.transfer_id', null)
            ->assertJsonPath('data.log.origin_type', 'MANUAL');
        $posLogId = (int) $depositResponse->json('data.log.log_id');

        foreach ([$statement, (string) $posLogId, $this->user->user_full_name] as $search) {
            $response = $this->withHeaders($this->headers)
                ->getJson("/api/v1/pos-wallets/{$posWallet->wallet_id}/logs?".http_build_query([
                    'search' => $search,
                    'per_page' => 15,
                ]));

            $response->assertOk()
                ->assertJsonPath('data.0.log_id', $posLogId)
                ->assertJsonPath('data.0.transfer_id', null)
                ->assertJsonPath('data.0.origin_type', 'MANUAL')
                ->assertJsonPath('data.0.created_by_user.user_full_name', $this->user->user_full_name);
        }

        $networkWallet = NetworkWallet::create([
            'network_id' => $this->network->network_id,
            'wallet_balance' => 2500.00,
            'currency_code' => 'YER',
            'status' => true,
        ]);
        $networkStatement = 'Treasury Search Marker '.uniqid();
        $networkLog = app(NetworkWalletLogRepository::class)->createLog(
            $networkWallet->wallet_id,
            WalletOperationType::DEPOSIT,
            350.00,
            $networkStatement,
            $this->user->user_id,
            originType: 'MANUAL'
        );

        foreach ([$networkStatement, (string) $networkLog->log_id, $this->user->user_full_name] as $search) {
            $response = $this->withHeaders($this->headers)
                ->getJson("/api/v1/network-wallets/{$networkWallet->wallet_id}/logs?".http_build_query([
                    'search' => $search,
                    'per_page' => 15,
                ]));

            $response->assertOk()
                ->assertJsonPath('data.0.log_id', $networkLog->log_id)
                ->assertJsonPath('data.0.transfer_id', null)
                ->assertJsonPath('data.0.origin_type', 'MANUAL')
                ->assertJsonPath('data.0.created_by_user.user_full_name', $this->user->user_full_name);
        }
    }

    public function test_wallet_ledger_resources_expose_linked_expense_and_invoice_sources(): void
    {
        $networkWallet = NetworkWallet::create([
            'network_id' => $this->network->network_id,
            'wallet_balance' => 2500.00,
            'currency_code' => 'YER',
            'status' => true,
        ]);
        $posWallet = PosWallet::create([
            'network_id' => $this->network->network_id,
            'pos_id' => $this->pos->pos_id,
            'wallet_balance' => 1200.00,
            'currency_code' => 'YER',
            'status' => true,
        ]);

        app(NetworkWalletLogRepository::class)->createLog(
            $networkWallet->wallet_id,
            WalletOperationType::WITHDRAW,
            125.00,
            'صرف مصروف تشغيلي',
            $this->user->user_id,
            originType: 'EXPENSE',
            sourceType: 'EXPENSE',
            sourceId: 321,
            sourceUuid: 'EXP-TEST-321'
        );

        app(PosWalletLogRepository::class)->createLog(
            $posWallet->wallet_id,
            WalletOperationType::WITHDRAW,
            75.00,
            'استحقاق فاتورة مبيعات',
            $this->user->user_id,
            originType: 'SALES_INVOICE',
            sourceType: 'SALES_INVOICE',
            sourceId: 654,
            sourceUuid: 'INV-TEST-654'
        );

        $networkResponse = $this->withHeaders($this->headers)
            ->getJson("/api/v1/network-wallets/{$networkWallet->wallet_id}/logs");
        $networkResponse->assertOk()
            ->assertJsonPath('data.0.origin_type', 'EXPENSE')
            ->assertJsonPath('data.0.source.type', 'EXPENSE')
            ->assertJsonPath('data.0.source.id', 321)
            ->assertJsonPath('data.0.source.uuid', 'EXP-TEST-321');

        $posResponse = $this->withHeaders($this->headers)
            ->getJson("/api/v1/pos-wallets/{$posWallet->wallet_id}/logs");
        $posResponse->assertOk()
            ->assertJsonPath('data.0.origin_type', 'SALES_INVOICE')
            ->assertJsonPath('data.0.source.type', 'SALES_INVOICE')
            ->assertJsonPath('data.0.source.id', 654)
            ->assertJsonPath('data.0.source.uuid', 'INV-TEST-654');
    }

}