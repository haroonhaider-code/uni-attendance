<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E1 (Haroon, 2026-12-06): biometric consent - fingerprint istemal
 * karne se pehle employee ki razamandi darj honi chahiye (GDPR
 * Art. 9 / PECA reference). Bina consent ke punch accept nahi hona
 * chahiye - ADMS ingestion ko Employee::hasBiometricConsent()
 * check karna hai (wahan ka enforcement ADMS branch mein hai).
 *
 * biometric_consent_at woh waqt hai jab consent di gayi thi;
 * consent wapas lene par dono saaf ho jate hain.
 */
return new class extends Migration
{
    public function up(): void
    {
        // L-13 (2026-12-07): hasColumn guards - har column sirf
        // tab add karo jab maujood na ho (dobara run ya partially
        // migrated DB par duplicate column error na de).
        Schema::table('employees', function (Blueprint $table) {
            if (! Schema::hasColumn('employees', 'biometric_consent')) {
                $table->boolean('biometric_consent')->default(false)->after('is_active');
            }
            if (! Schema::hasColumn('employees', 'biometric_consent_at')) {
                $table->timestamp('biometric_consent_at')->nullable()->after('biometric_consent');
            }
        });
    }

    public function down(): void
    {
        // Sirf wohi columns drop karo jo maujood hain.
        $drop = array_values(array_filter(
            ['biometric_consent', 'biometric_consent_at'],
            fn ($column) => Schema::hasColumn('employees', $column)
        ));

        if ($drop === []) {
            return;
        }

        Schema::table('employees', function (Blueprint $table) use ($drop) {
            $table->dropColumn($drop);
        });
    }
};
