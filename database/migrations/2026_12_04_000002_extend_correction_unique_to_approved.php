<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Live-test fix (2026-12-04, LeaveBusinessLogicTest #6): the
     * app-level re-file check in PunchCorrectionRequestController
     * missed an APPROVED correction live, so a duplicate re-file was
     * created. The old partial unique index (migration 210000) was
     * pending-only BY DESIGN, so nothing stopped it. This replaces it
     * with a pending+approved index — the database now enforces the
     * rule itself: at most ONE live (pending or approved) correction
     * per employee per date. Re-filing stays allowed after a REJECTION
     * (rejected rows are not in the index). A violation fails loudly
     * here, like 210000 did, instead of silently leaving duplicates.
     */
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            return;
        }

        $violations = (int) DB::selectOne(
            "SELECT COUNT(*) AS c FROM (SELECT employee_id, date FROM punch_correction_requests WHERE status IN ('pending', 'approved') GROUP BY employee_id, date HAVING COUNT(*) > 1) AS dup"
        )->c;
        if ($violations > 0) {
            throw new \RuntimeException("Cannot extend correction uniqueness to approved rows: {$violations} employee/date pair(s) already have more than one pending/approved correction request. Resolve them first (approve/reject the duplicates).");
        }

        DB::statement('DROP INDEX IF EXISTS punch_corrections_pending_unique');
        DB::statement("CREATE UNIQUE INDEX IF NOT EXISTS punch_corrections_live_unique ON punch_correction_requests (employee_id, date) WHERE status IN ('pending', 'approved')");
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS punch_corrections_live_unique');
        DB::statement("CREATE UNIQUE INDEX IF NOT EXISTS punch_corrections_pending_unique ON punch_correction_requests (employee_id, date) WHERE status = 'pending'");
    }
};
