<?php

use App\Services\Billing\BillingDunningService;
use App\Services\Billing\BillingRenewalService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('billing:process-renewals {--limit= : Maximum due subscriptions per run}', function (BillingRenewalService $renewals) {
    $limit = $this->option('limit') !== null
        ? max(1, min(500, (int) $this->option('limit')))
        : (int) config('billing.renewal_batch_size', 100);
    $result = $renewals->processDueSubscriptions($limit);
    $this->info("تم إنشاء {$result['renewal_invoices_created']} فاتورة تجديد وإنهاء {$result['subscriptions_cancelled']} اشتراكاً عند نهاية الفترة.");
})->purpose('إصدار فواتير التجديد وتحويل التجارب المنتهية وفق دورة الاشتراك الجديدة');

Artisan::command('billing:process-dunning {--limit= : Maximum due dunning records per run}', function (BillingDunningService $dunning) {
    $limit = $this->option('limit') !== null
        ? max(1, min(500, (int) $this->option('limit')))
        : (int) config('billing.dunning_batch_size', 100);
    $result = $dunning->process($limit);
    $this->info("تم إدراج {$result['reminders_queued']} تذكيراً بالفواتير و{$result['renewal_alerts_queued']} تنبيهاً بالتجديد في Outbox وتعليق {$result['subscriptions_suspended']} اشتراكاً بعد انتهاء السماح.");
})->purpose('معالجة التذكيرات المالية وفترات السماح والتنبيهات');

// تعريف دوري واحد فقط. جميع المهام الفعلية ومواعيدها موجودة في ScheduledTaskType.
// يعمل هذا المشغل مع Cron عند توفره، ويعمل محرك النشاط من Middleware عند غيابه.
Schedule::command('schedule:catchup --max-slots=100')
    ->everyMinute()
    ->timezone('Asia/Aden')
    ->withoutOverlapping(35);
