<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('request_items', function (Blueprint $table): void {
            $table->boolean('is_custom_discount')->nullable()->after('item_discount');
        });

        Schema::table('sale_invoice_items', function (Blueprint $table): void {
            $table->boolean('is_custom_discount')->nullable()->after('item_discount');
        });
    }

    public function down(): void
    {
        Schema::table('sale_invoice_items', function (Blueprint $table): void {
            $table->dropColumn('is_custom_discount');
        });

        Schema::table('request_items', function (Blueprint $table): void {
            $table->dropColumn('is_custom_discount');
        });
    }
};
