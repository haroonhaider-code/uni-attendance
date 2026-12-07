<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Round 8 fix (Panel): the PostgreSQL leaves overlap exclusion
     * constraint (migration 180700, widened by 000009 to cover
     * head_approved) compares daterange(from_date, to_date, '[]')
     * only, with no half-day distinction - so two complementary
     * half-day leaves on the same day (first_half + second_half),
     * which app-level hasOverlap() / isComplementaryHalf() allows
     * (0.5 + 0.5 = one full day), are blocked on PostgreSQL with a
     * 23xxx exclusion violation.
     *
     * Fix: replace the daterange with a half-day-aware tsrange. A
     * single-day first_half covers [00:00, 12:00) of its day, a
     * single-day second_half covers [12:00, 24:00), and anything
     * else (a full-day leave, a multi-day leave, or a half-day row
     * spanning more than one day, which the app never files) covers
     * [00:00 of from_date, 00:00 of the day after to_date). tsrange
     * uses '[)' bounds, so the two halves of one day touch at noon
     * without overlapping, while a full day still overlaps both
     * halves, the same half still overlaps itself, and adjacent
     * whole days still do not overlap - exactly the app-level rule,
     * now enforced by the database too. Full-day overlap protection
     * is unchanged: a full-day leave still conflicts with every
     * leave on its dates, half or full.
     *
     * PostgreSQL-only, following the 180700 / 000009 pattern: a
     * no-op on SQLite/MySQL (no exclusion constraints there - the
     * app-level check is the only protection on the laptop). down()
     * restores the 000009 daterange constraint (which reintroduces
     * the half-day false block - that is what "down" means here).
     * btree_gist is still needed for the employee_id equality
     * (CREATE EXTENSION below is a no-op when DEPLOY.md §2 already
     * pre-created it, same as 180700).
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

        $list = "'pending', 'head_approved', 'approved'";

        DB::statement('ALTER TABLE leaves DROP CONSTRAINT IF EXISTS leaves_no_overlap');
        DB::statement("ALTER TABLE leaves ADD CONSTRAINT leaves_no_overlap EXCLUDE USING gist (employee_id WITH =, daterange(from_date, to_date, '[]') WITH &&) WHERE (status IN ({$list}))");
    }

    /** Drop leaves_no_overlap (if it exists) and re-add it with the half-day-aware range and the given status list. */
    private function replaceConstraint(array $statuses): void
    {
        $list = "'".implode("', '", $statuses)."'";

        // Fail loudly (instead of a cryptic ALTER error) if existing
        // data already violates the rule - fix the rows first. The
        // check uses the SAME half-day-aware range as the constraint,
        // so a complementary first_half + second_half pair already on
        // file is not counted as a violation (the old daterange check
        // would have failed the migration on exactly that pair).
        $rangeA = $this->halfAwareRange('a');
        $rangeB = $this->halfAwareRange('b');
        $violations = (int) DB::selectOne(
            "SELECT COUNT(*) AS c FROM leaves a JOIN leaves b ON a.employee_id = b.employee_id AND a.id < b.id AND a.status IN ({$list}) AND b.status IN ({$list}) AND ({$rangeA}) && ({$rangeB})"
        )->c;
        if ($violations > 0) {
            throw new \RuntimeException("Cannot fix leaves overlap guard for half-day leaves: {$violations} overlapping live leave pair(s) already exist. Resolve them first (cancel/reject one of each pair).");
        }

        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');
        DB::statement('ALTER TABLE leaves DROP CONSTRAINT IF EXISTS leaves_no_overlap');
        $range = $this->halfAwareRange('');
        DB::statement("ALTER TABLE leaves ADD CONSTRAINT leaves_no_overlap EXCLUDE USING gist (employee_id WITH =, ({$range}) WITH &&) WHERE (status IN ({$list}))");
    }

    /**
     * The half-day-aware time range of one leave row, as a tsrange
     * expression. $alias qualifies the column names ('a' / 'b' for
     * the violation self-join, '' for bare columns inside the
     * constraint itself).
     *
     * Start: noon when a single-day second_half, else midnight of
     * from_date. End: noon when a single-day first_half, else
     * midnight of the day after to_date. A half-day row spanning
     * more than one day (never filed by the app) falls back to the
     * full range, so it is treated conservatively, like a full day.
     * The expression is immutable (column refs + CASE + interval
     * arithmetic on timestamps), as an exclusion constraint needs.
     */
    private function halfAwareRange(string $alias): string
    {
        $c = $alias === '' ? '' : $alias.'.';

        return "tsrange({$c}from_date::timestamp + CASE WHEN {$c}half_day AND {$c}from_date = {$c}to_date AND {$c}half_period = 'second_half' THEN INTERVAL '12 hours' ELSE INTERVAL '0 hours' END, CASE WHEN {$c}half_day AND {$c}from_date = {$c}to_date AND {$c}half_period = 'first_half' THEN {$c}from_date::timestamp + INTERVAL '12 hours' ELSE ({$c}to_date + 1)::timestamp END)";
    }
};
