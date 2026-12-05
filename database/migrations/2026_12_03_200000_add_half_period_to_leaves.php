<?php // leaves mein half_period jorti hai — aadhi chhutti subah (first_half) ya dopahar (second_half)

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * leaves mein half_period jorti hai — aadhi chhutti subah (first_half)
 * ya dopahar (second_half).
 */
return new class extends Migration
{
    /**
     * Half-day AM/PM (Panel P1, 2026-12-03): leaves.half_period batata
     * hai ke aadhi chhutti mein employee KIS half mein off hai — first_half
     * (subah) ya second_half (dopahar). Nullable: poore din ki chhutti
     * mein NULL hota hai. Guarded hai taake dobara run kabhi error na de.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('leaves', 'half_period')) {
            Schema::table('leaves', function (Blueprint $table) {
                $table->string('half_period', 20)->nullable()->after('half_day');
            });
        }
    }

    /**
     * leaves se half_period column wapas hata deti hai (sirf jab ho).
     */
    public function down(): void
    {
        if (Schema::hasColumn('leaves', 'half_period')) {
            Schema::table('leaves', function (Blueprint $table) {
                $table->dropColumn('half_period');
            });
        }
    }
};
