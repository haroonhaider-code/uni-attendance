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
     * with a pending+approved index - the database now enforces the
     * rule itself: at most ONE live (pending or approved) correction
     * per employee per date. Re-filing stays allowed after a REJECTION
     * (rejected rows are not in the index). A violation fails loudly
     * here, like 210000 did, instead of silently leaving duplicates.
     *
     * MySQL: this migration is a NO-OP on MySQL - MySQL has no partial
     * indexes, so the pending+approved rule cannot be enforced there
     * at all. That is acceptable because MySQL is NOT a supported
     * target for this project (SQLite on the laptop, PostgreSQL on the
     * university server); the early return exists only so the
     * migration does not crash on a stray MySQL connection.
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
            // Round 5 fix (Technical P2-11): the old message said
            // "approve/reject the duplicates" - but a duplicate pair
            // that contains an APPROVED row cannot be fixed in the app
            // at all (there is no un-approve path, by design). The
            // message now says so and gives the raw-SQL resolution;
            // pending-only pairs can still be fixed by rejecting the
            // extras in the app. No row is changed by this migration.
            throw new \RuntimeException("Cannot extend correction uniqueness to approved rows: {$violations} employee/date pair(s) already have more than one pending/approved correction request. Resolve them first: if a pair has only PENDING rows, reject the extras in the app; if a pair contains an APPROVED row, it cannot be un-approved in the app - resolve it with raw SQL, e.g. UPDATE punch_correction_requests SET status = 'rejected' WHERE id = <id of the duplicate row to drop> (check first which row the approved punch came from), then re-run `php artisan migrate`. No row was changed by this migration.");
        }

        DB::statement('DROP INDEX IF EXISTS punch_corrections_live_unique');
        DB::statement("CREATE UNIQUE INDEX punch_corrections_live_unique ON punch_correction_requests (employee_id, date) WHERE status IN ('pending', 'approved')");
        DB::statement('DROP INDEX IF EXISTS punch_corrections_pending_unique');
        // Master Report 7 (Team 2 P1-6): the old order dropped the
        // pending index FIRST, then CREATE ... IF NOT EXISTS silently
        // kept a wrong-definition live index (e.g. a leftover pending-
        // only index under the live name). Drop the live index first
        // (clears any wrong-definition leftover), create it WITHOUT
        // IF NOT EXISTS so a failure is loud, then drop the pending
        // index - and verify the live definition actually covers both
        // 'pending' and 'approved' before the migration reports success.
        $this->verifyLiveIndexDefinition();
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS punch_corrections_pending_unique');
        // Round 5 note (Technical P2-11): rolling back re-creates the
        // pending-only index WITHOUT a violation check first - if
        // pending duplicates exist at rollback time, this CREATE
        // INDEX fails loudly (the database refuses the index), which
        // is the safe outcome: the rollback stops instead of silently
        // leaving duplicates behind.
        DB::statement("CREATE UNIQUE INDEX punch_corrections_pending_unique ON punch_correction_requests (employee_id, date) WHERE status = 'pending'");
        DB::statement('DROP INDEX IF EXISTS punch_corrections_live_unique');
        // Master Report 7 (Team 2 P1-6): same order + verify as up()
        // (the old down() had the same IF NOT EXISTS trap in reverse).
        $this->verifyPendingIndexDefinition();
    }

    /**
     * Verify the live (pending+approved) index definition after
     * creation - its WHERE clause must name both statuses, or the
     * re-file protection is silently wrong.
     */
    private function verifyLiveIndexDefinition(): void
    {
        $def = $this->indexDefinition('punch_corrections_live_unique');
        if (! str_contains($def, 'pending') || ! str_contains($def, 'approved')) {
            throw new \RuntimeException("Migration 000002: the live correction index was created with the wrong definition: {$def} - expected a partial unique index on (employee_id, date) WHERE status IN ('pending', 'approved').");
        }
    }

    /**
     * Verify the pending-only index definition after a rollback.
     */
    private function verifyPendingIndexDefinition(): void
    {
        $def = $this->indexDefinition('punch_corrections_pending_unique');
        if (! str_contains($def, 'pending') || str_contains($def, 'approved')) {
            throw new \RuntimeException("Migration 000002 rollback: the pending correction index was created with the wrong definition: {$def} - expected a partial unique index on (employee_id, date) WHERE status = 'pending'.");
        }
    }

    /**
     * The live definition of a partial index, driver-neutral
     * (SQLite: sqlite_master, PostgreSQL: pg_indexes).
     */
    private function indexDefinition(string $index): string
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'sqlite') {
            return (string) (DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'index' AND name = ?", [$index])?->sql ?? '');
        }

        return (string) (DB::selectOne('SELECT indexdef AS sql FROM pg_indexes WHERE indexname = ?', [$index])?->sql ?? '');
    }
};
