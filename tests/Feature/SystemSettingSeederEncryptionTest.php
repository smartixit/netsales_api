<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SystemSettingSeederEncryptionTest extends TestCase
{
    use DatabaseTransactions;

    public function test_smsgate_seeded_credentials_are_preserved_and_encrypted_at_rest(): void
    {
        $this->seed(SystemSettingSeeder::class);

        foreach (['smsgate_username', 'smsgate_password', 'smsgate_device_id', 'mail_username', 'mail_password', 'google_drive_client_secret'] as $key) {
            $storedValue = DB::table('system_settings')
                ->where('setting_key', $key)
                ->value('setting_value');

            $this->assertIsString($storedValue);
            $this->assertNotSame('', $storedValue);

            $decryptedValue = Crypt::decryptString($storedValue);
            $setting = SystemSetting::query()->byKey($key)->firstOrFail();

            $this->assertNotSame($decryptedValue, $storedValue);
            $this->assertSame($decryptedValue, $setting->setting_value);
        }

        $this->assertSame(
            'cloud',
            SystemSetting::query()->byKey('smsgate_server_type')->firstOrFail()->setting_value
        );
    }
}
