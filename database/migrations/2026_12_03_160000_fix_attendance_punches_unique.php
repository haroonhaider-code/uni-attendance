<?php // attendance_punches ka de-dup unique theek karti hai — purana 3-column index hata kar 4-column lagati hai

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * attendance_punches ka de-dup unique theek karti hai — purana 3-column
 * index hata kar 4-column lagati hai.
 */
return new class extends Migration
{
    /**
     * Purana 3-column de-dup index hatati hai aur 4-column unique lagati hai
     * (sirf jab zaroorat ho).
     */
    public function up(): void
    {
        // IDEMPOTENT fix (Panel Round 1, P2 #1 BLOCKER): purana 3-column
        // index sirf us database par tha jis par 070629 migration ka purana
        // version chala tha (Haroon ka laptop). Nayi database par woh kabhi
        // tha hi nahi, is liye use baghair check kiye drop karna clean
        // install par `php artisan migrate` rok deta tha. Sirf tab drop
        // karo jab woh ho, aur 4-column unique sirf tab lagao jab na ho.
        // Yeh file delete NAHI karni: Haroon ka laptop ise chala chuka ho sakta hai.
        $indexes = collect(Schema::getIndexes('attendance_punches'))
            ->pluck('name')->all();

        if (in_array('attendance_punches_device_serial_employee_id_punch_time_unique', $indexes, true)) {
            Schema::table('attendance_punches', function (Blueprint $table) {
                $table->dropUnique('attendance_punches_device_serial_employee_id_punch_time_unique');
            });
        }

        $indexes = collect(Schema::getIndexes('attendance_punches'))
            ->pluck('name')->all();

        if (! in_array('punches_dedup_unique', $indexes, true)) {
            Schema::table('attendance_punches', function (Blueprint $table) {
                $table->unique(['device_serial', 'employee_id', 'punch_time', 'punch_type'], 'punches_dedup_unique');
            });
        }
    }

    /**
     * 4-column unique hatati hai aur purana 3-column index wapas lagati hai
     * (sirf jab zaroorat ho).
     */
    public function down(): void
    {
        $indexes = collect(Schema::getIndexes('attendance_punches'))
            ->pluck('name')->all();

        if (in_array('punches_dedup_unique', $indexes, true)) {
            Schema::table('attendance_punches', function (Blueprint $table) {
                $table->dropUnique('punches_dedup_unique');
            });
        }

        $indexes = collect(Schema::getIndexes('attendance_punches'))
            ->pluck('name')->all();

        if (! in_array('attendance_punches_device_serial_employee_id_punch_time_unique', $indexes, true)) {
            Schema::table('attendance_punches', function (Blueprint $table) {
                $table->unique(['device_serial', 'employee_id', 'punch_time']);
            });
        }
    }
};
