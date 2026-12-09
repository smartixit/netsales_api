<?php

namespace Tests\Feature;

use App\Enums\NetworkStatus;
use App\Enums\PosStatus;
use App\Enums\RequestStatus;
use App\Enums\RoleKey;
use App\Enums\RoleScope;
use App\Enums\SaleType;
use App\Enums\UserStatus;
use App\Models\Directorate;
use App\Models\Governorate;
use App\Models\Network;
use App\Models\NetworkPos;
use App\Models\Pos;
use App\Models\PosUser;
use App\Models\Request as RequestModel;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class LinkedPosNetworkRequestReadAuthorizationTest extends TestCase
{
    use DatabaseTransactions;

    protected User $networkOwner;

    protected User $posOwner;

    protected User $posAccountant;

    protected Network $network;

    protected Pos $pos;

    protected RequestModel $request;

    /** @var array<string, string> */
    protected array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $governorate = Governorate::query()->first()
            ?? Governorate::create(['governorate_name' => 'Sanaa']);
        $directorate = Directorate::query()->first()
            ?? Directorate::create([
                'governorate_id' => $governorate->governorate_id,
                'directorate_name' => 'Main',
            ]);

        $this->networkOwner = $this->createUserWithScope(RoleScope::NETWORK, [
            'role_id' => null,
            'user_full_name' => 'Linked Network Owner '.uniqid(),
            'user_phone_number' => '77'.random_int(10000000, 99999999),
            'user_password' => bcrypt('password'),
            'status' => UserStatus::ACTIVE,
        ]);

        $this->posOwner = $this->createUserWithScope(RoleScope::POS, [
            'role_id' => null,
            'user_full_name' => 'Linked POS Owner '.uniqid(),
            'user_phone_number' => '73'.random_int(10000000, 99999999),
            'user_password' => bcrypt('password'),
            'status' => UserStatus::ACTIVE,
        ]);

        $this->posAccountant = $this->createUserWithScope(RoleScope::POS, [
            'role_id' => null,
            'user_full_name' => 'Linked POS Accountant '.uniqid(),
            'user_phone_number' => '71'.random_int(10000000, 99999999),
            'user_password' => bcrypt('password'),
            'status' => UserStatus::ACTIVE,
        ]);

        $this->network = Network::create([
            'owner_id' => $this->networkOwner->user_id,
            'network_name' => 'Linked Request Network '.uniqid(),
            'network_phone_number' => '72'.random_int(10000000, 99999999),
            'governorate_id' => $governorate->governorate_id,
            'directorate_id' => $directorate->directorate_id,
            'status' => NetworkStatus::ACTIVE,
        ]);

        $this->pos = Pos::create([
            'owner_id' => $this->posOwner->user_id,
            'pos_name' => 'Linked Request POS '.uniqid(),
            'pos_phone_number' => '74'.random_int(10000000, 99999999),
            'governorate_id' => $governorate->governorate_id,
            'directorate_id' => $directorate->directorate_id,
            'status' => PosStatus::ACTIVE,
        ]);

        NetworkPos::create([
            'network_id' => $this->network->network_id,
            'pos_id' => $this->pos->pos_id,
            'status' => true,
        ]);

        $accountantRole = Role::query()
            ->where('role_key', RoleKey::POS_ACCOUNTANT->value)
            ->firstOrFail();

        PosUser::create([
            'pos_id' => $this->pos->pos_id,
            'user_id' => $this->posAccountant->user_id,
            'role_id' => $accountantRole->role_id,
            'status' => 'ACTIVE',
        ]);

        $this->request = RequestModel::create([
            'network_id' => $this->network->network_id,
            'pos_id' => $this->pos->pos_id,
            'sale_type' => SaleType::CASH,
            'request_total_amount' => 1000.00,
            'request_date' => Carbon::now('Asia/Aden'),
            'status' => RequestStatus::PENDING,
            'created_by' => $this->posOwner->user_id,
        ]);

        $this->headers = $this->createAuthenticatedSession($this->posAccountant)['headers'];
    }

    public function test_pos_accountant_can_read_linked_network_requests_and_summary(): void
    {
        $listResponse = $this->withHeaders($this->headers)
            ->getJson('/api/v1/requests?network_id='.$this->network->network_id);

        $listResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonFragment(['request_id' => $this->request->request_id]);

        $summaryResponse = $this->withHeaders($this->headers)
            ->getJson('/api/v1/requests/summary?network_id='.$this->network->network_id);

        $summaryResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.pending', 1);
    }

    public function test_pos_accountant_cannot_read_a_network_not_linked_to_the_authorized_pos(): void
    {
        $otherNetwork = Network::create([
            'owner_id' => $this->networkOwner->user_id,
            'network_name' => 'Unlinked Request Network '.uniqid(),
            'network_phone_number' => '75'.random_int(10000000, 99999999),
            'governorate_id' => $this->network->governorate_id,
            'directorate_id' => $this->network->directorate_id,
            'status' => NetworkStatus::ACTIVE,
        ]);

        $response = $this->withHeaders($this->headers)
            ->getJson('/api/v1/requests?network_id='.$otherNetwork->network_id);

        $response->assertForbidden();
    }
}
