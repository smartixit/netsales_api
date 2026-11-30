<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

class EncryptDecryptPayload
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Only fixed, intentionally public endpoints bypass the application encryption layer.
        // A client-controlled header may disable encryption only for local debugging;
        // request body/query parameters are never trusted as a bypass control.
        $bypassHeader = strtolower(trim((string) $request->header('X-Bypass-Encryption', '')));
        $isTestingBypass = app()->environment('testing') && app()->runningUnitTests();
        $isLocalDebugBypass = app()->environment('local') && config('app.debug') === true;

        $isDevelopmentBypass = in_array($bypassHeader, ['true', '1', 'yes', 'on'], true)
            && ($isTestingBypass || $isLocalDebugBypass);

        $isFileStreamRequest = in_array($request->method(), ['GET', 'HEAD'], true)
            && $request->is('api/v1/files/*');

        $bypassEncryption = $request->isMethod('OPTIONS')
            || $isDevelopmentBypass
            || $isFileStreamRequest
            || $request->is('api/v1/security/public-keys')
            || $request->is('api/v1/system-settings/public')
            || $request->is('api/v1/auth/health-check')
            || $request->is('up');

        // 1. INBOUND DECRYPTION
        if (! $bypassEncryption && in_array($request->method(), ['POST', 'PUT', 'PATCH'], true)) {
            $input = $request->all();

            if (array_key_exists('payload', $input)) {
                $payload = $input['payload'];

                if (! is_string($payload) || trim($payload) === '') {
                    throw new InvalidArgumentException('حمولة التشفير غير صالحة.');
                }

                $decrypted = decryptData($payload);
                if ($decrypted === false) {
                    throw new InvalidArgumentException('تعذر فك تشفير حمولة الطلب.');
                }

                try {
                    $decoded = json_decode($decrypted, true, 512, JSON_THROW_ON_ERROR);
                } catch (\JsonException) {
                    throw new InvalidArgumentException('محتوى حمولة التشفير غير صالح.');
                }

                if (! is_array($decoded)) {
                    throw new InvalidArgumentException('محتوى حمولة التشفير غير صالح.');
                }

                if (array_key_exists('_client_public_key', $decoded)) {
                    $embeddedClientKey = $decoded['_client_public_key'];
                    if (! is_string($embeddedClientKey) || trim($embeddedClientKey) === '') {
                        throw new InvalidArgumentException('المفتاح العام للعميل غير صالح.');
                    }

                    $headerClientKey = $request->header('X-Client-Public-Key');
                    if ($headerClientKey !== null
                        && ! hash_equals(trim((string) $headerClientKey), trim($embeddedClientKey))) {
                        throw new InvalidArgumentException('مفتاح العميل العام غير متطابق بين الحمولة والترويسة.');
                    }

                    if ($headerClientKey === null) {
                        $request->headers->set('X-Client-Public-Key', trim($embeddedClientKey));
                    }

                    unset($decoded['_client_public_key']);
                }

                // Replace the encrypted envelope with its authenticated plaintext data.
                $request->replace($decoded);
            }
        }

        // Validate every non-bypassed request before entering controllers or the
        // idempotency layer. This prevents committed mutations followed by a
        // response-encryption failure, and rejects malformed keys before side effects.
        $clientPublicKey = null;
        if (! $bypassEncryption) {
            $headerValue = $request->header('X-Client-Public-Key');
            $clientPublicKey = is_string($headerValue) ? $headerValue : null;

            app(\App\Services\Support\AsymmetricCryptoService::class)
                ->validateClientPublicKey($clientPublicKey);
        }

        // 2. PROCESS REQUEST
        $response = $next($request);

        // 3. OUTBOUND ENCRYPTION
        if (! $bypassEncryption && $response instanceof JsonResponse) {
            $originalData = $response->getData(true);

            // Encrypt every non-null data value, including empty arrays, false,
            // and zero. Truthiness checks can accidentally leak plaintext data.
            if (is_array($originalData)
                && isset($originalData['success'])
                && array_key_exists('data', $originalData)
                && $originalData['data'] !== null) {
                try {
                    $jsonString = json_encode($originalData['data'], JSON_THROW_ON_ERROR);
                } catch (\JsonException $exception) {
                    throw new \RuntimeException(
                        'تعذر تجهيز استجابة API للتشفير الآمن.',
                        previous: $exception
                    );
                }

                $originalData['data'] = encryptData(
                    $jsonString,
                    $clientPublicKey
                );
                $response->setData($originalData);
            }
        }

        return $response;
    }
}
