<?php

namespace App\Services\Support;

use App\Mail\GenericNotificationMail;
use App\Services\SystemSettingService;
use Exception;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class EmailNotificationService
{
    protected SystemSettingService $systemSettingService;

    public function __construct(?SystemSettingService $systemSettingService = null)
    {
        $this->systemSettingService = $systemSettingService ?? app(SystemSettingService::class);
    }

    /**
     * التحقق من المفتاح السيادي لتفعيل أو تعطيل البريد الإلكتروني.
     */
    public function isEmailEnabled(): bool
    {
        return $this->systemSettingService->getBool('email_enabled', true);
    }

    /**
     * إرسال بريد إلكتروني باستخدام قالب notification.blade.php
     */
    public function sendEmail(
        string|array $recipients,
        string $subject,
        string $body,
        ?string $userName = null,
        ?string $ctaLink = null,
        array $extraData = []
    ): bool {
        if (! $this->isEmailEnabled()) {
            Log::info('EmailNotificationService: Sending skipped because email_enabled is false in system settings.');

            return false;
        }

        if (app()->runningUnitTests()) {
            Log::info('EmailNotification [Mocked]: Email sent to recipient(s).', [
                'subject' => $subject,
                'recipients' => $recipients,
            ]);

            return true;
        }

        $this->configureDynamicMailer();

        $toList = is_array($recipients) ? $recipients : [$recipients];
        $validEmails = array_filter(array_map('trim', $toList), fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL));

        if (empty($validEmails)) {
            Log::warning('EmailNotificationService: No valid recipient email addresses provided.');

            return false;
        }

        $appName = $this->systemSettingService->getString('app_name', config('app.name', 'NetSales | نظام مبيعات الشبكة'));
        $companyName = $this->systemSettingService->getString('app_company_name', 'Smartix Technology Solutions');

        $emailData = array_merge([
            'MessageTitle' => $subject,
            'MessageBody' => $body,
            'UserName' => $userName ?? 'عميلنا العزيز',
            'CTA_Link' => $ctaLink,
            'CompanyName' => $companyName,
            'AppName' => $appName,
        ], $extraData);

        try {
            Mail::to($validEmails)->send(new GenericNotificationMail($emailData));
            Log::info('EmailNotificationService: Email dispatched successfully.', [
                'subject' => $subject,
                'recipients_count' => count($validEmails),
            ]);

            return true;
        } catch (Exception $e) {
            Log::error('EmailNotificationService Exception: '.$e->getMessage(), [
                'subject' => $subject,
            ]);

            return false;
        }
    }

    /**
     * تطبيق إعدادات ناقل البريد من SystemSetting.
     *
     * mail_username و mail_password يصلان هنا بعد فك تشفيرهما بواسطة SystemSetting.
     */
    protected function configureDynamicMailer(): void
    {
        $mailer = strtolower(trim($this->systemSettingService->getString('mail_mailer', config('mail.default', 'log'))));
        $supportedMailers = ['smtp', 'sendmail', 'log'];
        if (! in_array($mailer, $supportedMailers, true)) {
            $mailer = (string) config('mail.default', 'log');
        }

        config(['mail.default' => $mailer]);

        if ($mailer !== 'smtp') {
            Mail::purge($mailer);

            return;
        }

        $host = $this->systemSettingService->getString('mail_host');
        $port = $this->systemSettingService->getInt('mail_port');
        $username = $this->systemSettingService->getString('mail_username');
        $password = $this->systemSettingService->getString('mail_password');
        $encryption = strtolower(trim($this->systemSettingService->getString('mail_encryption')));
        $fromAddress = $this->systemSettingService->getString('mail_from_address');
        $fromName = $this->systemSettingService->getString('mail_from_name');

        $scheme = match ($encryption) {
            'ssl' => 'smtps',
            'tls' => 'smtp',
            default => null,
        };

        $smtpConfig = [
            'url' => null,
            'scheme' => $scheme,
        ];

        if ($host !== '') {
            $smtpConfig['host'] = $host;
        }
        if ($port > 0) {
            $smtpConfig['port'] = $port;
        }
        if ($username !== '') {
            $smtpConfig['username'] = $username;
        }
        if ($password !== '') {
            $smtpConfig['password'] = $password;
        }

        config(['mail.mailers.smtp' => array_merge(config('mail.mailers.smtp', []), $smtpConfig)]);

        if ($fromAddress !== '') {
            config(['mail.from.address' => $fromAddress]);
        }
        if ($fromName !== '') {
            config(['mail.from.name' => $fromName]);
        }

        Mail::purge('smtp');
    }
}
