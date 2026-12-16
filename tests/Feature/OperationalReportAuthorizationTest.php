<?php

namespace Tests\Feature;

use App\Enums\NetworkStatus;
use App\Enums\OperationalReportType;
use App\Enums\RoleScope;
use App\Enums\UserStatus;
use App\Models\Network;
use App\Models\NetworkUser;
use App\Models\Permission;
use App\Models\Role;
use App\Services\OperationalReportAuthorizationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class OperationalReportAuthorizationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_report_export_requires_both_view_and_export_permissions_in_the_same_tenant_scope(): void
    {
        $owner = $this->createUserWithScope(RoleScope::NETWORK, [
            'role_id' => null,
            'user_full_name' => 'Report Scope Owner '.uniqid(),
            'user_phone_number' => '77'.random_int(10000000, 99999999),
            'user_password' => bcrypt('password'),
            'status' => UserStatus::ACTIVE,
        ]);
        $member = $this->createUserWithScope(RoleScope::NETWORK, [
            'role_id' => null,
            'user_full_name' => 'Export Only Member '.uniqid(),
            'user_phone_number' => '70'.random_int(10000000, 99999999),
            'user_password' => bcrypt('password'),
            'status' => UserStatus::ACTIVE,
        ]);

        $network = Network::create([
            'owner_id' => $owner->user_id,
            'network_name' => 'Report Authorization '.uniqid(),
            'network_phone_number' => $owner->user_phone_number,
            'governorate_id' => 1,
            'directorate_id' => 1,
            'status' => NetworkStatus::ACTIVE,
        ]);

        $exportPermission = Permission::query()
            ->where('permission_key', 'network_wallets.export')
            ->firstOrFail();
        $viewPermission = Permission::query()
            ->where('permission_key', 'network_wallets.report')
            ->firstOrFail();

        $role = Role::create([
            'role_key' => 'NETWORK_REPORT_EXPORT_'.uniqid(),
            'role_name' => 'Network Report Export Test',
            'scope' => RoleScope::NETWORK,
            'is_system' => false,
            'status' => true,
        ]);
        $role->permissions()->sync([$exportPermission->permission_id]);

        NetworkUser::create([
            'network_id' => $network->network_id,
            'user_id' => $member->user_id,
            'role_id' => $role->role_id,
            'status' => 'ACTIVE',
        ]);

        $authorization = app(OperationalReportAuthorizationService::class);

        try {
            $authorization->authorize(
                $member,
                OperationalReportType::NETWORK_WALLET,
                (int) $network->network_id,
                null,
                true
            );
            $this->fail('An export-only membership must not authorize report export.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        $role->permissions()->sync([
            $viewPermission->permission_id,
            $exportPermission->permission_id,
        ]);

        $authorization->authorize(
            $member,
            OperationalReportType::NETWORK_WALLET,
            (int) $network->network_id,
            null,
            true
        );

        $this->assertTrue(true);
    }
}
