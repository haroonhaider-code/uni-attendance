<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Round 3 (Team 2 P2): correction requests had only an app-level
     * duplicate check (same employee + date + pending) — two concurrent
     * filings could both pass it. This is the DB backstop: at most ONE
     * pending request per employee per date.
     *
     * PostgreSQL / SQLite: a partial unique index (pending rows only) —
     * a decided (approved/rejected) request never blocks a re-filing.
     * MySQL has no partial indexes: no-op there (the app-level check
     * stays the only guard; MySQL is not a supported deployment target
     * — see DEPLOY.md).
     */
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            return;
        }

        // Fail loudly if existing data already violates the rule.
        $violations = (int) DB::selectOne(
            "SELECT COUNT(*) AS c FROM (SELECT employee_id, date FROM punch_correction_requests WHERE status = 'pending' GROUP BY employee_id, date HAVING COUNT(*) > 1) AS dup"
        )->c;
        if ($violations > 0) {
            throw new \RuntimeException("Cannot add pending-correction uniqueness: {$violations} employee/date pair(s) already have more than one pending correction request. Resolve them first (approve/reject the duplicates).");
        }

        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS punch_corrections_pending_unique ON punch_correction_requests (employee_id, date) WHERE status = \'pending\'');
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS punch_corrections_pending_unique');
    }
};
