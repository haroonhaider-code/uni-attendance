<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Master Report 8 P2: the PostgreSQL leaves overlap exclusion
     * constraint (migration 180700, leaves_no_overlap) still lists
     * only ('pending', 'approved') — a head_approved leave is not
     * covered by it on PostgreSQL, so two overlapping leaves could
     * both sit in head_approved on the server even though the
     * app-level hasOverlap() counts head_approved.
     *
     * PostgreSQL-only, following the 180700 pattern exactly: a
     * no-op on SQLite/MySQL (no exclusion constraints there — the
     * app-level check is the only protection on the laptop, same as
     * 180700 documents). On PostgreSQL the constraint is dropped
     * and re-added with ('pending', 'head_approved', 'approved'),
     * after failing loudly when existing data already violates the
     * wider rule. down() restores the old two-status list.
     */
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        $this->replaceConstraint(['pending', 'head_approved', 'approved']);
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        $this->replaceConstraint(['pending', 'approved']);
    }

    /** Drop leaves_no_overlap (if it exists) and re-add it with the given status list. */
    private function replaceConstraint(array $statuses): void
    {
        $list = "'".implode("', '", $statuses)."'";

        // Fail loudly (instead of a cryptic ALTER error) if existing
        // data already violates the rule — fix the rows first.
        $violations = (int) DB::selectOne(
            "SELECT COUNT(*) AS c FROM leaves a JOIN leaves b ON a.employee_id = b.employee_id AND a.id < b.id AND a.status IN ({$list}) AND b.status IN ({$list}) AND a.from_date <= b.to_date AND b.from_date <= a.to_date"
        )->c;
        if ($violations > 0) {
            throw new \RuntimeException("Cannot extend leaves overlap guard: {$violations} overlapping live leave pair(s) already exist. Resolve them first (cancel/reject one of each pair).");
        }

        DB::statement('ALTER TABLE leaves DROP CONSTRAINT IF EXISTS leaves_no_overlap');
        DB::statement("ALTER TABLE leaves ADD CONSTRAINT leaves_no_overlap EXCLUDE USING gist (employee_id WITH =, daterange(from_date, to_date, '[]') WITH &&) WHERE (status IN ({$list}))");
    }
};
