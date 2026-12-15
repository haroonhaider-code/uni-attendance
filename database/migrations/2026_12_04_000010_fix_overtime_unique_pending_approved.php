<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Master Report 8 P1-6: the plain unique (employee_id, date)
     * on overtime_approvals (migration 000008) blocked re-filing
     * after a REJECTION - a rejected OT entry could never be filed
     * again for the same day. Replace it with a partial unique on
     * pending + approved only: at most ONE live OT record per
     * employee per day (so the payroll sum can never double-count
     * a day), while a rejected entry never blocks a re-file.
     * Same pattern as migration 2026_12_04_000002 (corrections).
     *
     * No violation check is needed on the way up: the plain unique
     * already prevented every duplicate pair, so a live pair
     * cannot exist. MySQL: no-op (no partial indexes; MySQL is not
     * a supported target - PostgreSQL server / SQLite laptop only).
     *
     * Runs BEFORE the FK-restrict migration alphabetically, so the
     * SQLite rebuild of overtime_approvals there recreates this
     * partial unique instead of the plain one.
     */
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            return;
        }

        if ($driver === 'pgsql') {
            // Team 3 review 2026-12-15: asal unique PostgreSQL par ek
            // CONSTRAINT hai, plain index NAHI - DROP INDEX wahan
            // SQLSTATE 2BP01 se fail hota tha aur fresh PG install
            // ruk jata tha. Pehle constraint, phir bacha hua index.
            // SQLite rasta nahi chheda.
            DB::statement('ALTER TABLE overtime_approvals DROP CONSTRAINT IF EXISTS overtime_approvals_employee_id_date_unique');
        }
        DB::statement('DROP INDEX IF EXISTS overtime_approvals_employee_id_date_unique');
        DB::statement("CREATE UNIQUE INDEX overtime_approvals_live_unique ON overtime_approvals (employee_id, date) WHERE status IN ('pending', 'approved')");
        $this->verifyLiveIndexDefinition();
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            return;
        }

        // Rolling back re-creates the plain unique over ALL rows -
        // two REJECTED rows for one employee/date (legal under the
        // partial rule) make this CREATE fail loudly. Resolve them
        // first (delete the extras with raw SQL), then roll back.
        $violations = (int) DB::selectOne(
            "SELECT COUNT(*) AS c FROM (SELECT employee_id, date FROM overtime_approvals GROUP BY employee_id, date HAVING COUNT(*) > 1) AS dup"
        )->c;
        if ($violations > 0) {
            throw new \RuntimeException("Cannot roll back the overtime partial unique: {$violations} employee/date pair(s) have more than one overtime row (rejected duplicates are legal under the partial rule but not under the plain unique). Delete the extras with raw SQL first, then roll back.");
        }

        DB::statement('DROP INDEX IF EXISTS overtime_approvals_live_unique');
        DB::statement('CREATE UNIQUE INDEX overtime_approvals_employee_id_date_unique ON overtime_approvals (employee_id, date)');
    }

    /** Verify the live index covers pending + approved. */
    private function verifyLiveIndexDefinition(): void
    {
        $def = $this->indexDefinition('overtime_approvals_live_unique');
        if (! str_contains($def, 'pending') || ! str_contains($def, 'approved')) {
            throw new \RuntimeException("Migration 000010 (overtime unique): the live overtime index was created with the wrong definition: {$def} - expected a partial unique index on (employee_id, date) WHERE status IN ('pending', 'approved').");
        }
    }

    /** The live definition of a partial index, driver-neutral. */
    private function indexDefinition(string $index): string
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'sqlite') {
            return (string) (DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'index' AND name = ?", [$index])?->sql ?? '');
        }

        return (string) (DB::selectOne('SELECT indexdef AS sql FROM pg_indexes WHERE indexname = ?', [$index])?->sql ?? '');
    }
};
