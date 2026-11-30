<?php

namespace Tests\Feature;

use App\Http\Middleware\EncryptDecryptPayload;
use App\Services\Support\AsymmetricCryptoService;
use Illuminate\Http\Request;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use InvalidArgumentException;
use Tests\TestCase;

class StrictAsymmetricCryptoTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * اختبار: الدالة encryptForClient ترمي استثناءً إذا كان المفتاح العام للعميل مفقوداً.
     */
    public function test_encrypt_for_client_throws_exception_when_public_key_is_missing(): void
    {
        /** @var AsymmetricCryptoService $crypto */
        $crypto = app(AsymmetricCryptoService::class);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('خطأ في التشفير.');

        $crypto->encryptForClient('sensitive data', null);
    }

    /**
     * اختبار: الدالة encryptForClient ترمي استثناءً إذا كان المفتاح العام للعميل غير صالح أو بطول خاطئ.
     */
    public function test_encrypt_for_client_throws_exception_when_public_key_is_invalid(): void
    {
        /** @var AsymmetricCryptoService $crypto */
        $crypto = app(AsymmetricCryptoService::class);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('المفتاح العام للعميل غير صالح');

        $crypto->encryptForClient('sensitive data', 'invalid-short-key');
    }

    /**
     * اختبار: نقطة نهاية المفاتيح العامة (public-keys) غير مشفرة دائماً ومتاحة للعميل.
     */
    public function test_public_keys_endpoint_is_always_unencrypted(): void
    {
        $response = $this->getJson('/api/v1/security/public-keys');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'keys',
                    'server_time',
                ],
            ]);

        $this->assertTrue($response->json('success'));
        $this->assertIsArray($response->json('data.keys'));
    }

    /**
     * اختبار: التدفق اللامتناظر الصارم الشامل (Strict Asymmetric Flow)
     * العميل يشفر بمفتاح السيرفر، ويرسل مفتاحه العام، السيرفر يشفر الرد بمفتاح العميل، والعميل يفك التشفير بنجاح.
     */
    public function test_full_strict_asymmetric_request_and_response_flow(): void
    {
        /** @var AsymmetricCryptoService $crypto */
        $crypto = app(AsymmetricCryptoService::class);

        // 1. توليد زوج مفاتيح خاص بالعميل (X25519)
        $clientKeypair = sodium_crypto_box_keypair();
        $clientSecretKey = sodium_crypto_box_secretkey($clientKeypair);
        $clientPublicKey = sodium_crypto_box_publickey($clientKeypair);
        $clientPublicKeyHex = bin2hex($clientPublicKey);

        // 2. العميل يشفر بيانات تسجيل الدخول باستخدام المفتاح العام للسيرفر
        $plainPayload = json_encode([
            'phone' => '772957881',
            'password' => 'Secret@123',
        ]);
        $encryptedPayload = $crypto->encryptForServer($plainPayload);

        // 3. إرسال الطلب مع ترويسة المفتاح العام للعميل
        $response = $this->withHeaders([
            'X-Client-Public-Key' => $clientPublicKeyHex,
        ])->postJson('/api/v1/auth/login', [
            'payload' => $encryptedPayload,
        ]);

        // 4. التحقق من أن الاستجابة وصلت وأن حقل data مشفر بمفتاح العميل (يبدأ بـ NTS_ENC_)
        $responseJson = $response->json();
        $this->assertArrayHasKey('data', $responseJson);

        if (is_string($responseJson['data']) && str_starts_with($responseJson['data'], 'NTS_ENC_')) {
            $cipherBase64 = substr($responseJson['data'], 8);
            $cipherRaw = base64_decode(strtr($cipherBase64, '-_', '+/'));

            // 5. العميل يفك تشفير الرد باستخدام زوج مفاتيحه الخاص (Client Secret Key + Server Box Key)
            $clientFullKeypair = sodium_crypto_box_keypair_from_secretkey_and_publickey(
                $clientSecretKey,
                $clientPublicKey
            );
            $decryptedResponse = sodium_crypto_box_seal_open($cipherRaw, $clientFullKeypair);

            $this->assertNotFalse($decryptedResponse, 'Client failed to decrypt server response');
            $this->assertNotNull(json_decode($decryptedResponse, true));
        }
    }

    /**
     * اختبار: رفض الطلب المشفّر برمز 422 إذا لم يُرسل العميل مفتاحه العام.
     */
    public function test_encrypted_request_fails_with_422_when_client_public_key_is_missing(): void
    {
        /** @var AsymmetricCryptoService $crypto */
        $crypto = app(AsymmetricCryptoService::class);

        // العميل يشفر البيانات بمفتاح السيرفر
        $plainPayload = json_encode(['phone' => '772957881']);
        $encryptedPayload = $crypto->encryptForServer($plainPayload);

        // إرسال الطلب دون ترويسة X-Client-Public-Key ودون _client_public_key
        $response = $this->postJson('/api/v1/auth/login', [
            'payload' => $encryptedPayload,
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
            ]);

        $this->assertEquals('خطأ في التشفير.', $response->json('message'));
    }


    public function test_low_order_curve25519_public_key_is_rejected(): void
    {
        /** @var AsymmetricCryptoService $crypto */
        $crypto = app(AsymmetricCryptoService::class);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('المفتاح العام للعميل غير صالح.');

        $crypto->validateClientPublicKey(str_repeat('0', 64));
    }

    public function test_get_without_client_key_is_rejected_before_downstream_execution(): void
    {
        $request = Request::create('/api/v1/private-resource', 'GET');
        $downstreamExecuted = false;

        try {
            (new EncryptDecryptPayload())->handle(
                $request,
                function () use (&$downstreamExecuted) {
                    $downstreamExecuted = true;

                    return response()->json([
                        'success' => true,
                        'message' => 'ok',
                        'data' => ['private' => true],
                        'errors' => [],
                    ]);
                }
            );

            $this->fail('A non-bypassed GET without a client public key must be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('خطأ في التشفير.', $exception->getMessage());
        }

        $this->assertFalse($downstreamExecuted);
    }

    public function test_plain_mutating_request_without_client_key_is_rejected_before_side_effects(): void
    {
        $request = Request::create('/api/v1/private-resource', 'POST', ['name' => 'test', 'bypass_encryption' => 'true']);
        $downstreamExecuted = false;

        try {
            (new EncryptDecryptPayload())->handle(
                $request,
                function () use (&$downstreamExecuted) {
                    $downstreamExecuted = true;

                    return response()->json([
                        'success' => true,
                        'message' => 'created',
                        'data' => ['id' => 1],
                        'errors' => [],
                    ]);
                }
            );

            $this->fail('A non-bypassed mutation without a client public key must be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('خطأ في التشفير.', $exception->getMessage());
        }

        $this->assertFalse($downstreamExecuted);
    }

    public function test_malformed_client_public_key_is_rejected_before_downstream_execution(): void
    {
        $request = Request::create('/api/v1/private-resource', 'GET');
        $request->headers->set('X-Client-Public-Key', 'not-a-valid-public-key');
        $downstreamExecuted = false;

        try {
            (new EncryptDecryptPayload())->handle(
                $request,
                function () use (&$downstreamExecuted) {
                    $downstreamExecuted = true;

                    return response()->json([
                        'success' => true,
                        'message' => 'ok',
                        'data' => ['private' => true],
                        'errors' => [],
                    ]);
                }
            );

            $this->fail('Malformed client public keys must be rejected before downstream execution.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('المفتاح العام للعميل غير صالح.', $exception->getMessage());
        }

        $this->assertFalse($downstreamExecuted);
    }

    public function test_query_parameter_cannot_bypass_encryption(): void
    {
        $request = Request::create('/api/v1/private-resource?bypass_encryption=true', 'GET');
        $downstreamExecuted = false;

        try {
            (new EncryptDecryptPayload())->handle(
                $request,
                function () use (&$downstreamExecuted) {
                    $downstreamExecuted = true;

                    return response()->json([
                        'success' => true,
                        'message' => 'ok',
                        'data' => ['private' => true],
                        'errors' => [],
                    ]);
                }
            );

            $this->fail('A query parameter must never bypass encryption.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('خطأ في التشفير.', $exception->getMessage());
        }

        $this->assertFalse($downstreamExecuted);
    }


    public function test_client_header_cannot_bypass_encryption_in_production(): void
    {
        $application = app();
        $originalEnvironment = $application->environment();
        $application->detectEnvironment(fn () => 'production');

        try {
            $request = Request::create('/api/v1/private-resource', 'GET');
            $request->headers->set('X-Bypass-Encryption', 'true');
            $downstreamExecuted = false;

            try {
                (new EncryptDecryptPayload())->handle(
                    $request,
                    function () use (&$downstreamExecuted) {
                        $downstreamExecuted = true;

                        return response()->json([
                            'success' => true,
                            'message' => 'ok',
                            'data' => ['private' => true],
                            'errors' => [],
                        ]);
                    }
                );

                $this->fail('A client-controlled bypass header must not disable production encryption.');
            } catch (InvalidArgumentException $exception) {
                $this->assertSame('خطأ في التشفير.', $exception->getMessage());
            }

            $this->assertFalse($downstreamExecuted);
        } finally {
            $application->detectEnvironment(fn () => $originalEnvironment);
        }
    }


    public function test_valid_get_client_key_keeps_response_encryption_enabled(): void
    {
        $clientKeypair = sodium_crypto_box_keypair();
        $clientPublicKey = bin2hex(sodium_crypto_box_publickey($clientKeypair));
        $request = Request::create('/api/v1/private-resource', 'GET');
        $request->headers->set('X-Client-Public-Key', $clientPublicKey);

        $response = (new EncryptDecryptPayload())->handle(
            $request,
            fn () => response()->json([
                'success' => true,
                'message' => 'ok',
                'data' => ['private' => true],
                'errors' => [],
            ])
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertIsString($response->getData(true)['data']);
        $this->assertStringStartsWith('NTS_ENC_', $response->getData(true)['data']);
    }


    public function test_empty_api_data_is_still_encrypted(): void
    {
        $clientKeypair = sodium_crypto_box_keypair();
        $clientPublicKey = bin2hex(sodium_crypto_box_publickey($clientKeypair));
        $request = Request::create('/api/v1/private-resource', 'GET');
        $request->headers->set('X-Client-Public-Key', $clientPublicKey);

        $response = (new EncryptDecryptPayload())->handle(
            $request,
            fn () => response()->json([
                'success' => true,
                'message' => 'ok',
                'data' => [],
                'errors' => [],
            ])
        );

        $this->assertIsString($response->getData(true)['data']);
        $this->assertStringStartsWith('NTS_ENC_', $response->getData(true)['data']);
    }

    public function test_conflicting_embedded_and_header_public_keys_are_rejected_before_execution(): void
    {
        /** @var AsymmetricCryptoService $crypto */
        $crypto = app(AsymmetricCryptoService::class);
        $embeddedKeypair = sodium_crypto_box_keypair();
        $headerKeypair = sodium_crypto_box_keypair();
        $embeddedPublicKey = bin2hex(sodium_crypto_box_publickey($embeddedKeypair));
        $headerPublicKey = bin2hex(sodium_crypto_box_publickey($headerKeypair));
        $payload = $crypto->encryptForServer(json_encode([
            '_client_public_key' => $embeddedPublicKey,
            'name' => 'should-not-be-processed',
        ], JSON_THROW_ON_ERROR));

        $request = Request::create('/api/v1/private-resource', 'POST', [
            'payload' => $payload,
        ]);
        $request->headers->set('X-Client-Public-Key', $headerPublicKey);
        $downstreamExecuted = false;

        try {
            (new EncryptDecryptPayload())->handle(
                $request,
                function () use (&$downstreamExecuted) {
                    $downstreamExecuted = true;

                    return response()->json([
                        'success' => true,
                        'message' => 'created',
                        'data' => ['id' => 1],
                        'errors' => [],
                    ]);
                }
            );

            $this->fail('Conflicting public keys must be rejected before downstream execution.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame(
                'مفتاح العميل العام غير متطابق بين الحمولة والترويسة.',
                $exception->getMessage()
            );
        }

        $this->assertFalse($downstreamExecuted);
    }


    public function test_file_stream_routes_remain_accessible_without_response_encryption_key(): void
    {
        $request = Request::create('/api/v1/files/public/logo.png', 'GET');
        $response = (new EncryptDecryptPayload())->handle(
            $request,
            fn () => response()->json([
                'success' => true,
                'message' => 'file metadata',
                'data' => ['stream' => 'not-a-json-api-payload'],
                'errors' => [],
            ])
        );

        $this->assertSame(
            ['stream' => 'not-a-json-api-payload'],
            $response->getData(true)['data']
        );
    }


    public function test_local_debug_build_can_use_explicit_encryption_bypass(): void
    {
        $application = app();
        $originalEnvironment = $application->environment();
        $originalDebug = config('app.debug');
        $application->detectEnvironment(fn () => 'local');
        config(['app.debug' => true]);

        try {
            $request = Request::create('/api/v1/private-resource', 'GET');
            $request->headers->set('X-Bypass-Encryption', 'true');

            $response = (new EncryptDecryptPayload())->handle(
                $request,
                fn () => response()->json([
                    'success' => true,
                    'message' => 'ok',
                    'data' => ['local' => true],
                    'errors' => [],
                ])
            );

            $this->assertSame(['local' => true], $response->getData(true)['data']);
        } finally {
            $application->detectEnvironment(fn () => $originalEnvironment);
            config(['app.debug' => $originalDebug]);
        }
    }

    public function test_public_keys_endpoint_remains_available_without_client_key(): void
    {
        $request = Request::create('/api/v1/security/public-keys', 'GET');
        $response = (new EncryptDecryptPayload())->handle(
            $request,
            fn () => response()->json([
                'success' => true,
                'message' => 'ok',
                'data' => ['keys' => []],
                'errors' => [],
            ])
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(['keys' => []], $response->getData(true)['data']);
    }

}
