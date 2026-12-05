<?php // attendance_punches par punch_time index lagati hai — date/month ki list tez ho

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * attendance_punches par punch_time index lagati hai — date/month ki list tez ho.
 */
return new class extends Migration
{
    /**
     * attendance_punches par punch_time index lagati hai (sirf jab na ho).
     */
    public function up(): void
    {
        // TEAM 2 FIX (full retest 2026-12-03): pehle idempotent NAHI thi —
        // ek hi index dobara lagane par "duplicate key name" error aata tha.
        // Wahi getIndexes guard pattern jo 160000 mein kaam kar chuka hai.
        // Jis DB par index pehle se hai wahan kuch nahi hota.
        $indexes = collect(Schema::getIndexes('attendance_punches'))
            ->pluck('name')->all();

        if (! in_array('attendance_punches_punch_time_index', $indexes, true)) {
            // punch_time par index: punches list date/month/range se filter
            // hoti hai (whereDate) — index na ho to poori table scan hoti hai.
            Schema::table('attendance_punches', function (Blueprint $table) {
                $table->index('punch_time');
            });
        }
    }

    /**
     * attendance_punches se punch_time index wapas hata deti hai (sirf jab ho).
     */
    public function down(): void
    {
        $indexes = collect(Schema::getIndexes('attendance_punches'))
            ->pluck('name')->all();

        if (in_array('attendance_punches_punch_time_index', $indexes, true)) {
            Schema::table('attendance_punches', function (Blueprint $table) {
                $table->dropIndex(['punch_time']);
            });
        }
    }
};
