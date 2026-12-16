<?php

namespace Tests\Feature;

use App\Enums\NetworkStatus;
use App\Enums\PosStatus;
use App\Enums\RequestStatus;
use App\Enums\RoleScope;
use App\Enums\SaleType;
use App\Enums\UserStatus;
use App\Models\Network;
use App\Models\NetworkPos;
use App\Models\NetworkUser;
use App\Models\NetworkWallet;
use App\Models\OperationalDocumentSnapshot;
use App\Models\Permission;
use App\Models\Pos;
use App\Models\PosWallet;
use App\Models\Request as RequestModel;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class OperationalDocumentSnapshotAuthorizationTest extends TestCase
{
    use DatabaseTransactions;

    private User $networkOwner;

    private User $posOwner;

    private User $networkMember;

    private Network $network;

    private Pos $pos;

    private RequestModel $request;

    private Role $memberRole;

    /** @var array<string, string> */
    private array $memberHeaders;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = uniqid();
        $this->networkOwner = $this->createUserWithScope(RoleScope::NETWORK, [
            'role_id' => null,
            'user_full_name' => 'Document Network Owner '.$suffix,
            'user_phone_number' => '77'.random_int(10000000, 99999999),
            'user_password' => bcrypt('password'),
            'status' => UserStatus::ACTIVE,
        ]);
        $this->posOwner = $this->createUserWithScope(RoleScope::POS, [
            'role_id' => null,
            'user_full_name' => 'Document POS Owner '.$suffix,
            'user_phone_number' => '73'.random_int(10000000, 99999999),
            'user_password' => bcrypt('password'),
            'status' => UserStatus::ACTIVE,
        ]);
        $this->networkMember = $this->createUserWithScope(RoleScope::NETWORK, [
            'role_id' => null,
            'user_full_name' => 'Document View Member '.$suffix,
            'user_phone_number' => '71'.random_int(10000000, 99999999),
            'user_password' => bcrypt('password'),
            'status' => UserStatus::ACTIVE,
        ]);

        $this->network = Network::create([
            'owner_id' => $this->networkOwner->user_id,
            'network_name' => 'Document Network '.$suffix,
            'network_phone_number' => '72'.random_int(10000000, 99999999),
            'governorate_id' => 1,
            'directorate_id' => 1,
            'status' => NetworkStatus::ACTIVE,
        ]);
        $this->pos = Pos::create([
            'owner_id' => $this->posOwner->user_id,
            'pos_name' => 'Document POS '.$suffix,
            'pos_phone_number' => '74'.random_int(10000000, 99999999),
            'governorate_id' => 1,
            'directorate_id' => 1,
            'status' => PosStatus::ACTIVE,
        ]);
        NetworkPos::create([
            'network_id' => $this->network->network_id,
            'pos_id' => $this->pos->pos_id,
            'status' => true,
        ]);

        NetworkWallet::create([
            'network_id' => $this->network->network_id,
            'wallet_balance' => 0,
            'currency_code' => 'YER',
            'status' => true,
        ]);
        PosWallet::create([
            'network_id' => $this->network->network_id,
            'pos_id' => $this->pos->pos_id,
            'wallet_balance' => 1000,
            'currency_code' => 'YER',
            'status' => true,
        ]);

        $this->memberRole = Role::create([
            'role_key' => 'DOCUMENT_VIEW_'.strtoupper($suffix),
            'role_name' => 'Document View Test',
            'scope' => RoleScope::NETWORK,
            'is_system' => false,
            'status' => true,
        ]);
        $viewPermission = Permission::query()
            ->where('permission_key', 'requests.view')
            ->firstOrFail();
        $this->memberRole->permissions()->sync([$viewPermission->permission_id]);

        NetworkUser::create([
            'network_id' => $this->network->network_id,
            'user_id' => $this->networkMember->user_id,
            'role_id' => $this->memberRole->role_id,
            'status' => 'ACTIVE',
        ]);

        $this->request = RequestModel::create([
            'network_id' => $this->network->network_id,
            'pos_id' => $this->pos->pos_id,
            'sale_type' => SaleType::CASH,
            'request_total_amount' => 1250.00,
            'request_date' => now('Asia/Aden'),
            'status' => RequestStatus::PENDING,
            'created_by' => $this->posOwner->user_id,
            'request_note' => 'طلب توريد اختبار المستند الرسمي',
        ]);

        $this->memberHeaders = $this->createAuthenticatedSession($this->networkMember)['headers'];
    }

    public function test_request_snapshot_is_available_to_view_members_but_artifact_persistence_requires_export(): void
    {
        Storage::fake('protected');

        $snapshotResponse = $this->withHeaders($this->memberHeaders)
            ->postJson('/api/v1/documents/snapshots', [
                'document_type' => 'request',
                'document_id' => $this->request->request_id,
                'network_id' => $this->network->network_id,
                'pos_id' => $this->pos->pos_id,
                'template_id' => 'netsales.request.procurement.executive',
                'template_version' => '1.0.0',
            ]);

        $snapshotResponse->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.document_type', 'request')
            ->assertJsonPath('data.document_reference', $this->request->request_uuid)
            ->assertJsonPath('data.source_snapshot.request_total_amount', 1250)
            ->assertJsonPath('data.source_snapshot.created_by_user.user_id', $this->posOwner->user_id)
            ->assertJsonMissingPath('data.source_snapshot.created_by_user.user_phone_number');

        $snapshotUuid = $snapshotResponse->json('data.snapshot_uuid');
        $pdf = UploadedFile::fake()->createWithContent(
            'procurement-request.pdf',
            "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF"
        );

        $this->withHeaders($this->memberHeaders)
            ->post('/api/v1/documents/snapshots/'.$snapshotUuid.'/artifact', [
                'artifact' => $pdf,
            ])
            ->assertForbidden();

        $exportPermission = Permission::query()
            ->where('permission_key', 'requests.export')
            ->firstOrFail();
        $viewPermission = Permission::query()
            ->where('permission_key', 'requests.view')
            ->firstOrFail();
        $this->memberRole->permissions()->sync([
            $viewPermission->permission_id,
            $exportPermission->permission_id,
        ]);

        $this->withHeaders($this->memberHeaders)
            ->post('/api/v1/documents/snapshots/'.$snapshotUuid.'/artifact', [
                'artifact' => UploadedFile::fake()->createWithContent(
                    'procurement-request.pdf',
                    "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF"
                ),
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.artifact_ready', true);

        // Removing export access after issuance must revoke protected downloads.
        $this->memberRole->permissions()->sync([$viewPermission->permission_id]);
        $this->withHeaders($this->memberHeaders)
            ->get('/api/v1/documents/snapshots/'.$snapshotUuid.'/download')
            ->assertForbidden();

        $this->memberRole->permissions()->sync([
            $viewPermission->permission_id,
            $exportPermission->permission_id,
        ]);
        $this->withHeaders($this->memberHeaders)
            ->get('/api/v1/documents/snapshots/'.$snapshotUuid.'/download')
            ->assertOk();
    }

    public function test_template_v1_1_creates_a_new_immutable_snapshot_and_is_idempotent(): void
    {
        $payload = [
            'document_type' => 'request',
            'document_id' => $this->request->request_id,
            'network_id' => $this->network->network_id,
            'pos_id' => $this->pos->pos_id,
            'template_id' => 'netsales.request.procurement.executive',
        ];

        $legacy = $this->withHeaders($this->memberHeaders)
            ->postJson('/api/v1/documents/snapshots', [
                ...$payload,
                'template_version' => '1.0.0',
            ])
            ->assertCreated();

        $updated = $this->withHeaders($this->memberHeaders)
            ->postJson('/api/v1/documents/snapshots', [
                ...$payload,
                'template_version' => '1.1.0',
            ])
            ->assertCreated()
            ->assertJsonPath('data.template_version', '1.1.0')
            ->assertJsonPath('data.document_version', 2);

        $repeated = $this->withHeaders($this->memberHeaders)
            ->postJson('/api/v1/documents/snapshots', [
                ...$payload,
                'template_version' => '1.1.0',
            ])
            ->assertCreated()
            ->assertJsonPath(
                'data.snapshot_uuid',
                $updated->json('data.snapshot_uuid')
            )
            ->assertJsonPath('data.document_version', 2);

        $this->assertNotSame(
            $legacy->json('data.snapshot_uuid'),
            $updated->json('data.snapshot_uuid')
        );
        $this->assertSame(
            $updated->json('data.snapshot_uuid'),
            $repeated->json('data.snapshot_uuid')
        );
    }

    public function test_request_snapshot_rejects_unknown_template_versions(): void
    {
        $this->withHeaders($this->memberHeaders)
            ->postJson('/api/v1/documents/snapshots', [
                'document_type' => 'request',
                'document_id' => $this->request->request_id,
                'network_id' => $this->network->network_id,
                'pos_id' => $this->pos->pos_id,
                'template_id' => 'netsales.request.procurement.executive',
                'template_version' => '99.0.0',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['template_id']);
    }
}
