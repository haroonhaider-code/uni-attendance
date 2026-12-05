<?php // attendance_punches mein note column jorti hai — HR correction ki wajah likhne ke liye

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * attendance_punches mein note column jorti hai — HR correction ki wajah likhne ke liye.
 */
return new class extends Migration
{
    /**
     * attendance_punches mein note column jorti hai (sirf jab na ho).
     */
    public function up(): void
    {
        // TEAM 2 FIX (full retest 2026-12-03): pehle idempotent NAHI thi —
        // dobara chalne par "duplicate column" error aata tha. Guard lagaya gaya.
        if (! Schema::hasColumn('attendance_punches', 'note')) {
            Schema::table('attendance_punches', function (Blueprint $table) {
                // HR-correction ki wajah, masalan "K40 ne fingerprint nahi liya, HR ne verify kiya".
                // Nullable: biometric/CSV punch ke saath kabhi note nahi hota.
                $table->string('note')->nullable();
            });
        }
    }

    /**
     * attendance_punches se note column wapas hata deti hai (sirf jab ho).
     */
    public function down(): void
    {
        if (Schema::hasColumn('attendance_punches', 'note')) {
            Schema::table('attendance_punches', function (Blueprint $table) {
                $table->dropColumn('note');
            });
        }
    }
};
