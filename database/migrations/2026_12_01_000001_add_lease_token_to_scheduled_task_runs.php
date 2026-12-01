<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scheduled_task_runs', function (Blueprint $table): void {
            $table->unsignedBigInteger('lease_token')->default(0)->after('locked_until');
        });
    }

    public function down(): void
    {
        Schema::table('scheduled_task_runs', function (Blueprint $table): void {
            $table->dropColumn('lease_token');
        });
    }
};
