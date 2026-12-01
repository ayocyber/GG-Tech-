<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The naira has no automatic rate source, so it starts with a manual rate
     * (FCFA for 1 NGN, market rate on 1 December 2026) that staff keep up to date.
     */
    public function up(): void
    {
        if (DB::table('currencies')->where('code', 'NGN')->exists()) {
            DB::table('currencies')->where('code', 'NGN')->update(['is_enabled' => true]);

            return;
        }

        DB::table('currencies')->insert([
            'code' => 'NGN',
            'manual_rate' => 0.445323,
            'manual_updated_at' => now(),
            'is_enabled' => true,
            'position' => (int) DB::table('currencies')->max('position') + 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('currencies')->where('code', 'NGN')->delete();
    }
};
