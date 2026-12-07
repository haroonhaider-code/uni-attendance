<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * P1 DB: leaves had no DATABASE-level overlap guard - the
     * app-level hasOverlap() check in LeaveController::store/update
     * (plus the approve() re-check added with this fix) is the only
     * thing stopping two pending/approved leaves covering the same
     * dates. Two overlapping rows could still slip in through any
     * other writer (seeder, punch-correction flow, raw SQL).
     *
     * PostgreSQL: a real exclusion constraint - an employee cannot
     * have two pending/approved leaves whose date ranges overlap.
     * (Requires btree_gist for the employee_id equality.)
     *
     * DEPLOY NOTE (Round 5, Technical P1-4): `CREATE EXTENSION IF NOT
     * EXISTS btree_gist` below needs SUPERUSER (or the
     * pg_extension-grant) - a plain app user gets "permission denied
     * to create extension" and `php artisan migrate` dies HERE, after
     * the earlier migrations already ran. DEPLOY.md §2 pre-creates
     * the extension as the postgres superuser BEFORE migrate --force,
     * so the statement below is a harmless no-op on the server. Do
     * NOT remove the pre-create step.
     *
     * SQLite / MySQL: no exclusion constraints exist, so the guard
     * stays app-level there (hasOverlap() + approve() re-check).
     * The migration is a deliberate no-op on those drivers.
     *
     * Master Report 7 (Team 2 P1-2 / Technical P1-2): the SQLite gap
     * is an ACCEPTED laptop-only limitation, not a silent miss -
     * Haroon's laptop runs SQLite (no exclusion constraint exists
     * there), so on the laptop the app-level hasOverlap() + approve()
     * re-check is the only protection, and it is exercised by the
     * test suite. The database-level guard exists ONLY on the
     * university PostgreSQL server. Haroon must confirm btree_gist
     * actually ran on the server (DEPLOY.md §2 pre-create step) -
     * that cannot be verified from code alone.
     */
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        $exists = DB::selectOne(
            "SELECT conname FROM pg_constraint WHERE conrelid = 'leaves'::regclass AND conname = 'leaves_no_overlap'"
        );
        if ($exists) {
            return;
        }

        // Fail loudly (instead of a cryptic ALTER error) if existing
        // data already violates the rule - fix the rows first.
        $violations = (int) DB::selectOne(
            "SELECT COUNT(*) AS c FROM leaves a JOIN leaves b ON a.employee_id = b.employee_id AND a.id < b.id AND a.status IN ('pending', 'approved') AND b.status IN ('pending', 'approved') AND a.from_date <= b.to_date AND b.from_date <= a.to_date"
        )->c;
        if ($violations > 0) {
            throw new \RuntimeException("Cannot add leaves overlap guard: {$violations} overlapping pending/approved leave pair(s) already exist. Resolve them first (cancel/reject one of each pair).");
        }

        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');
        DB::statement("ALTER TABLE leaves ADD CONSTRAINT leaves_no_overlap EXCLUDE USING gist (employee_id WITH =, daterange(from_date, to_date, '[]') WITH &&) WHERE (status IN ('pending', 'approved'))");
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE leaves DROP CONSTRAINT IF EXISTS leaves_no_overlap');
    }
};
