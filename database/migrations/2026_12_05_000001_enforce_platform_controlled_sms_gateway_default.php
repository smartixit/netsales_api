<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Enforce the platform-owned gateway policy for existing and future networks.
     *
     * Before this policy existed, network owners could submit this flag. Therefore
     * an existing false value cannot be treated as an explicit platform approval.
     */
    public function up(): void
    {
        Schema::table('network_sms_settings', function (Blueprint $table): void {
            $table->boolean('use_custom_gateway')->default(true)->change();
        });

        DB::table('network_sms_settings')
            ->where('use_custom_gateway', false)
            ->update(['use_custom_gateway' => true]);
    }

    /**
     * Intentionally irreversible: reverting to the old false default would
     * silently re-authorize the shared platform gateway for newly created rows.
     */
    public function down(): void
    {
        // Keep the security invariant when rolling back application code.
    }
};
