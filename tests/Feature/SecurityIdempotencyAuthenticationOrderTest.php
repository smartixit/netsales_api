<?php

namespace Tests\Feature;

use App\Enums\RoleScope;
use App\Enums\UserStatus;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SecurityIdempotencyAuthenticationOrderTest extends TestCase
{
    use DatabaseTransactions;

    public function test_completed_idempotency_replay_cannot_bypass_device_binding(): void
    {
        $user = $this->createUserWithScope(RoleScope::NETWORK, [
            'role_id' => null,
            'user_full_name' => 'Idempotency Replay Attacker',
            'user_phone_number' => '77'.random_int(1000000, 9999999),
            'user_password' => bcrypt('Secret@123'),
            'status' => UserStatus::ACTIVE,
        ]);

        $auth = $this->createAuthenticatedSession($user);
        $idempotencyKey = 'security-replay-'.bin2hex(random_bytes(12));
        $sessionId = $auth['headers']['X-Session-Id'];

        // Seed the exact completed-response cache entry that the former global
        // middleware could return before SessionAuthMiddleware validated the device.
        $cacheKey = 'idempotency:'.sha1(
            $sessionId.':POST:api/v1/expenses:'.$idempotencyKey
        );

        Cache::put($cacheKey, [
            'status' => 'completed',
            'status_code' => 201,
            'content' => json_encode([
                'success' => true,
                'data' => ['private_replay_marker' => 'must-not-be-returned'],
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Content-Type' => 'application/json'],
        ], 120);

        $response = $this->postJson('/api/v1/expenses', [
            'network_id' => 987654321,
            'items' => [
                ['item_statement' => 'Unauthorized replay attempt', 'item_amount' => 1],
            ],
        ], [
            'X-Session-Id' => $sessionId,
            'X-Device-Uuid' => 'ATTACKER-DEVICE-NOT-BOUND-TO-SESSION',
            'X-Idempotency-Key' => $idempotencyKey,
            'X-Bypass-Encryption' => 'true',
        ]);

        $response->assertUnauthorized()
            ->assertJsonPath('code', 'SESSION_INVALID');

        $this->assertNull(
            $response->headers->get('X-Idempotency-Hit'),
            'A cached financial response must never be returned before device authentication.'
        );
        $this->assertStringNotContainsString(
            'must-not-be-returned',
            $response->getContent()
        );
    }
    public function test_completed_idempotency_replay_cannot_bypass_tenant_permission(): void
    {
        $user = $this->createUserWithScope(RoleScope::NETWORK, [
            'role_id' => null,
            'user_full_name' => 'Permission Replay Attacker',
            'user_phone_number' => '78'.random_int(1000000, 9999999),
            'user_password' => bcrypt('Secret@123'),
            'status' => UserStatus::ACTIVE,
        ]);

        $auth = $this->createAuthenticatedSession($user);
        $idempotencyKey = 'permission-replay-'.bin2hex(random_bytes(12));
        $sessionId = $auth['headers']['X-Session-Id'];
        $cacheKey = 'idempotency:'.sha1(
            $sessionId.':POST:api/v1/expenses:'.$idempotencyKey
        );

        Cache::put($cacheKey, [
            'status' => 'completed',
            'status_code' => 201,
            'content' => json_encode([
                'success' => true,
                'data' => ['private_replay_marker' => 'must-not-be-returned'],
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Content-Type' => 'application/json'],
        ], 120);

        $response = $this->postJson('/api/v1/expenses', [
            'network_id' => 987654321,
            'items' => [
                ['item_statement' => 'Unauthorized permission replay', 'item_amount' => 1],
            ],
        ], [
            'X-Session-Id' => $sessionId,
            'X-Device-Uuid' => $auth['headers']['X-Device-Uuid'],
            'X-Idempotency-Key' => $idempotencyKey,
            'X-Bypass-Encryption' => 'true',
        ]);

        $response->assertForbidden();
        $this->assertNull($response->headers->get('X-Idempotency-Hit'));
        $this->assertStringNotContainsString('must-not-be-returned', $response->getContent());
    }

    public function test_completed_idempotency_replay_cannot_bypass_a_revoked_session(): void
    {
        $user = $this->createUserWithScope(RoleScope::NETWORK, [
            'role_id' => null,
            'user_full_name' => 'Revoked Session Replay Attacker',
            'user_phone_number' => '79'.random_int(1000000, 9999999),
            'user_password' => bcrypt('Secret@123'),
            'status' => UserStatus::ACTIVE,
        ]);

        $auth = $this->createAuthenticatedSession($user);
        $auth['session']->revoke();

        $idempotencyKey = 'revoked-session-replay-'.bin2hex(random_bytes(12));
        $sessionId = $auth['headers']['X-Session-Id'];
        $cacheKey = 'idempotency:'.sha1(
            $sessionId.':POST:api/v1/expenses:'.$idempotencyKey
        );

        Cache::put($cacheKey, [
            'status' => 'completed',
            'status_code' => 201,
            'content' => json_encode([
                'success' => true,
                'data' => ['private_replay_marker' => 'must-not-be-returned'],
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Content-Type' => 'application/json'],
        ], 120);

        $response = $this->postJson('/api/v1/expenses', [
            'network_id' => 987654321,
            'items' => [
                ['item_statement' => 'Revoked session replay attempt', 'item_amount' => 1],
            ],
        ], array_merge($auth['headers'], [
            'X-Idempotency-Key' => $idempotencyKey,
        ]));

        $response->assertUnauthorized()
            ->assertJsonPath('code', 'SESSION_INVALID');

        $this->assertNull($response->headers->get('X-Idempotency-Hit'));
        $this->assertStringNotContainsString('must-not-be-returned', $response->getContent());
    }

    public function test_completed_idempotency_replay_cannot_bypass_an_expired_session(): void
    {
        $user = $this->createUserWithScope(RoleScope::NETWORK, [
            'role_id' => null,
            'user_full_name' => 'Expired Session Replay Attacker',
            'user_phone_number' => '70'.random_int(1000000, 9999999),
            'user_password' => bcrypt('Secret@123'),
            'status' => UserStatus::ACTIVE,
        ]);

        $auth = $this->createAuthenticatedSession($user);
        $auth['session']->update([
            'expires_at' => now('Asia/Aden')->subMinute(),
        ]);

        $idempotencyKey = 'expired-session-replay-'.bin2hex(random_bytes(12));
        $sessionId = $auth['headers']['X-Session-Id'];
        $cacheKey = 'idempotency:'.sha1(
            $sessionId.':POST:api/v1/expenses:'.$idempotencyKey
        );

        Cache::put($cacheKey, [
            'status' => 'completed',
            'status_code' => 201,
            'content' => json_encode([
                'success' => true,
                'data' => ['private_replay_marker' => 'must-not-be-returned'],
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Content-Type' => 'application/json'],
        ], 120);

        $response = $this->postJson('/api/v1/expenses', [
            'network_id' => 987654321,
            'items' => [
                ['item_statement' => 'Expired session replay attempt', 'item_amount' => 1],
            ],
        ], array_merge($auth['headers'], [
            'X-Idempotency-Key' => $idempotencyKey,
        ]));

        $response->assertUnauthorized()
            ->assertJsonPath('code', 'SESSION_INVALID');

        $this->assertNull($response->headers->get('X-Idempotency-Hit'));
        $this->assertStringNotContainsString('must-not-be-returned', $response->getContent());
    }

}
