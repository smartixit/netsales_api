<?php

namespace Tests\Feature;

use App\Enums\PosStatus;
use App\Enums\RoleKey;
use App\Enums\RoleScope;
use App\Enums\UserStatus;
use App\Models\Directorate;
use App\Models\Governorate;
use App\Models\Pos;
use App\Models\PosUser;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SecurityTenantIsolationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_changing_pos_id_cannot_read_another_tenants_pos(): void
    {
        $attacker = $this->createUserWithScope(RoleScope::NETWORK, [
            'role_id' => null,
            'user_full_name' => 'POS Isolation Attacker',
            'user_phone_number' => '77'.random_int(1000000, 9999999),
            'user_password' => bcrypt('Secret@123'),
            'status' => UserStatus::ACTIVE,
        ]);

        $victim = $this->createUserWithScope(RoleScope::NETWORK, [
            'role_id' => null,
            'user_full_name' => 'POS Isolation Victim',
            'user_phone_number' => '78'.random_int(1000000, 9999999),
            'user_password' => bcrypt('Secret@123'),
            'status' => UserStatus::ACTIVE,
        ]);

        $governorate = Governorate::first()
            ?? Governorate::create(['governorate_name' => 'Security Isolation Governorate']);
        $directorate = Directorate::where('governorate_id', $governorate->governorate_id)->first()
            ?? Directorate::create([
                'governorate_id' => $governorate->governorate_id,
                'directorate_name' => 'Security Isolation Directorate',
            ]);

        $posAgentRole = Role::query()
            ->where('role_key', RoleKey::POS_AGENT->value)
            ->where('scope', RoleScope::POS->value)
            ->where('status', true)
            ->firstOrFail();

        $attackerPos = Pos::query()->create([
            'owner_id' => $attacker->user_id,
            'pos_name' => 'Attacker Owned POS '.bin2hex(random_bytes(4)),
            'pos_phone_number' => $attacker->user_phone_number,
            'governorate_id' => $governorate->governorate_id,
            'directorate_id' => $directorate->directorate_id,
            'status' => PosStatus::ACTIVE,
        ]);

        PosUser::query()->create([
            'pos_id' => $attackerPos->pos_id,
            'user_id' => $attacker->user_id,
            'role_id' => $posAgentRole->role_id,
            'status' => 'ACTIVE',
            'last_event_seq' => 1,
        ]);

        $victimPos = Pos::query()->create([
            'owner_id' => $victim->user_id,
            'pos_name' => 'Victim Confidential POS '.bin2hex(random_bytes(4)),
            'pos_phone_number' => $victim->user_phone_number,
            'governorate_id' => $governorate->governorate_id,
            'directorate_id' => $directorate->directorate_id,
            'status' => PosStatus::ACTIVE,
        ]);

        $victimPosSnapshot = DB::table('pos')->where('pos_id', $victimPos->pos_id)->first();
        $auth = $this->createAuthenticatedSession($attacker);

        $response = $this->withHeaders($auth['headers'])
            ->getJson('/api/v1/pos/'.$victimPos->pos_id);

        $response->assertForbidden();
        $this->assertStringNotContainsString(
            $victimPos->pos_name,
            $response->getContent()
        );
        $this->assertEquals(
            $victimPosSnapshot,
            DB::table('pos')->where('pos_id', $victimPos->pos_id)->first(),
            'A denied cross-tenant read must not mutate the victim POS record.'
        );
    }
}
