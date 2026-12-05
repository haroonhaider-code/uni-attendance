<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shift schedules (2026-12-05, Haroon ki clarification):
 * Sat/Sun sirf REGULAR staff ke liye off hain — Security aur
 * Maintenance staff weekend par bhi aate hain. Is liye off days
 * ab har shift (aur zaroorat par har employee) ke apne hain,
 * ek global Mon-Fri rule nahi.
 *
 * - shifts.off_days: JSON list, ISO weekday 1-7 (1=Mon..7=Sun).
 *   NULL = default Sat+Sun. Khali [] = 7 din kaam.
 * - shifts.pattern_type: 'weekly' (default) ya 'rotating'.
 * - shifts.rotation_cycle_days / rotation_anchor_date /
 *   rotation_off_positions: rotating pattern ke liye — cycle
 *   kitne din ka, cycle kis date se shuru, cycle ki kin
 *   positions (1-based) par off hai. Masalan 6 din ka cycle,
 *   positions [5,6] = 4 din kaam, 2 din off.
 * - employees.off_days: JSON list, employee ka override —
 *   NULL = shift ke off days. Sirf weekly pattern par lagta
 *   hai; rotating shift par employee override ignore hota hai.
 *
 * Purana data waisa hi chalta hai: NULL off_days ka matlab
 * wahi Mon-Fri hai jo pehle hard-coded tha, is liye koi
 * existing shift/employee ka hisaab nahi badalta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->json('off_days')->nullable()->after('grace_minutes');
            $table->string('pattern_type', 20)->default('weekly')->after('off_days');
            $table->unsignedInteger('rotation_cycle_days')->nullable()->after('pattern_type');
            $table->date('rotation_anchor_date')->nullable()->after('rotation_cycle_days');
            $table->json('rotation_off_positions')->nullable()->after('rotation_anchor_date');
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->json('off_days')->nullable()->after('shift_id');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('off_days');
        });

        Schema::table('shifts', function (Blueprint $table) {
            $table->dropColumn([
                'off_days',
                'pattern_type',
                'rotation_cycle_days',
                'rotation_anchor_date',
                'rotation_off_positions',
            ]);
        });
    }
};
