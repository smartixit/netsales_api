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

    public function test_low_order_public_key_is_rejected_before_downstream_execution(): void
    {
        $request = Request::create('/api/v1/private-resource', 'GET');
        $request->headers->set('X-Client-Public-Key', str_repeat('0', 64));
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

            $this->fail('Low-order Curve25519 keys must be rejected before downstream execution.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('المفتاح العام للعميل غير صالح.', $exception->getMessage());
        }

        $this->assertFalse($downstreamExecuted);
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
