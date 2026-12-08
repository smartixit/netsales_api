<?php

namespace Tests\Feature;

use App\Enums\NetworkStatus;
use App\Enums\RoleScope;
use App\Enums\UserStatus;
use App\Models\Directorate;
use App\Models\Governorate;
use App\Models\Network;
use App\Models\NetworkSmsSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class NetworkSmsSettingsOwnershipTest extends TestCase
{
    use DatabaseTransactions;

    /** @return array{int, int} */
    private function geographicIds(): array
    {
        $governorate = Governorate::query()->first()
            ?? Governorate::create(['governorate_name' => 'SMS Settings Governorate']);
        $directorate = Directorate::query()
            ->where('governorate_id', $governorate->governorate_id)
            ->first()
            ?? Directorate::create([
                'governorate_id' => $governorate->governorate_id,
                'directorate_name' => 'SMS Settings Directorate',
            ]);

        return [$governorate->governorate_id, $directorate->directorate_id];
    }

    private function createOwner(string $name): User
    {
        return $this->createUserWithScope(RoleScope::NETWORK, [
            'role_id' => null,
            'user_full_name' => $name.' '.uniqid(),
            'user_phone_number' => '7'.random_int(100000000, 999999999),
            'user_password' => bcrypt('password'),
            'status' => UserStatus::ACTIVE,
        ]);
    }

    private function createOwnedNetwork(User $owner, int $governorateId, int $directorateId): Network
    {
        return Network::create([
            'owner_id' => $owner->user_id,
            'network_name' => 'SMS Network '.uniqid(),
            'network_phone_number' => $owner->user_phone_number,
            'governorate_id' => $governorateId,
            'directorate_id' => $directorateId,
            'status' => NetworkStatus::ACTIVE,
        ]);
    }

    public function test_provider_overview_and_bulk_switch_are_scoped_to_owned_networks(): void
    {
        [$governorateId, $directorateId] = $this->geographicIds();
        $owner = $this->createOwner('SMS Provider');
        $otherOwner = $this->createOwner('Other SMS Provider');

        $first = $this->createOwnedNetwork($owner, $governorateId, $directorateId);
        $second = $this->createOwnedNetwork($owner, $governorateId, $directorateId);
        $withoutSettings = $this->createOwnedNetwork($owner, $governorateId, $directorateId);
        $other = $this->createOwnedNetwork($otherOwner, $governorateId, $directorateId);

        $firstSetting = NetworkSmsSetting::create([
            'network_id' => $first->network_id,
            'is_enabled' => true,
            'notify_receipt' => true,
            'use_custom_gateway' => true,
        ]);
        $secondSetting = NetworkSmsSetting::create([
            'network_id' => $second->network_id,
            'is_enabled' => true,
            'notify_payment' => true,
            'use_custom_gateway' => false,
        ]);
        $otherSetting = NetworkSmsSetting::create([
            'network_id' => $other->network_id,
            'is_enabled' => true,
            'notify_receipt' => true,
            'use_custom_gateway' => false,
        ]);

        $headers = $this->createAuthenticatedSession($owner)['headers'];
        $posUser = $this->createUserWithScope(RoleScope::POS, [
            'role_id' => null,
            'user_full_name' => 'POS User '.uniqid(),
            'user_phone_number' => '7'.random_int(100000000, 999999999),
            'user_password' => bcrypt('password'),
            'status' => UserStatus::ACTIVE,
        ]);
        $posHeaders = $this->createAuthenticatedSession($posUser)['headers'];

        $this->getJson('/api/v1/sms-settings', $posHeaders)->assertForbidden();

        $this->getJson('/api/v1/sms-settings', $headers)
            ->assertOk()
            ->assertJsonCount(3, 'data.networks')
            ->assertJsonPath('data.provider.enabled', false);

        // Reading a network with no settings must not create a row.
        $this->getJson("/api/v1/sms-settings/networks/{$withoutSettings->network_id}", $headers)
            ->assertOk()
            ->assertJsonPath('data.is_enabled', false)
            ->assertJsonPath('data.use_custom_gateway', true)
            ->assertJsonPath('data.effective_gateway', null);

        $this->assertDatabaseMissing('network_sms_settings', [
            'network_id' => $withoutSettings->network_id,
        ]);

        // A provider cannot inspect another provider's network.
        $this->getJson("/api/v1/sms-settings/networks/{$other->network_id}", $headers)
            ->assertForbidden();
        $this->putJson(
            "/api/v1/sms-settings/networks/{$other->network_id}",
            ['is_enabled' => false],
            $headers
        )->assertForbidden();

        // Gateway selection is a PLATFORM-owned policy, never a provider setting.
        $this->putJson(
            "/api/v1/sms-settings/networks/{$first->network_id}",
            ['use_custom_gateway' => false],
            $headers
        )->assertUnprocessable();
        $this->putJson(
            "/api/v1/sms-settings/networks/{$first->network_id}",
            ['use_custom_gateway' => true],
            $headers
        )->assertUnprocessable();
        $this->assertDatabaseHas('network_sms_settings', [
            'network_id' => $first->network_id,
            'use_custom_gateway' => true,
        ]);

        $this->putJson(
            "/api/v1/platform/sms-settings/networks/{$first->network_id}/gateway",
            ['use_custom_gateway' => false],
            $headers
        )->assertForbidden();
        $this->postJson(
            "/api/v1/sms-settings/networks/{$other->network_id}/test",
            ['phone_number' => '777123456'],
            $headers
        )->assertForbidden();

        $this->putJson('/api/v1/sms-settings/global', ['enabled' => false], $headers)
            ->assertOk()
            ->assertJsonPath('data.updated_networks', 3);

        $firstSetting->refresh();
        $secondSetting->refresh();
        $otherSetting->refresh();
        $withoutSettingsRow = NetworkSmsSetting::query()
            ->where('network_id', $withoutSettings->network_id)
            ->firstOrFail();

        $this->assertFalse((bool) $firstSetting->is_enabled);
        $this->assertFalse((bool) $secondSetting->is_enabled);
        $this->assertFalse((bool) $withoutSettingsRow->is_enabled);

        // The bulk switch changes only is_enabled, never the per-type preferences.
        $this->assertTrue((bool) $firstSetting->notify_receipt);
        $this->assertTrue((bool) $secondSetting->notify_payment);
        $this->assertTrue((bool) $otherSetting->is_enabled);
        $this->assertTrue((bool) $otherSetting->notify_receipt);

        $this->putJson('/api/v1/sms-settings/global', ['enabled' => true], $headers)
            ->assertOk();

        $firstSetting->refresh();
        $secondSetting->refresh();
        $otherSetting->refresh();
        $withoutSettingsRow->refresh();

        $this->assertTrue((bool) $firstSetting->is_enabled);
        $this->assertTrue((bool) $secondSetting->is_enabled);
        $this->assertTrue((bool) $withoutSettingsRow->is_enabled);
        $this->assertTrue((bool) $otherSetting->is_enabled);
    }

    public function test_gateway_test_uses_only_credentials_persisted_for_the_selected_network(): void
    {
        [$governorateId, $directorateId] = $this->geographicIds();
        $owner = $this->createOwner('SMS Gateway Test');
        $network = $this->createOwnedNetwork($owner, $governorateId, $directorateId);

        $setting = NetworkSmsSetting::create([
            'network_id' => $network->network_id,
            'is_enabled' => true,
            'notify_receipt' => false,
        ]);
        $setting->use_custom_gateway = true;
        $setting->save();

        $headers = $this->createAuthenticatedSession($owner)['headers'];
        $testEndpoint = "/api/v1/sms-settings/networks/{$network->network_id}/test";

        // Gateway fields sent to the test endpoint are deliberately ignored:
        // testing must read the persisted setting, never transient request data.
        $this->postJson($testEndpoint, [
            'phone_number' => '777123456',
            'base_url' => 'https://unsaved-gateway.example',
            'username' => 'unsaved-user',
            'password' => 'unsaved-password',
            'device_id' => 'unsaved-device',
        ], $headers)->assertUnprocessable();

        $this->assertDatabaseHas('network_sms_settings', [
            'network_id' => $network->network_id,
            'username' => null,
            'device_id' => null,
        ]);

        // The update endpoint persists the credentials and reports their
        // non-secret state; the password itself is never returned.
        $this->putJson("/api/v1/sms-settings/networks/{$network->network_id}", [
            'base_url' => 'https://saved-gateway.example',
            'username' => 'saved-user',
            'password' => 'saved-password',
            'device_id' => 'saved-device',
        ], $headers)
            ->assertOk()
            ->assertJsonPath('data.custom_gateway.base_url', 'https://saved-gateway.example')
            ->assertJsonPath('data.custom_gateway.username', 'saved-user')
            ->assertJsonPath('data.custom_gateway.has_password', true)
            ->assertJsonPath('data.custom_gateway.device_id', 'saved-device');

        $this->assertDatabaseHas('network_sms_settings', [
            'network_id' => $network->network_id,
            'username' => 'saved-user',
            'device_id' => 'saved-device',
        ]);
        $this->assertDatabaseMissing('network_sms_settings', [
            'network_id' => $network->network_id,
            'password' => 'saved-password',
        ]);

        $this->postJson($testEndpoint, [
            'phone_number' => '777123456',
        ], $headers)
            ->assertOk()
            ->assertJsonPath('data.network_id', $network->network_id)
            ->assertJsonPath('data.sent', true);
    }

}
