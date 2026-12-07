<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A1 (Haroon, 2026-12-06): two-factor authentication (TOTP) -
 * foundation. Admin/HR/IT ke accounts par doosri parat: password
 * leak hone par bhi authenticator app ka 6-digit code chahiye.
 *
 * - two_factor_secret: TOTP secret (User $casts 'encrypted' -
 *   kabhi plaintext DB mein nahi, kabhi $fillable mein nahi).
 * - two_factor_confirmed_at: jab code se confirm hua - sirf
 *   confirm hone ke baad challenge lagta hai. Bina confirm ke
 *   secret hone par koi challenge nahi (enrolment ke doran lockout
 *   nahi hota).
 * - two_factor_recovery_codes: 8 one-time codes ke SHA-256 hash
 *   (encrypted JSON) - phone kho jaye to in se login hota hai.
 *
 * Mandatory-for-admins abhi NAHI hai (Haroon ne abhi enroll nahi
 * kiya - force karne se woh khud lock ho jata). Enrolment opt-in
 * hai; mandatory enforcement alag step hai (Haroon ke enroll karne
 * ke baad).
 */
return new class extends Migration
{
    public function up(): void
    {
        // L-13 (2026-12-07): hasColumn guards - har column sirf
        // tab add karo jab maujood na ho (dobara run ya partially
        // migrated DB par duplicate column error na de).
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'two_factor_secret')) {
                $table->text('two_factor_secret')->nullable()->after('password');
            }
            if (! Schema::hasColumn('users', 'two_factor_recovery_codes')) {
                $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_secret');
            }
            if (! Schema::hasColumn('users', 'two_factor_confirmed_at')) {
                $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_recovery_codes');
            }
        });
    }

    public function down(): void
    {
        // Sirf wohi columns drop karo jo maujood hain.
        $drop = array_values(array_filter(
            ['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at'],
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
