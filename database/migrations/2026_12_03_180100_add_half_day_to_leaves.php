<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Round 5 P1 #16: half-day leave support.
     *
     * - leaves.half_day (boolean, default false): a half-day leave
     *   consumes 0.5 days from the balance (LeaveController::leaveDays
     *   + LeaveBalance float casts).
     * - leave_balances.used / entitled widened to numeric(8,1) on
     *   PostgreSQL, so 0.5 steps can actually be stored - an INTEGER
     *   column would reject/round them. On SQLite no change is needed:
     *   an INTEGER-affinity column already stores 0.5 as REAL.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('leaves', 'half_day')) {
            Schema::table('leaves', function (Blueprint $table) {
                $table->boolean('half_day')->default(false)->after('type');
            });
        }

        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE leave_balances ALTER COLUMN used TYPE numeric(8,1)');
            DB::statement('ALTER TABLE leave_balances ALTER COLUMN entitled TYPE numeric(8,1)');
        }
    }

    public function down(): void
    {
        // Round 6 (Panel Round 5, IT minor): the old down() narrowed
        // leave_balances.used/entitled back to integer on PostgreSQL,
        // silently rounding any stored 0.5 half-day value away. A
        // rollback must never destroy balance data - the widened
        // numeric(8,1) columns are harmless to keep, so only the
        // half_day column itself is dropped.
        if (Schema::hasColumn('leaves', 'half_day')) {
            Schema::table('leaves', function (Blueprint $table) {
                $table->dropColumn('half_day');
            });
        }
    }
};
