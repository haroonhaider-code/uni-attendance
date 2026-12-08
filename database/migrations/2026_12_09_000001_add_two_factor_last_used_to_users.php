<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * R10 (red team, 2026-12-09): TOTP code dobara istemal nahi hona
 * chahiye - ek code ek login ke liye hai, window ke andar bhi.
 *
 * - two_factor_last_used_code: aakhri istemal hone wala 6-digit
 *   code (plaintext, secret NAHI - code khud 30 second mein
 *   bekar ho jata hai).
 * - two_factor_last_used_at: woh code kab istemal hua - 120
 *   second ke andar wohi code dobara aaye to reject hota hai.
 *   Window ±1 step hai (3 x 30 second = 90 second), is liye
 *   120 second kaafi hai, aur us ke baad wohi digits dobara
 *   aayein to naya timestep samjha jata hai.
 *
 * hasColumn guards (L-13 pattern): dobara run ya partially
 * migrated DB par duplicate column error na de.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'two_factor_last_used_code')) {
                $table->string('two_factor_last_used_code', 10)->nullable()->after('two_factor_confirmed_at');
            }
            if (! Schema::hasColumn('users', 'two_factor_last_used_at')) {
                $table->timestamp('two_factor_last_used_at')->nullable()->after('two_factor_last_used_code');
            }
        });
    }

    public function down(): void
    {
        $drop = array_values(array_filter(
            ['two_factor_last_used_code', 'two_factor_last_used_at'],
            fn ($column) => Schema::hasColumn('users', $column)
        ));

        if ($drop === []) {
            return;
        }

        Schema::table('users', function (Blueprint $table) use ($drop) {
            $table->dropColumn($drop);
        });
    }
};
