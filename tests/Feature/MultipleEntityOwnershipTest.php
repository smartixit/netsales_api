<?php

namespace Tests\Feature;

use App\Enums\DeviceType;
use App\Enums\NetworkStatus;
use App\Enums\PosStatus;
use App\Enums\RoleKey;
use App\Enums\RoleScope;
use App\Enums\UserDeviceStatus;
use App\Enums\UserStatus;
use App\Models\Directorate;
use App\Models\Governorate;
use App\Models\Network;
use App\Models\NetworkUser;
use App\Models\Pos;
use App\Models\PosUser;
use App\Models\Role;
use App\Models\User;
use App\Models\UserDevice;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class MultipleEntityOwnershipTest extends TestCase
{
    use DatabaseTransactions;

    public function test_authenticated_owner_can_add_network_and_pos_with_the_existing_account(): void
    {
        $phone = '77'.random_int(1000000, 9999999);
        $user = $this->createUserWithScope(RoleScope::NETWORK, [
            'role_id' => null,
            'user_full_name' => 'Multi Entity Owner',
            'user_phone_number' => $phone,
            'user_password' => bcrypt('Secret@123'),
            'status' => UserStatus::ACTIVE,
        ]);

        $governorate = Governorate::first()
            ?? Governorate::create(['governorate_name' => 'Multi Entity Governorate']);
        $directorate = Directorate::where('governorate_id', $governorate->governorate_id)->first()
            ?? Directorate::create([
                'governorate_id' => $governorate->governorate_id,
                'directorate_name' => 'Multi Entity Directorate',
            ]);

        $networkOwnerRole = Role::query()
            ->where('role_key', RoleKey::NETWORK_OWNER->value)
            ->where('scope', RoleScope::NETWORK->value)
            ->where('status', true)
            ->firstOrFail();
        $posAgentRole = Role::query()
            ->where('role_key', RoleKey::POS_AGENT->value)
            ->where('scope', RoleScope::POS->value)
            ->where('status', true)
            ->firstOrFail();

        $existingNetwork = Network::query()->create([
            'owner_id' => $user->user_id,
            'network_name' => 'Existing Network '.bin2hex(random_bytes(4)),
            'network_phone_number' => $phone,
            'governorate_id' => $governorate->governorate_id,
            'directorate_id' => $directorate->directorate_id,
            'status' => NetworkStatus::ACTIVE,
        ]);
        NetworkUser::query()->create([
            'network_id' => $existingNetwork->network_id,
            'user_id' => $user->user_id,
            'role_id' => $networkOwnerRole->role_id,
            'status' => 'ACTIVE',
            'last_event_seq' => 1,
        ]);

        $existingPos = Pos::query()->create([
            'owner_id' => $user->user_id,
            'pos_name' => 'Existing POS '.bin2hex(random_bytes(4)),
            'pos_phone_number' => $phone,
            'governorate_id' => $governorate->governorate_id,
            'directorate_id' => $directorate->directorate_id,
            'status' => PosStatus::ACTIVE,
        ]);
        PosUser::query()->create([
            'pos_id' => $existingPos->pos_id,
            'user_id' => $user->user_id,
            'role_id' => $posAgentRole->role_id,
            'status' => 'ACTIVE',
            'last_event_seq' => 1,
        ]);

        $usersBefore = User::query()->count();
        $auth = $this->createAuthenticatedSession($user);

        $networkName = 'Additional Network '.bin2hex(random_bytes(4));
        $networkResponse = $this->withHeaders($auth['headers'])
            ->postJson('/api/v1/networks', [
                'network_name' => $networkName,
                'governorate_id' => $governorate->governorate_id,
                'directorate_id' => $directorate->directorate_id,
            ]);

        $networkResponse->assertCreated();
        $newNetwork = Network::query()->where('network_name', $networkName)->firstOrFail();

        $this->assertSame($user->user_id, (int) $newNetwork->owner_id);
        $this->assertSame(NetworkStatus::PENDING, $newNetwork->status);
        $this->assertDatabaseHas('network_users', [
            'network_id' => $newNetwork->network_id,
            'user_id' => $user->user_id,
            'role_id' => $networkOwnerRole->role_id,
            'status' => 'ACTIVE',
        ]);

        $posName = 'Additional POS '.bin2hex(random_bytes(4));
        $posResponse = $this->withHeaders($auth['headers'])
            ->postJson('/api/v1/pos', [
                'pos_name' => $posName,
                'governorate_id' => $governorate->governorate_id,
                'directorate_id' => $directorate->directorate_id,
            ]);

        $posResponse->assertCreated();
        $newPos = Pos::query()->where('pos_name', $posName)->firstOrFail();

        $this->assertSame($user->user_id, (int) $newPos->owner_id);
        $this->assertSame(PosStatus::PENDING, $newPos->status);
        $this->assertSame($phone, $newPos->pos_phone_number);
        $this->assertDatabaseHas('pos_users', [
            'pos_id' => $newPos->pos_id,
            'user_id' => $user->user_id,
            'role_id' => $posAgentRole->role_id,
            'status' => 'ACTIVE',
        ]);

        $this->assertSame($usersBefore, User::query()->count());
        $this->assertSame(
            1,
            User::query()->where('user_phone_number', $phone)->count()
        );
        $this->assertSame(
            2,
            Pos::query()->where('owner_id', $user->user_id)->count()
        );
        $this->assertSame(
            2,
            Network::query()->where('owner_id', $user->user_id)->count()
        );

        $workspaceRoles = $user->fresh()->getWorkspaceRoles();
        $this->assertCount(2, array_filter(
            $workspaceRoles,
            static fn (array $membership): bool => $membership['scope'] === 'NETWORK'
        ));
        $this->assertCount(2, array_filter(
            $workspaceRoles,
            static fn (array $membership): bool => $membership['scope'] === 'POS'
        ));

        // An additional POS remains pending without disabling login to the
        // already-approved account and its existing workspaces.
        $deviceUuid = 'MULTI-ENTITY-LOGIN-'.bin2hex(random_bytes(6));
        UserDevice::query()->create([
            'user_id' => $user->user_id,
            'device_uuid' => $deviceUuid,
            'device_name' => 'Multi Entity Test Device',
            'device_type' => DeviceType::ANDROID,
            'fcm_token' => 'multi-entity-login-fcm',
            'is_primary' => true,
            'status' => UserDeviceStatus::ACTIVE,
        ]);

        $loginResponse = $this->postJson('/api/v1/auth/login', [
            'user_phone_number' => $phone,
            'user_password' => 'Secret@123',
            'device_uuid' => $deviceUuid,
            'fcm_token' => 'multi-entity-login-fcm',
        ], [
            'X-Bypass-Encryption' => 'true',
        ]);

        $loginResponse->assertOk()
            ->assertJsonPath('data.require_2fa', false);
        $this->assertNotEmpty($loginResponse->json('data.session_id'));
        $this->assertCount(4, $loginResponse->json('data.workspace_roles'));
    }
    public function test_public_signup_keeps_user_phone_unique_and_guides_existing_users_to_sign_in(): void
    {
        $phone = '77'.random_int(1000000, 9999999);
        $user = $this->createUserWithScope(RoleScope::NETWORK, [
            'role_id' => null,
            'user_full_name' => 'Existing Account Owner',
            'user_phone_number' => $phone,
            'user_password' => bcrypt('Secret@123'),
            'status' => UserStatus::ACTIVE,
        ]);

        $governorate = Governorate::first()
            ?? Governorate::create(['governorate_name' => 'Signup Guidance Governorate']);
        $directorate = Directorate::where('governorate_id', $governorate->governorate_id)->first()
            ?? Directorate::create([
                'governorate_id' => $governorate->governorate_id,
                'directorate_name' => 'Signup Guidance Directorate',
            ]);

        $commonPayload = [
            'user_full_name' => 'Existing Account Owner',
            'user_phone_number' => $phone,
            'user_password' => 'Secret@123',
            'governorate_id' => $governorate->governorate_id,
            'directorate_id' => $directorate->directorate_id,
            'device_uuid' => 'MULTI-ENTITY-'.bin2hex(random_bytes(6)),
            'fcm_token' => 'multi-entity-fcm-token',
        ];

        $networkResponse = $this->postJson('/api/v1/auth/register-network', array_merge(
            $commonPayload,
            ['network_name' => 'Duplicate Signup Network '.bin2hex(random_bytes(4))]
        ));

        $networkResponse->assertUnprocessable()
            ->assertJsonValidationErrors(['user_phone_number']);
        $this->assertStringContainsString(
            'سجّل الدخول',
            (string) $networkResponse->json('errors.user_phone_number.0')
        );

        $posResponse = $this->postJson('/api/v1/auth/register-pos', array_merge(
            $commonPayload,
            ['pos_name' => 'Duplicate Signup POS '.bin2hex(random_bytes(4))]
        ));

        $posResponse->assertUnprocessable()
            ->assertJsonValidationErrors(['user_phone_number']);
        $this->assertStringContainsString(
            'سجّل الدخول',
            (string) $posResponse->json('errors.user_phone_number.0')
        );

        $this->assertSame(
            1,
            User::query()->where('user_phone_number', $phone)->count()
        );
        $this->assertSame(
            1,
            User::query()->whereKey($user->user_id)->count()
        );
    }

}
