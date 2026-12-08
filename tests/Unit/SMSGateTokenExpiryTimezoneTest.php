<?php

namespace Tests\Unit;

use App\Interfaces\NetworkSmsSettingRepositoryInterface;
use App\Interfaces\SystemSettingRepositoryInterface;
use App\Interfaces\UserRepositoryInterface;
use App\Models\NetworkSmsSetting;
use App\Services\Support\SMSGateService;
use App\Services\SystemSettingService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SMSGateTokenExpiryTimezoneTest extends TestCase
{
    private string $originalPhpTimezone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalPhpTimezone = date_default_timezone_get();
        date_default_timezone_set('America/Los_Angeles');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->originalPhpTimezone);
        parent::tearDown();
    }

    private function service(NetworkSmsSettingRepositoryInterface $networkRepository): SMSGateService
    {
        return new SMSGateService(
            customConfig: ['base_url' => 'https://api.sms-gate.app'],
            systemSettingService: $this->createMock(SystemSettingService::class),
            networkSmsSettingRepository: $networkRepository,
            systemSettingRepository: $this->createMock(SystemSettingRepositoryInterface::class),
            userRepository: $this->createMock(UserRepositoryInterface::class),
        );
    }

    public function test_refresh_converts_provider_expiry_to_database_timezone_and_keeps_runtime_offset(): void
    {
        config()->set('app.timezone', 'Asia/Aden');
        config()->set('database.default', 'mysql');
        config()->set('database.connections.mysql.timezone', '+03:00');

        $expiresAtUtc = Carbon::now('UTC')->addHour()->startOfSecond();
        $providerExpiry = $expiresAtUtc->copy()->utc()->format('Y-m-d\TH:i:s\Z');
        $expectedDatabaseExpiry = $expiresAtUtc->copy()
            ->setTimezone('+03:00')
            ->format('Y-m-d H:i:s');

        Http::fake([
            'https://api.sms-gate.app/3rdparty/v1/auth/token/refresh' => Http::response([
                'access_token' => 'new-access-token',
                'refresh_token' => 'new-refresh-token',
                'expires_at' => $providerExpiry,
            ], 200),
        ]);

        $networkRepository = $this->createMock(NetworkSmsSettingRepositoryInterface::class);
        $networkRepository->expects($this->once())
            ->method('updateOrCreateForNetwork')
            ->with(41, $this->callback(
                fn (array $data): bool => $data['token_expires_at'] === $expectedDatabaseExpiry
                    && $data['api_token'] === 'new-access-token'
                    && $data['refresh_token'] === 'new-refresh-token'
            ))
            ->willReturn(new NetworkSmsSetting());

        $service = $this->service($networkRepository);
        $settings = [
            'base_url' => 'https://api.sms-gate.app',
            'api_token' => 'old-access-token',
            'refresh_token' => 'old-refresh-token',
            'token_expires_at' => '2000-01-01T00:00:00+00:00',
        ];

        $this->assertTrue($service->ensureValidToken($settings, 'network', 41));
        $this->assertSame('new-access-token', $settings['api_token']);
        $this->assertSame('new-refresh-token', $settings['refresh_token']);
        $this->assertSame(
            $expiresAtUtc->timestamp,
            Carbon::parse($settings['token_expires_at'])->timestamp
        );

        // A row read back from MySQL must expose an explicit offset to the token validator.
        $setting = new NetworkSmsSetting([
            'token_expires_at' => $expectedDatabaseExpiry,
        ]);
        $gatewayConfig = $setting->toGatewayConfigArray();

        $this->assertSame(
            $expiresAtUtc->timestamp,
            Carbon::parse($gatewayConfig['token_expires_at'])->timestamp
        );
        $this->assertStringContainsString('+00:00', $gatewayConfig['token_expires_at']);
    }

    public function test_refresh_does_not_mutate_or_report_new_credentials_when_persistence_fails(): void
    {
        Http::fake([
            'https://api.sms-gate.app/3rdparty/v1/auth/token/refresh' => Http::response([
                'access_token' => 'new-access-token',
                'refresh_token' => 'new-refresh-token',
                'expires_at' => Carbon::now('UTC')->addHour()->toIso8601ZuluString(),
            ], 200),
        ]);

        $networkRepository = $this->createMock(NetworkSmsSettingRepositoryInterface::class);
        $networkRepository->expects($this->once())
            ->method('updateOrCreateForNetwork')
            ->with(41, $this->isType('array'))
            ->willThrowException(new \RuntimeException('Database write failed.'));

        $service = $this->service($networkRepository);
        $settings = [
            'base_url' => 'https://api.sms-gate.app',
            'api_token' => 'old-access-token',
            'refresh_token' => 'old-refresh-token',
            'token_expires_at' => '2000-01-01T00:00:00+00:00',
        ];

        $this->assertFalse($service->ensureValidToken($settings, 'network', 41));
        $this->assertSame('old-access-token', $settings['api_token']);
        $this->assertSame('old-refresh-token', $settings['refresh_token']);
        $this->assertSame('2000-01-01T00:00:00+00:00', $settings['token_expires_at']);
    }
}
