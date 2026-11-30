<?php

namespace Tests\Feature;

use App\Http\Middleware\EncryptDecryptPayload;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Tests\TestCase;

class SecurityAdversarialVerificationTest extends TestCase
{
    public function test_query_and_body_bypass_flags_never_skip_encryption_preflight(): void
    {
        $requests = [
            Request::create('/api/v1/private-resource?bypass_encryption=true', 'GET'),
            Request::create('/api/v1/private-resource', 'POST', [
                'bypass_encryption' => true,
                'skip_encryption' => true,
            ]),
        ];

        foreach ($requests as $request) {
            $downstreamExecuted = false;

            try {
                (new EncryptDecryptPayload())->handle(
                    $request,
                    function () use (&$downstreamExecuted) {
                        $downstreamExecuted = true;

                        return response()->json([
                            'success' => true,
                            'data' => ['must_not_escape' => true],
                        ]);
                    }
                );

                $this->fail('Query/body flags must not bypass encryption preflight.');
            } catch (InvalidArgumentException $exception) {
                $this->assertSame('خطأ في التشفير.', $exception->getMessage());
            }

            $this->assertFalse($downstreamExecuted);
        }
    }

    public function test_production_rejects_truthy_client_bypass_header_variants(): void
    {
        $application = app();
        $originalEnvironment = $application->environment();
        $application->detectEnvironment(fn () => 'production');

        try {
            foreach (['true', '1', 'yes', 'on', ' TRUE '] as $value) {
                $request = Request::create('/api/v1/private-resource', 'GET');
                $request->headers->set('X-Bypass-Encryption', $value);
                $downstreamExecuted = false;

                try {
                    (new EncryptDecryptPayload())->handle(
                        $request,
                        function () use (&$downstreamExecuted) {
                            $downstreamExecuted = true;

                            return response()->json([
                                'success' => true,
                                'data' => ['must_not_escape' => true],
                            ]);
                        }
                    );

                    $this->fail("Production accepted client bypass value: {$value}");
                } catch (InvalidArgumentException $exception) {
                    $this->assertSame('خطأ في التشفير.', $exception->getMessage());
                }

                $this->assertFalse($downstreamExecuted);
            }
        } finally {
            $application->detectEnvironment(fn () => $originalEnvironment);
        }
    }

    public function test_all_libsodium_low_order_curve25519_public_keys_are_rejected_before_downstream_execution(): void
    {
        // The seven canonical small-order encodings in libsodium's X25519
        // blocklist (u-coordinates, little-endian).
        $lowOrderKeys = [
            'order-4-zero' => str_repeat('00', 32),
            'order-1-one' => '01'.str_repeat('00', 31),
            'order-8-a' => 'e0eb7a7c3b41b8ae1656e3faf19fc46a'
                .'da098deb9c32b1fd866205165f49b800',
            'order-8-b' => '5f9c95bca3508c24b1d0b1559c83ef5b'
                .'04445cc4581c8e86d8224eddd09f1157',
            'order-2-p-minus-one' => 'ec'.str_repeat('ff', 30).'7f',
            'order-4-p' => 'ed'.str_repeat('ff', 30).'7f',
            'order-1-p-plus-one' => 'ee'.str_repeat('ff', 30).'7f',
        ];

        foreach ($lowOrderKeys as $label => $publicKeyHex) {
            $request = Request::create('/api/v1/private-resource', 'GET');
            $request->headers->set('X-Client-Public-Key', $publicKeyHex);
            $downstreamExecuted = false;

            try {
                (new EncryptDecryptPayload())->handle(
                    $request,
                    function () use (&$downstreamExecuted) {
                        $downstreamExecuted = true;

                        return response()->noContent();
                    }
                );

                $this->fail("Low-order Curve25519 key [{$label}] was accepted.");
            } catch (InvalidArgumentException $exception) {
                $this->assertSame(
                    'المفتاح العام للعميل غير صالح.',
                    $exception->getMessage(),
                    "Unexpected rejection reason for [{$label}]."
                );
            }

            $this->assertFalse(
                $downstreamExecuted,
                "The controller pipeline was reached for low-order key [{$label}]."
            );
        }

        // Positive control: a real libsodium-generated X25519 key must pass.
        $keyPair = sodium_crypto_box_keypair();
        $validPublicKey = sodium_crypto_box_publickey($keyPair);
        $request = Request::create('/api/v1/private-resource', 'GET');
        $request->headers->set('X-Client-Public-Key', bin2hex($validPublicKey));
        $downstreamExecuted = false;

        $response = (new EncryptDecryptPayload())->handle(
            $request,
            function () use (&$downstreamExecuted) {
                $downstreamExecuted = true;

                return response()->noContent();
            }
        );

        $this->assertTrue($downstreamExecuted);
        $this->assertSame(204, $response->getStatusCode());
    }

    public function test_file_stream_encryption_exemption_is_limited_to_get_and_head_file_routes(): void
    {
        foreach ([
            Request::create('/api/v1/files/public/logo.png', 'GET'),
            Request::create('/api/v1/files/signed/private/report.pdf', 'GET'),
            Request::create('/api/v1/files/public/logo.png', 'HEAD'),
        ] as $request) {
            $response = (new EncryptDecryptPayload())->handle(
                $request,
                fn () => response()->json([
                    'success' => true,
                    'data' => ['stream' => 'file-route'],
                ])
            );

            $this->assertSame(
                ['stream' => 'file-route'],
                $response->getData(true)['data']
            );
        }

        foreach ([
            Request::create('/api/v1/files/public/logo.png', 'POST'),
            Request::create('/api/v1/filesystem/public/logo.png', 'GET'),
        ] as $request) {
            $downstreamExecuted = false;

            try {
                (new EncryptDecryptPayload())->handle(
                    $request,
                    function () use (&$downstreamExecuted) {
                        $downstreamExecuted = true;

                        return response()->json([
                            'success' => true,
                            'data' => ['must_not_escape' => true],
                        ]);
                    }
                );

                $this->fail('Non-stream route/method must not inherit the file encryption exemption.');
            } catch (InvalidArgumentException $exception) {
                $this->assertSame('خطأ في التشفير.', $exception->getMessage());
            }

            $this->assertFalse($downstreamExecuted);
        }
    }
}
