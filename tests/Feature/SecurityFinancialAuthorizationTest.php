<?php

namespace Tests\Feature;

use App\Enums\NetworkStatus;
use App\Enums\RoleKey;
use App\Enums\RoleScope;
use App\Enums\UserStatus;
use App\Models\Directorate;
use App\Models\Expense;
use App\Models\Governorate;
use App\Models\Network;
use App\Models\NetworkUser;
use App\Models\NetworkWallet;
use App\Models\NetworkWalletLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SecurityFinancialAuthorizationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_user_without_network_permission_cannot_create_expense_or_change_financial_state(): void
    {
        $attacker = $this->createUserWithScope(RoleScope::NETWORK, [
            'role_id' => null,
            'user_full_name' => 'Unauthorized Expense Actor',
            'user_phone_number' => '77'.random_int(1000000, 9999999),
            'user_password' => bcrypt('Secret@123'),
            'status' => UserStatus::ACTIVE,
        ]);

        $networkOwner = $this->createUserWithScope(RoleScope::NETWORK, [
            'role_id' => null,
            'user_full_name' => 'Expense Network Owner',
            'user_phone_number' => '78'.random_int(1000000, 9999999),
            'user_password' => bcrypt('Secret@123'),
            'status' => UserStatus::ACTIVE,
        ]);

        $governorate = Governorate::first()
            ?? Governorate::create(['governorate_name' => 'Security Finance Governorate']);
        $directorate = Directorate::where('governorate_id', $governorate->governorate_id)->first()
            ?? Directorate::create([
                'governorate_id' => $governorate->governorate_id,
                'directorate_name' => 'Security Finance Directorate',
            ]);

        $network = Network::query()->create([
            'owner_id' => $networkOwner->user_id,
            'network_name' => 'Victim Financial Network '.bin2hex(random_bytes(4)),
            'network_phone_number' => $networkOwner->user_phone_number,
            'governorate_id' => $governorate->governorate_id,
            'directorate_id' => $directorate->directorate_id,
            'status' => NetworkStatus::ACTIVE,
        ]);

        $wallet = NetworkWallet::query()->create([
            'network_id' => $network->network_id,
            'wallet_balance' => 50000.00,
            'status' => true,
        ]);

        $walletBalanceBefore = (string) $wallet->wallet_balance;
        $walletLogsBefore = NetworkWalletLog::query()
            ->where('wallet_id', $wallet->wallet_id)
            ->count();
        $expensesBefore = Expense::query()->count();
        $auth = $this->createAuthenticatedSession($attacker);

        $response = $this->withHeaders($auth['headers'])
            ->postJson('/api/v1/expenses', [
                'network_id' => $network->network_id,
                'items' => [
                    ['item_statement' => 'Unauthorized expense attempt', 'item_amount' => 12000.00],
                ],
            ]);

        $response->assertForbidden();

        $this->assertSame($expensesBefore, Expense::query()->count());
        $this->assertSame(
            $walletBalanceBefore,
            (string) $wallet->fresh()->wallet_balance,
            'Unauthorized expense creation must not debit the network wallet.'
        );
        $this->assertSame(
            $walletLogsBefore,
            NetworkWalletLog::query()->where('wallet_id', $wallet->wallet_id)->count(),
            'Unauthorized expense creation must not append a wallet ledger entry.'
        );
        $this->assertDatabaseMissing('expenses', [
            'network_id' => $network->network_id,
            'created_by' => $attacker->user_id,
        ]);
    }

    public function test_network_owner_cannot_deposit_into_platform_treasury_wallet(): void
    {
        $networkOwnerRole = Role::query()
            ->where('role_key', RoleKey::NETWORK_OWNER->value)
            ->where('scope', RoleScope::NETWORK->value)
            ->where('status', true)
            ->firstOrFail();

        $networkOwner = $this->createUserWithScope(RoleScope::NETWORK, [
            'role_id' => null,
            'user_full_name' => 'Unauthorized Treasury Depositor',
            'user_phone_number' => '79'.random_int(1000000, 9999999),
            'user_password' => bcrypt('Secret@123'),
            'status' => UserStatus::ACTIVE,
        ]);

        $governorate = Governorate::first()
            ?? Governorate::create(['governorate_name' => 'Security Treasury Governorate']);
        $directorate = Directorate::where('governorate_id', $governorate->governorate_id)->first()
            ?? Directorate::create([
                'governorate_id' => $governorate->governorate_id,
                'directorate_name' => 'Security Treasury Directorate',
            ]);

        $network = Network::query()->create([
            'owner_id' => $networkOwner->user_id,
            'network_name' => 'Treasury Permission Network '.bin2hex(random_bytes(4)),
            'network_phone_number' => $networkOwner->user_phone_number,
            'governorate_id' => $governorate->governorate_id,
            'directorate_id' => $directorate->directorate_id,
            'status' => NetworkStatus::ACTIVE,
        ]);

        NetworkUser::query()->create([
            'network_id' => $network->network_id,
            'user_id' => $networkOwner->user_id,
            'role_id' => $networkOwnerRole->role_id,
            'status' => 'ACTIVE',
            'last_event_seq' => 1,
        ]);

        $wallet = NetworkWallet::query()->create([
            'network_id' => $network->network_id,
            'wallet_balance' => 50000.00,
            'status' => true,
        ]);

        $balanceBefore = (string) $wallet->wallet_balance;
        $logsBefore = NetworkWalletLog::query()
            ->where('wallet_id', $wallet->wallet_id)
            ->count();
        $auth = $this->createAuthenticatedSession($networkOwner);

        $response = $this->withHeaders($auth['headers'])
            ->postJson('/api/v1/network-wallets/'.$wallet->wallet_id.'/deposit', [
                'amount' => 1200.00,
                'statement' => 'Unauthorized network owner treasury deposit attempt',
            ]);

        $response->assertForbidden();
        $this->assertSame($balanceBefore, (string) $wallet->fresh()->wallet_balance);
        $this->assertSame(
            $logsBefore,
            NetworkWalletLog::query()->where('wallet_id', $wallet->wallet_id)->count(),
            'An unauthorized network owner must not create a treasury ledger entry.'
        );
    }
}
