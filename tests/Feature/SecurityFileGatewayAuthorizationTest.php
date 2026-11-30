<?php

namespace Tests\Feature;

use App\Enums\RoleKey;
use App\Enums\RoleScope;
use App\Enums\UserStatus;
use App\Models\Role;
use App\Services\Support\FileGatewayService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SecurityFileGatewayAuthorizationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_public_media_file_route_returns_binary_content_without_json_encryption(): void
    {
        Storage::fake('protected');
        $path = 'networks/logos/security-public-media.png';
        $contents = "\\x89PNG\\r\\n\\x1a\\nsecurity-test";
        Storage::disk('protected')->put($path, $contents);

        $response = $this->get('/api/v1/files/'.$path);

        $response->assertOk();
        $this->assertSame($contents, $response->streamedContent() ?: $response->getContent());
        $this->assertStringStartsWith(
            'image/png',
            (string) $response->headers->get('Content-Type')
        );
        $this->assertStringNotContainsString('"success"', $response->getContent());
    }

    public function test_private_file_route_rejects_unsigned_url_before_streaming(): void
    {
        $path = 'expenses/'.bin2hex(random_bytes(12)).'.pdf';

        $response = $this->get('/api/v1/files/signed/'.$path);

        $response->assertForbidden();
        $this->assertStringNotContainsString('application/pdf', (string) $response->headers->get('Content-Type'));
    }

    public function test_signed_expense_file_without_attachment_record_is_denied(): void
    {
        $user = $this->createUserWithScope(RoleScope::NETWORK, [
            'role_id' => null,
            'user_full_name' => 'File Access Attacker',
            'user_phone_number' => '77'.random_int(1000000, 9999999),
            'user_password' => bcrypt('Secret@123'),
            'status' => UserStatus::ACTIVE,
        ]);

        Auth::shouldReceive('user')->once()->andReturn($user);

        $path = 'expenses/'.bin2hex(random_bytes(12)).'.pdf';
        $this->assertDeniedSignedPath($path);
    }

    public function test_signed_billing_file_without_payment_proof_record_is_denied(): void
    {
        $user = $this->createUserWithScope(RoleScope::NETWORK, [
            'role_id' => null,
            'user_full_name' => 'Billing File Access Attacker',
            'user_phone_number' => '78'.random_int(1000000, 9999999),
            'user_password' => bcrypt('Secret@123'),
            'status' => UserStatus::ACTIVE,
        ]);

        Auth::shouldReceive('user')->once()->andReturn($user);

        $path = 'billing/'.bin2hex(random_bytes(12)).'.pdf';
        $this->assertDeniedSignedPath($path);
    }

    public function test_platform_admin_cannot_bypass_missing_expense_attachment_ownership_record(): void
    {
        $role = Role::query()
            ->where('role_key', RoleKey::SUPER_ADMIN->value)
            ->firstOrFail();

        $user = $this->createUserWithScope(RoleScope::PLATFORM, [
            'role_id' => $role->role_id,
            'user_full_name' => 'Platform File Access Admin',
            'user_phone_number' => '70'.random_int(1000000, 9999999),
            'user_password' => bcrypt('Secret@123'),
            'status' => UserStatus::ACTIVE,
        ]);

        Auth::shouldReceive('user')->once()->andReturn($user);

        $path = 'expenses/'.bin2hex(random_bytes(12)).'.pdf';
        $this->assertDeniedSignedPath($path);
    }

    public function test_signed_file_in_unknown_storage_namespace_is_denied(): void
    {
        $user = $this->createUserWithScope(RoleScope::NETWORK, [
            'role_id' => null,
            'user_full_name' => 'Unknown Namespace File Attacker',
            'user_phone_number' => '79'.random_int(1000000, 9999999),
            'user_password' => bcrypt('Secret@123'),
            'status' => UserStatus::ACTIVE,
        ]);

        Auth::shouldReceive('user')->once()->andReturn($user);

        $path = 'private-exports/'.bin2hex(random_bytes(12)).'.pdf';
        $this->assertDeniedSignedPath($path);
    }

    private function assertDeniedSignedPath(string $path): void
    {
        $url = URL::temporarySignedRoute(
            'api.v1.files.signed',
            now()->addMinutes(5),
            ['path' => $path]
        );
        $request = Request::create($url, 'GET');

        try {
            app(FileGatewayService::class)->streamSignedFile($request, $path);
            $this->fail('A signed URL must not authorize a private file without its ownership record.');
        } catch (HttpException $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        }
    }
}
