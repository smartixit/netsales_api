<?php

namespace Tests\Feature;

use App\Enums\NetworkStatus;
use App\Enums\RoleKey;
use App\Enums\RoleScope;
use App\Enums\UserStatus;
use App\Models\Network;
use App\Models\NetworkUser;
use App\Models\NetworkWallet;
use App\Models\NetworkWalletLog;
use App\Models\Role;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SecurityFinancialReplayTest extends TestCase
{
    use DatabaseTransactions;

    public function test_replaying_completed_network_wallet_deposit_does_not_duplicate_balance_or_ledger_entry(): void
    {
        $owner = $this->createUserWithScope(RoleScope::NETWORK, [
            'role_id' => null,
            'user_full_name' => 'Financial Replay Network Owner',
            'user_phone_number' => '77'.random_int(1000000, 9999999),
            'user_password' => bcrypt('Secret@123'),
            'status' => UserStatus::ACTIVE,
        ]);

        $ownerRole = Role::query()
            ->where('role_key', RoleKey::NETWORK_OWNER->value)
            ->where('scope', RoleScope::NETWORK->value)
            ->where('status', true)
            ->firstOrFail();

        $network = Network::query()->create([
            'owner_id' => $owner->user_id,
            'network_name' => 'Replay Test Network '.bin2hex(random_bytes(4)),
            'network_phone_number' => $owner->user_phone_number,
            'governorate_id' => 1,
            'directorate_id' => 1,
            'status' => NetworkStatus::ACTIVE,
        ]);

        NetworkUser::query()->create([
            'network_id' => $network->network_id,
            'user_id' => $owner->user_id,
            'role_id' => $ownerRole->role_id,
            'status' => 'ACTIVE',
            'last_event_seq' => 1,
        ]);

        $wallet = NetworkWallet::query()->create([
            'network_id' => $network->network_id,
            'wallet_balance' => 1000.00,
            'status' => true,
        ]);

        $auth = $this->createAuthenticatedSession($owner);
        $idempotencyKey = 'financial-replay-'.bin2hex(random_bytes(12));
        $headers = array_merge($auth['headers'], [
            'X-Idempotency-Key' => $idempotencyKey,
        ]);

        $initialLogCount = NetworkWalletLog::query()
            ->where('wallet_id', $wallet->wallet_id)
            ->count();

        $payload = [
            'amount' => 125.00,
            'statement' => 'Security verification replay test',
        ];

        $firstResponse = $this->withHeaders($headers)
            ->postJson('/api/v1/network-wallets/'.$wallet->wallet_id.'/deposit', $payload);

        $firstResponse->assertOk();
        $this->assertSame('1125.00', (string) $wallet->fresh()->wallet_balance);
        $this->assertSame(
            $initialLogCount + 1,
            NetworkWalletLog::query()->where('wallet_id', $wallet->wallet_id)->count()
        );

        $secondResponse = $this->withHeaders($headers)
            ->postJson('/api/v1/network-wallets/'.$wallet->wallet_id.'/deposit', $payload);

        $secondResponse->assertOk()
            ->assertHeader('X-Idempotency-Hit', 'true');

        $this->assertSame(
            '1125.00',
            (string) $wallet->fresh()->wallet_balance,
            'A completed replay must not apply the deposit twice.'
        );
        $this->assertSame(
            $initialLogCount + 1,
            NetworkWalletLog::query()->where('wallet_id', $wallet->wallet_id)->count(),
            'A completed replay must not append a second financial ledger entry.'
        );
    }
}
