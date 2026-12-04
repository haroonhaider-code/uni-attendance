<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Master Report 8 P1-7: one live correction per employee per
     * date was too coarse — an employee with a missing In punch
     * AND a missing Out punch on the same day needed two
     * corrections (one per punch) but the dedup rule allowed only
     * one. punch_type (in / out / both) makes the rule one live
     * correction per employee + date + punch_type: an 'in' and an
     * 'out' correction can now coexist for one day, while a second
     * 'in' for the same day is still blocked. Existing rows default
     * to 'both' (backfilled from the claimed times: In only -> 'in',
     * Out only -> 'out', both or neither -> 'both'), so history is
     * unchanged and the old dedup still holds for every old row.
     *
     * The partial unique moves from (employee_id, date) to
     * (employee_id, date, punch_type) for live statuses only
     * (pending + approved) — re-filing after a REJECTION stays
     * allowed. MySQL: the column is added, the index part is a
     * no-op (MySQL has no partial indexes; MySQL is not a
     * supported target — PostgreSQL server / SQLite laptop only).
     *
     * Runs FIRST alphabetically among the 2026_12_04_000010
     * migrations, so the FK-restrict migration (which rebuilds this
     * table on SQLite) sees the column already there.
     */
    public function up(): void
    {
        Schema::table('punch_correction_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('punch_correction_requests', 'punch_type')) {
                $table->string('punch_type', 10)->default('both');
            }
        });

        // Backfill from the claimed times (the controller derives
        // the same values for new rows — see
        // PunchCorrectionRequestController::store()).
        DB::statement("UPDATE punch_correction_requests SET punch_type = 'in' WHERE punch_type = 'both' AND claimed_out IS NULL AND claimed_in IS NOT NULL");
        DB::statement("UPDATE punch_correction_requests SET punch_type = 'out' WHERE punch_type = 'both' AND claimed_in IS NULL AND claimed_out IS NOT NULL");

        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            return;
        }

        // No violation is possible from the old rule alone (the old
        // (employee_id, date) live index blocked every duplicate
        // pair), but a pair that contains an APPROVED row predating
        // migration 000002 could still exist — check and fail loudly
        // instead of leaving a silently unenforced index.
        $violations = (int) DB::selectOne(
            "SELECT COUNT(*) AS c FROM (SELECT employee_id, date, punch_type FROM punch_correction_requests WHERE status IN ('pending', 'approved') GROUP BY employee_id, date, punch_type HAVING COUNT(*) > 1) AS dup"
        )->c;
        if ($violations > 0) {
            throw new \RuntimeException("Cannot extend correction uniqueness to punch_type: {$violations} employee/date/punch_type group(s) already have more than one pending/approved correction request. Resolve them first (reject the extras in the app; an APPROVED duplicate cannot be un-approved in the app — resolve it with raw SQL, e.g. UPDATE punch_correction_requests SET status = 'rejected' WHERE id = <id>), then re-run `php artisan migrate`. No row was changed by this migration.");
        }

        DB::statement('DROP INDEX IF EXISTS punch_corrections_live_unique');
        DB::statement("CREATE UNIQUE INDEX punch_corrections_live_unique ON punch_correction_requests (employee_id, date, punch_type) WHERE status IN ('pending', 'approved')");
        $this->verifyLiveIndexDefinition();
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver !== 'mysql') {
            DB::statement('DROP INDEX IF EXISTS punch_corrections_live_unique');
            // Rolling back re-creates the old (employee_id, date)
            // live index — if two live rows for one date now differ
            // only by punch_type, this CREATE fails loudly (the
            // database refuses the index), which is the safe outcome.
            DB::statement("CREATE UNIQUE INDEX punch_corrections_live_unique ON punch_correction_requests (employee_id, date) WHERE status IN ('pending', 'approved')");
        }

        Schema::table('punch_correction_requests', function (Blueprint $table) {
            if (Schema::hasColumn('punch_correction_requests', 'punch_type')) {
                $table->dropColumn('punch_type');
            }
        });
    }

    /** Verify the live index covers (employee_id, date, punch_type). */
    private function verifyLiveIndexDefinition(): void
    {
        $def = $this->indexDefinition('punch_corrections_live_unique');
        if (! str_contains($def, 'punch_type') || ! str_contains($def, 'pending') || ! str_contains($def, 'approved')) {
            throw new \RuntimeException("Migration 000010 (punch_type): the live correction index was created with the wrong definition: {$def} — expected a partial unique index on (employee_id, date, punch_type) WHERE status IN ('pending', 'approved').");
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
