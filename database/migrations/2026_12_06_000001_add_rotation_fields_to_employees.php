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
 * Shift delete ho to NULL (nullOnDelete) — guard base shift par
 * rehta hai, kabhi orphan nahi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->date('rotation_anchor_date')->nullable();
            $table->foreignId('alternate_shift_id')->nullable()->constrained('shifts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropForeign(['alternate_shift_id']);
            $table->dropColumn(['rotation_anchor_date', 'alternate_shift_id']);
        });
    }
};
