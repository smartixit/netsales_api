<?php

namespace Tests\Feature;

use App\Enums\NetworkStatus;
use App\Enums\RoleKey;
use App\Enums\RoleScope;
use App\Enums\UserDeviceStatus;
use App\Enums\UserStatus;
use App\Models\Directorate;
use App\Models\Governorate;
use App\Models\Network;
use App\Models\NetworkUser;
use App\Models\Role;
use App\Models\User;
use App\Models\UserDevice;
use App\Models\UserSession;
use App\Services\TenantPermissionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class PlatformNetworkManagementTest extends TestCase
{
    use DatabaseTransactions;

    private User $superAdmin;

    /** @var array<string, string> */
    private array $headers;

    private Network $network;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $platformRole = Role::query()
            ->where('role_key', RoleKey::SUPER_ADMIN->value)
            ->firstOrFail();

        $this->superAdmin = $this->createUserWithScope(RoleScope::PLATFORM, [
            'role_id' => $platformRole->role_id,
            'user_full_name' => 'Platform Network Admin '.uniqid(),
            'user_phone_number' => '77'.random_int(10000000, 99999999),
            'user_password' => bcrypt('password'),
            'status' => UserStatus::ACTIVE,
        ]);
        $this->superAdmin->refresh();
        $this->headers = $this->createAuthenticatedSession($this->superAdmin)['headers'];

        $this->owner = $this->createUserWithScope(RoleScope::NETWORK, [
            'role_id' => null,
            'user_full_name' => 'Network Owner '.uniqid(),
            'user_phone_number' => '78'.random_int(10000000, 99999999),
            'user_password' => bcrypt('password'),
            'status' => UserStatus::ACTIVE,
        ]);

        $governorate = Governorate::query()->first()
            ?? Governorate::create(['governorate_name' => 'Platform Network Test Governorate']);
        $directorate = Directorate::query()
            ->where('governorate_id', $governorate->governorate_id)
            ->first()
            ?? Directorate::create([
                'governorate_id' => $governorate->governorate_id,
                'directorate_name' => 'Platform Network Test Directorate',
            ]);

        $this->network = Network::create([
            'owner_id' => $this->owner->user_id,
            'network_name' => 'Platform Managed Network '.uniqid(),
            'network_phone_number' => $this->owner->user_phone_number,
            'governorate_id' => $governorate->governorate_id,
            'directorate_id' => $directorate->directorate_id,
            'status' => NetworkStatus::ACTIVE,
        ]);
    }

    public function test_super_admin_can_ban_unban_and_reactivate_a_network_with_audit_history(): void
    {
        $this->postJson(
            '/api/v1/platform/networks/'.$this->network->network_id.'/status',
            ['status' => NetworkStatus::BANNED->value, 'reason' => 'مخالفة شروط الاستخدام'],
            $this->headers
        )->assertOk()
            ->assertJsonPath('data.status', NetworkStatus::BANNED->value);

        $this->assertDatabaseHas('system_logs', [
            'module' => 'networks',
            'action' => 'platform_status_changed',
            'entity_type' => 'Network',
            'entity_id' => $this->network->network_id,
            'user_id' => $this->superAdmin->user_id,
        ]);

        $tenantPermissions = app(TenantPermissionService::class);
        $this->assertFalse(
            $tenantPermissions->allowsNetwork($this->owner, $this->network->network_id, 'networks.edit')
        );
        $this->assertFalse(
            $tenantPermissions->allowsNetwork($this->owner, $this->network->network_id, 'requests.approve')
        );
        $this->assertTrue(
            $tenantPermissions->allowsNetwork($this->owner, $this->network->network_id, 'networks.view')
        );

        // Lifting a ban returns the network to the paused state. Reactivation
        // remains a separate explicit administrative decision.
        $this->postJson(
            '/api/v1/platform/networks/'.$this->network->network_id.'/status',
            ['status' => NetworkStatus::INACTIVE->value, 'reason' => 'تمت معالجة المخالفة'],
            $this->headers
        )->assertOk()
            ->assertJsonPath('data.status', NetworkStatus::INACTIVE->value);

        $this->assertFalse(
            $tenantPermissions->allowsNetwork($this->owner, $this->network->network_id, 'networks.edit')
        );
        $this->assertTrue(
            $tenantPermissions->allowsNetwork($this->owner, $this->network->network_id, 'networks.view')
        );

        $this->postJson(
            '/api/v1/platform/networks/'.$this->network->network_id.'/status',
            ['status' => NetworkStatus::ACTIVE->value, 'reason' => 'إعادة تفعيل بعد المراجعة'],
            $this->headers
        )->assertOk()
            ->assertJsonPath('data.status', NetworkStatus::ACTIVE->value);
    }

    public function test_super_admin_can_edit_soft_delete_and_restore_a_network(): void
    {
        $updatedName = 'Edited Platform Network '.uniqid();

        $this->putJson(
            '/api/v1/platform/networks/'.$this->network->network_id,
            [
                'network_name' => $updatedName,
                'network_address' => 'العنوان الإداري الجديد',
            ],
            $this->headers
        )->assertOk()
            ->assertJsonPath('data.network_name', $updatedName);

        $this->assertDatabaseHas('system_logs', [
            'module' => 'networks',
            'action' => 'platform_updated',
            'entity_type' => 'Network',
            'entity_id' => $this->network->network_id,
            'user_id' => $this->superAdmin->user_id,
        ]);

        $this->deleteJson(
            '/api/v1/platform/networks/'.$this->network->network_id,
            [],
            $this->headers
        )->assertOk();

        $this->assertSoftDeleted('networks', [
            'network_id' => $this->network->network_id,
        ]);
        $this->assertDatabaseHas('system_logs', [
            'module' => 'networks',
            'action' => 'platform_soft_deleted',
            'entity_type' => 'Network',
            'entity_id' => $this->network->network_id,
            'user_id' => $this->superAdmin->user_id,
        ]);

        $this->postJson(
            '/api/v1/platform/networks/'.$this->network->network_id.'/restore',
            [],
            $this->headers
        )->assertOk();

        $this->assertDatabaseHas('networks', [
            'network_id' => $this->network->network_id,
            'network_name' => $updatedName,
            'deleted_at' => null,
        ]);
        $this->assertDatabaseHas('system_logs', [
            'module' => 'networks',
            'action' => 'platform_restored',
            'entity_type' => 'Network',
            'entity_id' => $this->network->network_id,
            'user_id' => $this->superAdmin->user_id,
        ]);
    }

    public function test_registration_states_cannot_be_changed_by_the_general_status_endpoint(): void
    {
        $pending = Network::create([
            'owner_id' => $this->owner->user_id,
            'network_name' => 'Pending Platform Network '.uniqid(),
            'network_phone_number' => $this->owner->user_phone_number,
            'governorate_id' => $this->network->governorate_id,
            'directorate_id' => $this->network->directorate_id,
            'status' => NetworkStatus::PENDING,
        ]);

        $this->postJson(
            '/api/v1/platform/networks/'.$pending->network_id.'/status',
            ['status' => NetworkStatus::ACTIVE->value, 'reason' => 'محاولة تجاوز مسار الاعتماد'],
            $this->headers
        )->assertStatus(422);

        $this->assertSame(NetworkStatus::PENDING, $pending->fresh()->status);
    }

    public function test_support_agent_cannot_use_super_admin_network_lifecycle_permissions(): void
    {
        $supportRole = Role::query()
            ->where('role_key', RoleKey::SUPPORT_AGENT->value)
            ->firstOrFail();

        $supportAgent = $this->createUserWithScope(RoleScope::PLATFORM, [
            'role_id' => $supportRole->role_id,
            'user_full_name' => 'Platform Support '.uniqid(),
            'user_phone_number' => '79'.random_int(10000000, 99999999),
            'user_password' => bcrypt('password'),
            'status' => UserStatus::ACTIVE,
        ]);
        $supportHeaders = $this->createAuthenticatedSession($supportAgent)['headers'];

        $this->postJson(
            '/api/v1/platform/networks/'.$this->network->network_id.'/status',
            ['status' => NetworkStatus::BANNED->value, 'reason' => 'لا ينبغي السماح للدعم بالحظر'],
            $supportHeaders
        )->assertForbidden();

        $this->getJson(
            '/api/v1/platform/networks/'.$this->network->network_id.'/members',
            $supportHeaders
        )->assertForbidden();

        $this->assertSame(NetworkStatus::ACTIVE, $this->network->fresh()->status);
    }

    public function test_super_admin_can_view_and_manage_network_members_without_tenant_membership_grants(): void
    {
        $ownerRole = Role::query()
            ->where('role_key', RoleKey::NETWORK_OWNER->value)
            ->firstOrFail();
        $userRole = Role::query()
            ->where('role_key', RoleKey::NETWORK_USER->value)
            ->firstOrFail();
        $accountantRole = Role::query()
            ->where('role_key', RoleKey::NETWORK_ACCOUNTANT->value)
            ->firstOrFail();

        NetworkUser::create([
            'network_id' => $this->network->network_id,
            'user_id' => $this->owner->user_id,
            'role_id' => $ownerRole->role_id,
            'status' => 'ACTIVE',
            'last_event_seq' => 1,
        ]);

        $member = $this->createUserWithScope(RoleScope::NETWORK, [
            'role_id' => null,
            'user_full_name' => 'Managed Member '.uniqid(),
            'user_phone_number' => '76'.random_int(10000000, 99999999),
            'user_password' => bcrypt('password'),
            'status' => UserStatus::ACTIVE,
        ]);

        NetworkUser::create([
            'network_id' => $this->network->network_id,
            'user_id' => $member->user_id,
            'role_id' => $userRole->role_id,
            'status' => 'ACTIVE',
            'last_event_seq' => 1,
        ]);

        // Establish the membership's first event so subsequent changes advance
        // the existing per-network audit sequence rather than starting at zero.
        \App\Models\NetworkMembershipAuditLog::query()->create([
            'network_id' => $this->network->network_id,
            'user_id' => $member->user_id,
            'event_seq' => 1,
            'action' => 'ASSIGNED',
            'actor_id' => $this->superAdmin->user_id,
            'old_state' => null,
            'new_state' => ['role_id' => $userRole->role_id, 'status' => 'ACTIVE'],
            'created_at' => now('Asia/Aden'),
        ]);

        $base = '/api/v1/platform/networks/'.$this->network->network_id.'/members';

        $this->getJson($base, $this->headers)
            ->assertOk()
            ->assertJsonPath('meta.summary.total', 2);

        $this->getJson($base.'/assignable-roles', $this->headers)
            ->assertOk()
            ->assertJsonFragment(['role_key' => RoleKey::NETWORK_USER->value])
            ->assertJsonFragment(['role_key' => RoleKey::NETWORK_ACCOUNTANT->value]);

        $this->putJson($base.'/'.$member->user_id.'/role', [
            'role_id' => $accountantRole->role_id,
            'reason' => 'تغيير الدور بناءً على مسؤوليات العمل',
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('data.role.role_key', RoleKey::NETWORK_ACCOUNTANT->value);

        $this->putJson($base.'/'.$member->user_id.'/status', [
            'status' => 'SUSPENDED',
            'reason' => 'تعليق وصول العضو مؤقتاً',
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('data.status', 'SUSPENDED');

        $this->assertDatabaseHas('network_membership_audit_logs', [
            'network_id' => $this->network->network_id,
            'user_id' => $member->user_id,
            'action' => 'ROLE_CHANGED',
            'actor_id' => $this->superAdmin->user_id,
        ]);
        $this->assertDatabaseHas('network_membership_audit_logs', [
            'network_id' => $this->network->network_id,
            'user_id' => $member->user_id,
            'action' => 'STATUS_CHANGED',
            'actor_id' => $this->superAdmin->user_id,
        ]);

        $this->deleteJson($base.'/'.$member->user_id, [
            'reason' => 'انتهاء الحاجة التشغيلية للعضوية',
        ], $this->headers)->assertOk();

        $this->assertDatabaseMissing('network_users', [
            'network_id' => $this->network->network_id,
            'user_id' => $member->user_id,
        ]);
        $this->assertDatabaseHas('network_membership_audit_logs', [
            'network_id' => $this->network->network_id,
            'user_id' => $member->user_id,
            'action' => 'REMOVED',
            'actor_id' => $this->superAdmin->user_id,
        ]);
    }

    public function test_platform_batch_network_status_is_atomic_and_audited(): void
    {
        $pending = Network::create([
            'owner_id' => $this->owner->user_id,
            'network_name' => 'Pending Batch Network '.uniqid(),
            'network_phone_number' => $this->owner->user_phone_number,
            'governorate_id' => $this->network->governorate_id,
            'directorate_id' => $this->network->directorate_id,
            'status' => NetworkStatus::PENDING,
        ]);

        $this->postJson('/api/v1/platform/networks/batch-status', [
            'ids' => [$this->network->network_id, $pending->network_id],
            'status' => NetworkStatus::BANNED->value,
            'reason' => 'قرار إداري مجمع للاختبار',
        ], $this->headers)->assertStatus(422);

        // A pending registration cannot be transitioned through the general
        // lifecycle action; the complete batch must roll back.
        $this->assertSame(NetworkStatus::ACTIVE, $this->network->fresh()->status);
        $this->assertSame(NetworkStatus::PENDING, $pending->fresh()->status);

        $this->postJson('/api/v1/platform/networks/batch-status', [
            'ids' => [$this->network->network_id],
            'status' => NetworkStatus::BANNED->value,
            'reason' => 'قرار إداري مجمع صالح',
        ], $this->headers)->assertOk()
            ->assertJsonPath('data.updated_count', 1)
            ->assertJsonPath('data.status', NetworkStatus::BANNED->value);

        $this->assertDatabaseHas('system_logs', [
            'module' => 'networks',
            'action' => 'platform_bulk_status_changed',
            'user_id' => $this->superAdmin->user_id,
        ]);
    }

    public function test_platform_batch_delete_and_restore_use_platform_audit_trail(): void
    {
        $ids = [$this->network->network_id];

        $this->postJson('/api/v1/platform/networks/batch-delete', [
            'ids' => $ids,
        ], $this->headers)->assertOk()
            ->assertJsonPath('data.deleted_count', 1);

        $this->assertSoftDeleted('networks', ['network_id' => $this->network->network_id]);
        $this->assertDatabaseHas('system_logs', [
            'module' => 'networks',
            'action' => 'platform_bulk_soft_deleted',
            'user_id' => $this->superAdmin->user_id,
        ]);

        $this->postJson('/api/v1/platform/networks/batch-restore', [
            'ids' => $ids,
        ], $this->headers)->assertOk()
            ->assertJsonPath('data.restored_count', 1);

        $this->assertDatabaseHas('networks', [
            'network_id' => $this->network->network_id,
            'deleted_at' => null,
        ]);
        $this->assertDatabaseHas('system_logs', [
            'module' => 'networks',
            'action' => 'platform_bulk_restored',
            'user_id' => $this->superAdmin->user_id,
        ]);
    }

    public function test_network_directory_accepts_only_allowlisted_remote_sort_and_filter_fields(): void
    {
        $other = Network::create([
            'owner_id' => $this->owner->user_id,
            'network_name' => 'ZZZ Remote Filter Network '.uniqid(),
            'network_phone_number' => $this->owner->user_phone_number,
            'governorate_id' => $this->network->governorate_id,
            'directorate_id' => $this->network->directorate_id,
            'status' => NetworkStatus::ACTIVE,
        ]);

        $this->getJson('/api/v1/networks?per_page=100&column_filters[0][field]=network&column_filters[0][operator]=contains&column_filters[0][value]=ZZZ%20Remote%20Filter&sorts[0][field]=network&sorts[0][direction]=desc', $this->headers)
            ->assertOk()
            ->assertJsonFragment(['network_name' => $other->network_name])
            ->assertJsonMissing(['network_name' => $this->network->network_name]);

        $this->getJson('/api/v1/networks?sorts[0][field]=owner.password&sorts[0][direction]=desc', $this->headers)
            ->assertStatus(422);
    }


    public function test_platform_member_security_routes_cover_bans_devices_and_sessions_within_the_network(): void
    {
        $member = $this->createSecurityTestMember($this->network);
        $device = UserDevice::query()->create([
            'user_id' => $member->user_id,
            'device_uuid' => 'platform-network-security-'.bin2hex(random_bytes(8)),
            'device_name' => 'Member Windows Device',
            'device_type' => 'WINDOWS',
            'is_primary' => true,
            'status' => 'ACTIVE',
        ]);
        $this->createAuthenticatedSession($member);
        $session = UserSession::query()
            ->where('user_id', $member->user_id)
            ->whereNull('revoked_at')
            ->firstOrFail();

        $base = '/api/v1/platform/networks/'.$this->network->network_id
            .'/members/'.$member->user_id.'/security';

        $this->getJson($base.'/sessions', $this->headers)
            ->assertOk()
            ->assertJsonPath('data.0.session_id', $session->session_id)
            ->assertJsonPath('data.0.user_id', $member->user_id);

        $this->getJson($base.'/devices', $this->headers)
            ->assertOk()
            ->assertJsonFragment(['device_id' => $device->device_id])
            ->assertJsonMissingPath('data.0.fcm_token');

        $this->postJson($base.'/sessions/'.$session->session_id.'/terminate', [], $this->headers)
            ->assertOk();
        $this->assertNotNull($session->fresh()->revoked_at);
        $this->getJson($base.'/sessions', $this->headers)
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->createAuthenticatedSession($member);
        $sessionInvalidatedByUserBan = UserSession::query()
            ->where('user_id', $member->user_id)
            ->whereNull('revoked_at')
            ->firstOrFail();

        $this->postJson($base.'/ban', [
            'user_id' => $member->user_id,
            'ban_type' => 'PERMANENT',
            'ban_reason' => 'Network member security policy violation',
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('data.user_id', $member->user_id)
            ->assertJsonPath('data.is_active', true);

        $userBanResponse = $this->getJson($base.'/bans', $this->headers)
            ->assertOk()
            ->assertJsonPath('data.0.user_id', $member->user_id)
            ->assertJsonPath('data.0.is_active', true);
        $userBanId = $userBanResponse->json('data.0.ban_id');

        $this->assertSame(UserStatus::BANNED, $member->fresh()->status);
        $this->assertNotNull($sessionInvalidatedByUserBan->fresh()->revoked_at);

        $this->deleteJson($base.'/user-bans/'.$userBanId, [], $this->headers)
            ->assertOk();
        $this->assertSame(UserStatus::ACTIVE, $member->fresh()->status);

        $this->postJson($base.'/devices/'.$device->device_id.'/ban', [
            'user_id' => $member->user_id,
            'device_id' => $device->device_id,
            'ban_type' => 'TEMPORARY',
            'ban_reason' => 'Temporary device security review',
            'end_at' => now('Asia/Aden')->addDays(2)->toDateTimeString(),
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('data.device_id', $device->device_id)
            ->assertJsonPath('data.is_active', true);

        $deviceHistory = $this->getJson($base.'/devices', $this->headers)
            ->assertOk();
        $deviceHistoryItem = collect($deviceHistory->json('data'))
            ->firstWhere('device_id', $device->device_id);
        $this->assertIsArray($deviceHistoryItem);
        $this->assertTrue(data_get($deviceHistoryItem, 'security_bans.0.is_active'));
        $deviceBanId = data_get($deviceHistoryItem, 'security_bans.0.ban_id');

        $this->deleteJson($base.'/device-bans/'.$deviceBanId, [], $this->headers)
            ->assertOk();

        $restoredDeviceHistory = $this->getJson($base.'/devices', $this->headers)
            ->assertOk();
        $restoredDevice = collect($restoredDeviceHistory->json('data'))
            ->firstWhere('device_id', $device->device_id);
        $this->assertIsArray($restoredDevice);
        $this->assertSame('ACTIVE', data_get($restoredDevice, 'status'));
        $this->assertSame(
            $deviceBanId,
            data_get($restoredDevice, 'security_bans.0.ban_id')
        );
        $this->assertFalse(data_get($restoredDevice, 'security_bans.0.is_active'));

    }

    public function test_platform_member_security_cannot_cross_network_membership_or_device_boundaries(): void
    {
        $member = $this->createSecurityTestMember($this->network);
        $otherMember = $this->createSecurityTestMember($this->network, 'Other Network Test Member');
        $otherNetwork = Network::create([
            'owner_id' => $this->owner->user_id,
            'network_name' => 'Isolated Security Network '.uniqid(),
            'network_phone_number' => $this->owner->user_phone_number,
            'governorate_id' => $this->network->governorate_id,
            'directorate_id' => $this->network->directorate_id,
            'status' => NetworkStatus::ACTIVE,
        ]);
        NetworkUser::query()
            ->where('network_id', $this->network->network_id)
            ->where('user_id', $otherMember->user_id)
            ->delete();
        NetworkUser::create([
            'network_id' => $otherNetwork->network_id,
            'user_id' => $otherMember->user_id,
            'role_id' => Role::query()
                ->where('role_key', RoleKey::NETWORK_USER->value)
                ->firstOrFail()
                ->role_id,
            'status' => 'ACTIVE',
            'last_event_seq' => 1,
        ]);

        $otherDevice = UserDevice::query()->create([
            'user_id' => $otherMember->user_id,
            'device_uuid' => 'isolated-security-'.bin2hex(random_bytes(8)),
            'device_name' => 'Other Network Device',
            'device_type' => 'ANDROID',
            'is_primary' => true,
            'status' => 'ACTIVE',
        ]);

        $base = '/api/v1/platform/networks/'.$this->network->network_id
            .'/members/'.$member->user_id.'/security';

        $this->getJson(
            '/api/v1/platform/networks/'.$this->network->network_id
                .'/members/'.$otherMember->user_id.'/security/devices',
            $this->headers
        )->assertNotFound();

        $this->postJson($base.'/devices/'.$otherDevice->device_id.'/ban', [
            'user_id' => $member->user_id,
            'device_id' => $otherDevice->device_id,
            'ban_type' => 'PERMANENT',
            'ban_reason' => 'Cross-network device boundary attempt',
        ], $this->headers)->assertNotFound();

        $this->postJson(
            '/api/v1/platform/networks/'.$this->network->network_id
                .'/members/'.$otherMember->user_id.'/security/ban',
            [
                'user_id' => $otherMember->user_id,
                'ban_type' => 'PERMANENT',
                'ban_reason' => 'Cross-network member boundary attempt',
            ],
            $this->headers
        )->assertNotFound();

        $this->assertSame(UserStatus::ACTIVE, $otherMember->fresh()->status);
        $this->assertSame(UserDeviceStatus::ACTIVE, $otherDevice->fresh()->status);
        $this->assertDatabaseMissing('security_bans', [
            'user_id' => $otherMember->user_id,
        ]);
        $this->assertDatabaseMissing('security_bans', [
            'device_id' => $otherDevice->device_id,
        ]);
    }

    private function createSecurityTestMember(Network $network, ?string $name = null): User
    {
        $role = Role::query()
            ->where('role_key', RoleKey::NETWORK_USER->value)
            ->firstOrFail();
        $member = $this->createUserWithScope(RoleScope::NETWORK, [
            'role_id' => null,
            'user_full_name' => $name ?? ('Security Test Member '.uniqid()),
            'user_phone_number' => '75'.random_int(10000000, 99999999),
            'user_password' => bcrypt('password'),
            'status' => UserStatus::ACTIVE,
        ]);

        NetworkUser::create([
            'network_id' => $network->network_id,
            'user_id' => $member->user_id,
            'role_id' => $role->role_id,
            'status' => 'ACTIVE',
            'last_event_seq' => 1,
        ]);

        return $member;
    }

}
