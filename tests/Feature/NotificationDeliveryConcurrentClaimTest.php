<?php

namespace Tests\Feature;

use App\Services\NotificationDeliveryService;
use Symfony\Component\Process\Process;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NotificationDeliveryConcurrentClaimTest extends TestCase
{
    public function test_two_independent_workers_cannot_claim_the_same_external_delivery(): void
    {
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('This multi-process row-lock test requires MySQL.');
        }

        $deliveryKey = 'concurrent-worker-race-'.bin2hex(random_bytes(8));
        $channel = 'sms';

        DB::table('notification_deliveries')
            ->where('delivery_key', $deliveryKey)
            ->where('channel', $channel)
            ->delete();

        $script = <<<'PHP'
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
usleep(250000);
$service = $app->make(\App\Services\NotificationDeliveryService::class);
$token = $service->claim('__DELIVERY_KEY__', 'sms');
echo $token === null ? 'null' : (string) $token;
PHP;
        $script = str_replace('__DELIVERY_KEY__', $deliveryKey, $script);

        $processes = [
            new Process([PHP_BINARY, '-r', $script], base_path(), null, null, 30),
            new Process([PHP_BINARY, '-r', $script], base_path(), null, null, 30),
        ];

        try {
            foreach ($processes as $process) {
                $process->start();
            }

            $outputs = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
                $outputs[] = trim($process->getOutput());
            }

            sort($outputs);
            $this->assertSame(['1', 'null'], $outputs);
            $this->assertSame(1, DB::table('notification_deliveries')
                ->where('delivery_key', $deliveryKey)
                ->where('channel', $channel)
                ->where('status', 'processing')
                ->count());
        } finally {
            DB::table('notification_deliveries')
                ->where('delivery_key', $deliveryKey)
                ->where('channel', $channel)
                ->delete();
        }
    }
}
