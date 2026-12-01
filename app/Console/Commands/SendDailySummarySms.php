<?php

namespace App\Console\Commands;

use App\Enums\ScheduledTaskStatus;
use App\Enums\ScheduledTaskType;
use App\Enums\SmsMessageType;
use App\Interfaces\ScheduledTaskRunRepositoryInterface;
use App\Models\NetworkSmsSetting;
use App\Services\Support\SMSGateService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * أمر إرسال الملخص اليومي للمبيعات والمصروفات للشبكات المشتركة عبر SMS.
 */
class SendDailySummarySms extends Command
{
    protected $signature = 'reports:daily-summary-sms 
                            {--date= : Specific target date (YYYY-MM-DD)}
                            {--network= : Specific network ID}
                            {--force : Force sending even if already sent today}';

    protected $description = 'يرسل الملخص المالي اليومي للشبكات عبر SMSGate للشبكات المفعّلة للميزة';

    public function handle(
        SMSGateService $smsGateService,
        ScheduledTaskRunRepositoryInterface $taskRunRepository
    ): int {
        $now = Carbon::now('Asia/Aden');
        if ($this->option('force')) {
            $this->warn('خيار --force لا يتجاوز سجل منع التكرار؛ راجع سجل التسليم قبل أي إعادة يدوية.');
        }
        $dateInput = $this->option('date');
        $networkFilter = $this->option('network');

        $targetDate = ! empty($dateInput)
            ? Carbon::parse($dateInput, 'Asia/Aden')->toDateString()
            : $now->toDateString();

        $this->info("🚀 بدء معالجة الملخص المالي اليومي لتاريخ: {$targetDate}...");

        // جلب الشبكات النشطة التي قامت بتفعيل تنبيه الملخص اليومي
        $settingsQuery = NetworkSmsSetting::with('network')
            ->active()
            ->where('notify_daily_summary', true)
            ->whereHas('network', fn ($q) => $q->active());

        if ($networkFilter) {
            $settingsQuery->where('network_id', (int) $networkFilter);
        }

        $settings = $settingsQuery->get();

        if ($settings->isEmpty()) {
            $this->info('ℹ️ لا توجد شبكات مفعّلة لخاصية الملخص اليومي حالياً.');

            return 0;
        }

        $sentCount = 0;
        $failedCount = 0;
        $skippedCount = 0;

        foreach ($settings as $setting) {
            $network = $setting->network;
            if (! $network || ! $network->network_phone_number) {
                continue;
            }

            // لا نحجز الدورة إذا كانت سياسة SMS تمنع الإرسال قبل الوصول إلى المزود.
            $taskType = ScheduledTaskType::REPORTS_DAILY_SMS;
            $deliverySlot = 'daily-summary';
            if (! $smsGateService->smsAllowedFor($network->network_id, SmsMessageType::DAILY_SUMMARY)) {
                $skippedCount++;

                continue;
            }

            $leaseToken = $taskRunRepository->claimDeliverySlot(
                $taskType,
                $network->network_id,
                $targetDate,
                $deliverySlot
            );
            if ($leaseToken === null) {
                $skippedCount++;

                continue;
            }

            $providerAttempted = false;
            try {

            // تجميع العمليات المالية للشبكة في هذا اليوم عبر علاقات Eloquent
            $salesQuery = $network->saleInvoices()->whereDate('invoice_date', $targetDate);

            $salesTotal = (float) (clone $salesQuery)->sum('invoice_total_amount');
            $cashCollected = (float) (clone $salesQuery)->sum('paid_amount');
            $creditRemaining = (float) (clone $salesQuery)->sum('remaining_amount');
            $invoicesCount = (clone $salesQuery)->count();

            $expensesTotal = (float) $network->expenses()
                ->whereDate('expense_date', $targetDate)
                ->sum('expense_total_amount');

            $netCash = $cashCollected - $expensesTotal;

            $salesFormatted = number_format($salesTotal, 2);
            $cashFormatted = number_format($cashCollected, 2);
            $creditFormatted = number_format($creditRemaining, 2);
            $expensesFormatted = number_format($expensesTotal, 2);
            $netCashFormatted = number_format($netCash, 2);
            $formattedDate = Carbon::parse($targetDate, 'Asia/Aden')->locale('ar')->translatedFormat('l، j F Y');

            $message = "📊 الملخص اليومي لشبكة ({$network->network_name})\n"
                ."📅 التاريخ: {$formattedDate}\n"
                ."🧾 عدد الفواتير: {$invoicesCount}\n"
                ."💰 إجمالي المبيعات: {$salesFormatted} ر.ي\n"
                ."💵 النقد المحصل: {$cashFormatted} ر.ي\n"
                ."⏳ الآجل (المتبقي): {$creditFormatted} ر.ي\n"
                ."💸 إجمالي المصروفات: {$expensesFormatted} ر.ي\n"
                ."📈 صافي النقد اليومي: {$netCashFormatted} ر.ي";

                $providerAttempted = true;
                $success = $smsGateService->sendSms(
                    phoneNumbers: $network->network_phone_number,
                    message: $message,
                    priority: 2,
                    recipientId: $network->network_id,
                    messageType: SmsMessageType::DAILY_SUMMARY->value
                );

                $status = $success ? ScheduledTaskStatus::SENT : ScheduledTaskStatus::UNCERTAIN;

                $taskRunRepository->finishDeliverySlot(
                    taskType: $taskType,
                    networkId: $network->network_id,
                    targetDate: $targetDate,
                    scheduleSlot: $deliverySlot,
                    leaseToken: $leaseToken,
                    status: $status,
                    extra: [
                        'sales' => $salesTotal,
                        'cash_collected' => $cashCollected,
                        'credit_remaining' => $creditRemaining,
                        'expenses' => $expensesTotal,
                        'net_cash' => $netCash,
                        'invoices_count' => $invoicesCount,
                        'success' => $success,
                    ]
                );

                if ($status === ScheduledTaskStatus::SENT) {
                    $sentCount++;
                    $this->line("  ✔ تم إرسال ملخص شبكة: {$network->network_name}");
                } else {
                    $failedCount++;
                    $this->warn("  ✖ تعذر إرسال ملخص شبكة: {$network->network_name}");
                }
            } catch (\Throwable $e) {
                $taskRunRepository->finishDeliverySlot(
                    taskType: $taskType,
                    networkId: $network->network_id,
                    targetDate: $targetDate,
                    scheduleSlot: $deliverySlot,
                    leaseToken: $leaseToken,
                    status: $providerAttempted ? ScheduledTaskStatus::UNCERTAIN : ScheduledTaskStatus::FAILED,
                    extra: [
                        'error' => $e->getMessage(),
                        'reconciliation_required' => $providerAttempted,
                        'retryable_before_provider' => ! $providerAttempted,
                    ]
                );

                $failedCount++;
                $this->error("  ✖ خطأ في إرسال ملخص {$network->network_name}: ".$e->getMessage());
            }
        }

        $this->info("✅ اكتملت المهمة: تم إرسال {$sentCount} رسالة ملخص يومي، وتجاوز {$skippedCount} شبكة مرسلة مسبقاً.");

        return $failedCount > 0 ? self::FAILURE : self::SUCCESS;
    }
}
