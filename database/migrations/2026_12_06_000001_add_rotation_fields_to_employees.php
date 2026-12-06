<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Guard roster (Haroon, 2026-12-06): week-alternating Day/Night
 * rotation per guard — MINIMAL, no new table, shifts table ko
 * chhede baghair.
 *
 * rotation_anchor_date: us Monday ki date jis se guard ka Week A
 * shuru hota hai (Monday 2026-12-07 recommended — Maintenance
 * anchor se match karta hai). NULL = koi rotation nahi.
 * alternate_shift_id: Week B (alternate week) ki shift — odd
 * week ho to ye shift lagti hai (WorkSchedule::effectiveShiftFor).
 * Shift delete ho to NULL — guard base shift par rehta hai,
 * kabhi orphan nahi. NULL app level par hota hai (Shift model
 * ka deleting event), DB FK NAHI hai: SQLite par existing table
 * mein FK add karna table rebuild mangta hai, aur rebuild
 * employees.employee_id ke inline UNIQUE autoindex
 * (sqlite_autoindex_employees_1) ko dobara banane ki koshish
 * karta hai — SQLite us naam ko internal use ke liye reserve
 * rakhta hai aur migrate fail ho jata hai (2026-12-06).
 *
 * IDEMPOTENT (2026-12-06 fix): pehli koshish mein FK wala
 * rebuild aadha chal gaya tha — dono columns ban gaye thay
 * lekin migration record nahi hui, is liye dobara migrate
 * "duplicate column name" par fail hui. Har addColumn ab
 * hasColumn guard mein hai, taake aadhi lagi hui migration
 * dobara chal sake.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            if (! Schema::hasColumn('employees', 'rotation_anchor_date')) {
                $table->date('rotation_anchor_date')->nullable();
            }
            if (! Schema::hasColumn('employees', 'alternate_shift_id')) {
                $table->unsignedBigInteger('alternate_shift_id')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $columns = [];
            if (Schema::hasColumn('employees', 'rotation_anchor_date')) {
                $columns[] = 'rotation_anchor_date';
            }
            if (Schema::hasColumn('employees', 'alternate_shift_id')) {
                $columns[] = 'alternate_shift_id';
            }
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
