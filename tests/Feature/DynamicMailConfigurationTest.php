<?php

namespace Tests\Feature;

use App\Services\Support\EmailNotificationService;
use App\Services\SystemSettingService;
use Illuminate\Support\Facades\Mail;
use Mockery;
use ReflectionMethod;
use Tests\TestCase;

class DynamicMailConfigurationTest extends TestCase
{
    public function test_ssl_settings_select_smtp_and_use_smtps_scheme(): void
    {
        config(['mail.default' => 'log']);

        $settings = Mockery::mock(SystemSettingService::class);
        $settings->shouldReceive('getString')->with('mail_mailer', 'log')->andReturn('smtp');
        $settings->shouldReceive('getString')->with('mail_host')->andReturn('smtp.example.test');
        $settings->shouldReceive('getInt')->with('mail_port')->andReturn(465);
        $settings->shouldReceive('getString')->with('mail_username')->andReturn('smtp-user');
        $settings->shouldReceive('getString')->with('mail_password')->andReturn('decrypted-password');
        $settings->shouldReceive('getString')->with('mail_encryption')->andReturn('ssl');
        $settings->shouldReceive('getString')->with('mail_from_address')->andReturn('sender@example.test');
        $settings->shouldReceive('getString')->with('mail_from_name')->andReturn('NetSales');

        Mail::shouldReceive('purge')->once()->with('smtp');

        $this->configureMailer(new EmailNotificationService($settings));

        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtp.example.test', config('mail.mailers.smtp.host'));
        $this->assertSame(465, config('mail.mailers.smtp.port'));
        $this->assertSame('smtp-user', config('mail.mailers.smtp.username'));
        $this->assertSame('decrypted-password', config('mail.mailers.smtp.password'));
        $this->assertSame('smtps', config('mail.mailers.smtp.scheme'));
        $this->assertNull(config('mail.mailers.smtp.url'));
        $this->assertSame('sender@example.test', config('mail.from.address'));
        $this->assertSame('NetSales', config('mail.from.name'));
    }

    public function test_tls_settings_use_starttls_smtp_scheme(): void
    {
        config(['mail.default' => 'log']);

        $settings = Mockery::mock(SystemSettingService::class);
        $settings->shouldReceive('getString')->with('mail_mailer', 'log')->andReturn('smtp');
        $settings->shouldReceive('getString')->with('mail_host')->andReturn('smtp.example.test');
        $settings->shouldReceive('getInt')->with('mail_port')->andReturn(587);
        $settings->shouldReceive('getString')->with('mail_username')->andReturn('smtp-user');
        $settings->shouldReceive('getString')->with('mail_password')->andReturn('decrypted-password');
        $settings->shouldReceive('getString')->with('mail_encryption')->andReturn('tls');
        $settings->shouldReceive('getString')->with('mail_from_address')->andReturn('');
        $settings->shouldReceive('getString')->with('mail_from_name')->andReturn('');

        Mail::shouldReceive('purge')->once()->with('smtp');

        $this->configureMailer(new EmailNotificationService($settings));

        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtp', config('mail.mailers.smtp.scheme'));
        $this->assertSame(587, config('mail.mailers.smtp.port'));
    }

    public function test_non_smtp_mailer_is_selected_without_overwriting_smtp_credentials(): void
    {
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.username' => 'existing-smtp-user',
        ]);

        $settings = Mockery::mock(SystemSettingService::class);
        $settings->shouldReceive('getString')->with('mail_mailer', 'smtp')->andReturn('log');

        Mail::shouldReceive('purge')->once()->with('log');

        $this->configureMailer(new EmailNotificationService($settings));

        $this->assertSame('log', config('mail.default'));
        $this->assertSame('existing-smtp-user', config('mail.mailers.smtp.username'));
    }

    private function configureMailer(EmailNotificationService $service): void
    {
        $method = new ReflectionMethod($service, 'configureDynamicMailer');
        $method->setAccessible(true);
        $method->invoke($service);
    }
}
