<?php

namespace Tests\Unit;

use App\Enums\SmsMessageType;
use App\Interfaces\NetworkSmsSettingRepositoryInterface;
use App\Interfaces\SystemSettingRepositoryInterface;
use App\Interfaces\UserRepositoryInterface;
use App\Models\NetworkSmsSetting;
use App\Services\Support\SMSGateService;
use App\Services\SystemSettingService;
use Tests\TestCase;

class SMSGateGatewayResolutionTest extends TestCase
{
    /**
     * Build a setting with protected policy attributes assigned explicitly,
     * matching the production rule that gateway mode is not mass assignable.
     *
     * @param array<string, mixed> $attributes
     */
    private function networkSetting(array $attributes): NetworkSmsSetting
    {
        $useCustomGateway = $attributes['use_custom_gateway'] ?? null;
        unset($attributes['use_custom_gateway']);

        $setting = new NetworkSmsSetting($attributes);
        if ($useCustomGateway !== null) {
            $setting->use_custom_gateway = (bool) $useCustomGateway;
        }

        return $setting;
    }

    private function gatewayFor(NetworkSmsSetting $setting): SMSGateService
    {
        $networkSettings = $this->createMock(NetworkSmsSettingRepositoryInterface::class);
        $networkSettings->method('findByNetworkId')
            ->with(41)
            ->willReturn($setting);

        return new SMSGateService(
            customConfig: [
                'server_type' => 'cloud',
                'base_url' => 'https://system-gateway.example',
                'auth_type' => 'bearer',
                'api_token' => 'system-token',
            ],
            systemSettingService: $this->createMock(SystemSettingService::class),
            networkSmsSettingRepository: $networkSettings,
            systemSettingRepository: $this->createMock(SystemSettingRepositoryInterface::class),
            userRepository: $this->createMock(UserRepositoryInterface::class),
        );
    }

    public function test_network_uses_system_gateway_when_custom_gateway_is_disabled(): void
    {
        $service = $this->gatewayFor($this->networkSetting([
            'network_id' => 41,
            'use_custom_gateway' => false,
        ]));

        [$config, $ownerType, $ownerId] = $service->resolveGatewaySettings(
            41,
            SmsMessageType::RECEIPT
        );

        $this->assertSame('system', $ownerType);
        $this->assertNull($ownerId);
        $this->assertSame('https://system-gateway.example', $config['base_url']);
        $this->assertSame('system-token', $config['api_token']);
    }

    public function test_missing_network_settings_never_authorize_the_system_gateway(): void
    {
        $networkSettings = $this->createMock(NetworkSmsSettingRepositoryInterface::class);
        $networkSettings->method('findByNetworkId')
            ->with(41)
            ->willReturn(null);

        $service = new SMSGateService(
            customConfig: [
                'base_url' => 'https://system-gateway.example',
                'api_token' => 'system-token',
            ],
            systemSettingService: $this->createMock(SystemSettingService::class),
            networkSmsSettingRepository: $networkSettings,
            systemSettingRepository: $this->createMock(SystemSettingRepositoryInterface::class),
            userRepository: $this->createMock(UserRepositoryInterface::class),
        );

        [$config, $ownerType, $ownerId] = $service->resolveGatewaySettings(
            41,
            SmsMessageType::RECEIPT
        );

        $this->assertNull($config);
        $this->assertSame('none', $ownerType);
        $this->assertNull($ownerId);
    }

    public function test_network_uses_its_custom_gateway_when_explicitly_selected(): void
    {
        $service = $this->gatewayFor($this->networkSetting([
            'network_id' => 41,
            'use_custom_gateway' => true,
            'base_url' => 'https://network-gateway.example',
            'username' => 'network-user',
            'password' => 'network-password',
        ]));

        [$config, $ownerType, $ownerId] = $service->resolveGatewaySettings(
            41,
            SmsMessageType::RECEIPT
        );

        $this->assertSame('network', $ownerType);
        $this->assertSame(41, $ownerId);
        $this->assertSame('https://network-gateway.example', $config['base_url']);
        $this->assertSame('network-user', $config['username']);
        $this->assertSame('network-password', $config['password']);
    }

    public function test_selected_but_unconfigured_custom_gateway_never_falls_back_to_system(): void
    {
        $service = $this->gatewayFor($this->networkSetting([
            'network_id' => 41,
            'use_custom_gateway' => true,
        ]));

        [$config, $ownerType, $ownerId] = $service->resolveGatewaySettings(
            41,
            SmsMessageType::RECEIPT
        );

        $this->assertSame('network', $ownerType);
        $this->assertSame(41, $ownerId);
        $this->assertSame('https://api.sms-gate.app', $config['base_url']);
        $this->assertNull($config['api_token']);
        $this->assertNull($config['username']);
    }


    public function test_expired_gateway_token_without_refresh_or_basic_credentials_is_rejected(): void
    {
        $service = $this->gatewayFor($this->networkSetting([
            'network_id' => 41,
            'use_custom_gateway' => true,
        ]));

        $settings = [
            'api_token' => 'expired-token',
            'token_expires_at' => '2000-01-01 00:00:00',
            'refresh_token' => null,
            'username' => null,
            'password' => null,
        ];

        $this->assertFalse($service->ensureValidToken($settings, 'network', 41));
    }

    public function test_sovereign_messages_always_use_the_system_gateway(): void
    {
        $service = $this->gatewayFor($this->networkSetting([
            'network_id' => 41,
            'use_custom_gateway' => true,
            'base_url' => 'https://network-gateway.example',
        ]));

        [$config, $ownerType, $ownerId] = $service->resolveGatewaySettings(
            41,
            SmsMessageType::OTP
        );

        $this->assertSame('system', $ownerType);
        $this->assertNull($ownerId);
        $this->assertSame('https://system-gateway.example', $config['base_url']);
    }

    public function test_platform_emergency_switch_blocks_sovereign_messages(): void
    {
        $platformSettings = $this->createMock(SystemSettingService::class);
        $platformSettings->expects($this->once())
            ->method('getBool')
            ->with('sms_enabled', true)
            ->willReturn(false);

        $service = new SMSGateService(
            customConfig: ['base_url' => 'https://system-gateway.example'],
            systemSettingService: $platformSettings,
            networkSmsSettingRepository: $this->createMock(NetworkSmsSettingRepositoryInterface::class),
            systemSettingRepository: $this->createMock(SystemSettingRepositoryInterface::class),
            userRepository: $this->createMock(UserRepositoryInterface::class),
        );

        $this->assertFalse($service->smsAllowedFor(41, SmsMessageType::OTP));
    }

    public function test_sovereign_messages_bypass_network_switches_but_not_platform_switch(): void
    {
        $platformSettings = $this->createMock(SystemSettingService::class);
        $platformSettings->expects($this->once())
            ->method('getBool')
            ->with('sms_enabled', true)
            ->willReturn(true);

        $service = new SMSGateService(
            customConfig: ['base_url' => 'https://system-gateway.example'],
            systemSettingService: $platformSettings,
            networkSmsSettingRepository: $this->createMock(NetworkSmsSettingRepositoryInterface::class),
            systemSettingRepository: $this->createMock(SystemSettingRepositoryInterface::class),
            userRepository: $this->createMock(UserRepositoryInterface::class),
        );

        $this->assertTrue($service->smsAllowedFor(41, SmsMessageType::OTP));
    }

    public function test_enabled_network_without_custom_gateway_is_allowed_through_system_gateway(): void
    {
        $networkSetting = $this->networkSetting([
            'network_id' => 41,
            'is_enabled' => true,
            'notify_receipt' => true,
            'use_custom_gateway' => false,
        ]);
        $networkSettings = $this->createMock(NetworkSmsSettingRepositoryInterface::class);
        $networkSettings->expects($this->exactly(2))
            ->method('findByNetworkId')
            ->with(41)
            ->willReturn($networkSetting);
        $platformSettings = $this->createMock(SystemSettingService::class);
        $platformSettings->method('getBool')
            ->with('sms_enabled', true)
            ->willReturn(true);

        $service = new SMSGateService(
            customConfig: [
                'base_url' => 'https://system-gateway.example',
                'api_token' => 'system-token',
            ],
            systemSettingService: $platformSettings,
            networkSmsSettingRepository: $networkSettings,
            systemSettingRepository: $this->createMock(SystemSettingRepositoryInterface::class),
            userRepository: $this->createMock(UserRepositoryInterface::class),
        );

        $this->assertTrue($service->smsAllowedFor(41, SmsMessageType::RECEIPT));

        [$config, $ownerType, $ownerId] = $service->resolveGatewaySettings(
            41,
            SmsMessageType::RECEIPT
        );

        $this->assertSame('system', $ownerType);
        $this->assertNull($ownerId);
        $this->assertSame('https://system-gateway.example', $config['base_url']);
    }



    public function test_gateway_test_bypasses_message_type_but_still_requires_network_activation(): void
    {
        $disabledTypeSetting = $this->networkSetting([
            'network_id' => 41,
            'is_enabled' => true,
            'notify_receipt' => false,
            'use_custom_gateway' => false,
        ]);
        $networkSettings = $this->createMock(NetworkSmsSettingRepositoryInterface::class);
        $networkSettings->expects($this->once())
            ->method('findByNetworkId')
            ->with(41)
            ->willReturn($disabledTypeSetting);
        $platformSettings = $this->createMock(SystemSettingService::class);
        $platformSettings->method('getBool')
            ->with('sms_enabled', true)
            ->willReturn(true);

        $service = new SMSGateService(
            customConfig: ['base_url' => 'https://system-gateway.example'],
            systemSettingService: $platformSettings,
            networkSmsSettingRepository: $networkSettings,
            systemSettingRepository: $this->createMock(SystemSettingRepositoryInterface::class),
            userRepository: $this->createMock(UserRepositoryInterface::class),
        );

        $this->assertTrue(
            $service->smsAllowedFor(41, SmsMessageType::RECEIPT, bypassMessageTypePolicy: true)
        );
    }

    public function test_gateway_test_does_not_bypass_disabled_network(): void
    {
        $disabledNetworkSetting = $this->networkSetting([
            'network_id' => 41,
            'is_enabled' => false,
            'notify_receipt' => false,
            'use_custom_gateway' => false,
        ]);
        $networkSettings = $this->createMock(NetworkSmsSettingRepositoryInterface::class);
        $networkSettings->expects($this->once())
            ->method('findByNetworkId')
            ->with(41)
            ->willReturn($disabledNetworkSetting);
        $platformSettings = $this->createMock(SystemSettingService::class);
        $platformSettings->method('getBool')
            ->with('sms_enabled', true)
            ->willReturn(true);

        $service = new SMSGateService(
            customConfig: ['base_url' => 'https://system-gateway.example'],
            systemSettingService: $platformSettings,
            networkSmsSettingRepository: $networkSettings,
            systemSettingRepository: $this->createMock(SystemSettingRepositoryInterface::class),
            userRepository: $this->createMock(UserRepositoryInterface::class),
        );

        $this->assertFalse(
            $service->smsAllowedFor(41, SmsMessageType::RECEIPT, bypassMessageTypePolicy: true)
        );
    }


}
