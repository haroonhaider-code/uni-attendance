<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Team 2 adversarial review (2026-12-15): do bandishen.
 *
 * - session_version: har login session apne andar yeh number
 *   rakhti hai. Password / role / email badle to number barh jata
 *   hai aur purani sessions agli request par logout ho jati hain,
 *   SESSION_DRIVER chahe database ho, redis ho ya file. Pehle
 *   sirf sessions table ki rows delete hoti thin, jo redis/file
 *   driver par kuch NAHI karti thin - chori session zinda rehti.
 * - two_factor_last_used_timestep: aakhri qabool hue TOTP code
 *   ka time-step. Sirf aakhri code yaad rakhna kaafi NAHI tha,
 *   attacker current aur previous code alternate karke dono
 *   replay kar sakta tha. Ab is step se purana ya barabar code
 *   kabhi qabool NAHI hota.
 *
 * hasColumn guards: dobara run par duplicate column error na de.
 * Yeh migration koi data NAHI badalti, sirf do column jodti hai.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'session_version')) {
                $table->unsignedInteger('session_version')->default(0);
            }
            if (! Schema::hasColumn('users', 'two_factor_last_used_timestep')) {
                $table->unsignedBigInteger('two_factor_last_used_timestep')->nullable();
            }
        });
    }

    public function down(): void
    {
        $drop = array_values(array_filter(
            ['session_version', 'two_factor_last_used_timestep'],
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
