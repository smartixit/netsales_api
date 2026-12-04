<?php

namespace Tests\Unit;

use App\Models\SystemSetting;
use Tests\TestCase;

class SystemSettingSecretEncryptionTest extends TestCase
{
    public function test_sensitive_setting_values_are_encrypted_at_rest_and_decrypted_on_read(): void
    {
        $setting = new SystemSetting();
        $setting->setting_key = 'smsgate_password';
        $setting->setting_value = 'sensitive-gateway-password';

        $storedValue = $setting->getAttributes()['setting_value'];

        $this->assertNotSame('sensitive-gateway-password', $storedValue);
        $this->assertSame('sensitive-gateway-password', $setting->setting_value);
    }

    public function test_sensitive_usernames_are_encrypted_at_rest(): void
    {
        $setting = new SystemSetting();
        $setting->setting_key = 'mail_username';
        $setting->setting_value = 'smtp-user';

        $this->assertNotSame('smtp-user', $setting->getAttributes()['setting_value']);
        $this->assertSame('smtp-user', $setting->setting_value);
    }

    public function test_non_sensitive_setting_values_keep_their_original_representation(): void
    {
        $setting = new SystemSetting();
        $setting->setting_key = 'firebase_token_cache_key';
        $setting->setting_value = 'fcm_v1_access_token';

        $this->assertSame('fcm_v1_access_token', $setting->getAttributes()['setting_value']);
        $this->assertSame('fcm_v1_access_token', $setting->setting_value);
    }
}
