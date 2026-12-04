<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Live-test fix #2 (2026-12-04, LeaveBusinessLogicTest #6):
     * repairs rows the old 'date' Eloquent cast stored as
     * DATETIME strings ('2026-12-03 00:00:00') in SQLite back to
     * plain dates ('2026-12-03'). Laravel binds Carbon values as
     * 'Y-m-d H:i:s' and SQLite's DATE column is just TEXT, so the
     * time part survived the write — and every exact-match
     * comparison ('2026-12-03' vs '2026-12-03 00:00:00') then
     * missed. New rows are stored correctly by the
     * PunchCorrectionRequest date mutator (and Leave dates are
     * normalised here too, same bug class), so this is a one-time
     * repair for data written before the fix. PostgreSQL needs no
     * repair (its DATE column coerces on write); MySQL is not a
     * supported target. Idempotent — already-plain dates are
     * untouched (length 10).
     */
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            return;
        }

        DB::statement("UPDATE punch_correction_requests SET date = substr(date, 1, 10) WHERE length(date) > 10");
        DB::statement("UPDATE leaves SET from_date = substr(from_date, 1, 10) WHERE length(from_date) > 10");
        DB::statement("UPDATE leaves SET to_date = substr(to_date, 1, 10) WHERE length(to_date) > 10");
    }

    public function down(): void
    {
        // No-op: trimming a midnight time part off a date is not
        // reversible, and there is nothing to restore — the time
        // part was always 00:00:00, it carried no information.
    }
};
