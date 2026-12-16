<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('network_wallet_logs', function (Blueprint $table): void {
            $table->string('origin_type', 40)->default('LEGACY')->index()->after('transfer_id');
            $table->string('source_type', 40)->nullable()->after('origin_type');
            $table->unsignedBigInteger('source_id')->nullable()->after('source_type');
            $table->string('source_uuid', 64)->nullable()->after('source_id');
            $table->index(['source_type', 'source_id'], 'idx_network_wallet_log_source');
        });

        Schema::table('pos_wallet_logs', function (Blueprint $table): void {
            $table->string('origin_type', 40)->default('LEGACY')->index()->after('transfer_id');
            $table->string('source_type', 40)->nullable()->after('origin_type');
            $table->unsignedBigInteger('source_id')->nullable()->after('source_type');
            $table->string('source_uuid', 64)->nullable()->after('source_id');
            $table->index(['source_type', 'source_id'], 'idx_pos_wallet_log_source');
        });

        foreach (['network_wallet_logs', 'pos_wallet_logs'] as $table) {
            DB::table($table)
                ->whereNotNull('transfer_id')
                ->update(['origin_type' => 'TRANSFER']);

            DB::table($table)
                ->whereIn(
                    'transfer_id',
                    DB::table('wallet_transfers')
                        ->where('is_reversal', 1)
                        ->select('transfer_id')
                )
                ->update(['origin_type' => 'TRANSFER_REVERSAL']);
        }
    }

    public function down(): void
    {
        Schema::table('network_wallet_logs', function (Blueprint $table): void {
            $table->dropIndex('idx_network_wallet_log_source');
            $table->dropIndex(['origin_type']);
            $table->dropColumn([
                'origin_type',
                'source_type',
                'source_id',
                'source_uuid',
            ]);
        });

        Schema::table('pos_wallet_logs', function (Blueprint $table): void {
            $table->dropIndex('idx_pos_wallet_log_source');
            $table->dropIndex(['origin_type']);
            $table->dropColumn([
                'origin_type',
                'source_type',
                'source_id',
                'source_uuid',
            ]);
        });
    }
};
