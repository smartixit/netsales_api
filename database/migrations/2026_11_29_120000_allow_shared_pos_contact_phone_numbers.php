<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos', function (Blueprint $table): void {
            // A user's phone is the shared contact number copied to each POS
            // they own; it is not a unique POS or account identifier.
            $table->dropUnique('uq_pos_phone_number');
        });
    }

    public function down(): void
    {
        $hasDuplicatePhoneNumbers = DB::table('pos')
            ->select('pos_phone_number')
            ->groupBy('pos_phone_number')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasDuplicatePhoneNumbers) {
            throw new \\RuntimeException(
                'Cannot restore unique POS phone numbers while multiple POS entities share an owner contact number.'
            );
        }

        Schema::table('pos', function (Blueprint $table): void {
            $table->unique('pos_phone_number', 'uq_pos_phone_number');
        });
    }
};
