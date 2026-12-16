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
        });

        Schema::table('pos_wallet_logs', function (Blueprint $table): void {
            $table->string('origin_type', 40)->default('LEGACY')->index()->after('transfer_id');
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

            // The only zero-value wallet posting is the POS credit-limit audit entry.
            DB::table($table)
                ->whereNull('transfer_id')
                ->where('log_amount', 0)
                ->update(['origin_type' => 'CREDIT_LIMIT_ADJUSTMENT']);
        }
    }

    public function down(): void
    {
        Schema::table('network_wallet_logs', function (Blueprint $table): void {
            $table->dropIndex(['origin_type']);
            $table->dropColumn('origin_type');
        });

        Schema::table('pos_wallet_logs', function (Blueprint $table): void {
            $table->dropIndex(['origin_type']);
            $table->dropColumn('origin_type');
        });
    }
};
