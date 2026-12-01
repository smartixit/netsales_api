<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->string('delivery_key', 100);
            $table->string('channel', 16);
            $table->string('status', 16)->default('processing');
            $table->unsignedInteger('lease_token')->default(1);
            $table->timestamp('locked_until')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->json('result')->nullable();
            $table->timestamps();
            $table->unique(['delivery_key', 'channel'], 'notification_delivery_key_channel_unique');
            $table->index(['status', 'locked_until'], 'notification_delivery_recovery_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_deliveries');
    }
};
