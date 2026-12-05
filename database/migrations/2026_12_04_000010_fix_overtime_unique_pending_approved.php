<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration overtime_approvals ki plain unique
     * (employee_id, date) ko pending+approved wali partial unique
     * se badalti hai (Master Report 8 P1-6): purani unique
     * rejection ke baad dobara file karne se rokti thi — rejected OT
     * entry usi din ke liye kabhi dobara file nahi ho sakti thi. Ab
     * zyada se zyada EK live OT record per employee per din hota
     * hai (taake payroll sum ek din ko do dafa gin na sake), jabke
     * rejected entry dobara file karne mein kabhi rukawat nahi
     * banti. Migration 2026_12_04_000002 (corrections) wala pattern.
     * Upar jate waqt violation check ki zaroorat nahi: plain unique
     * ne har duplicate pair pehle hi rok rakha tha, is liye live
     * pair mojood hi nahi ho sakta. MySQL: no-op (partial index
     * nahi hota; MySQL supported target nahi hai — PostgreSQL
     * server / SQLite laptop hi). Alphabetically FK-restrict
     * migration se PEHLE chalti hai, taake SQLite par
     * overtime_approvals ki rebuild mein plain unique ki bajaye yeh
     * partial unique dobara bane.
     */
    /**
     * Migration aage barhao: overtime_approvals ki plain unique ko pending+approved wali partial unique se badlo.
     */
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS overtime_approvals_employee_id_date_unique');
        DB::statement("CREATE UNIQUE INDEX overtime_approvals_live_unique ON overtime_approvals (employee_id, date) WHERE status IN ('pending', 'approved')");
        $this->verifyLiveIndexDefinition();
    }

    /**
     * Rollback: pehle check karo ke duplicate rows na hon, phir partial unique hata kar plain unique wapas lagao.
     */
    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            return;
        }

        // Rollback par plain unique SAB rows par dobara banti hai —
        // ek employee/date ki do REJECTED rows (partial rule mein
        // legal) is CREATE ko zor se fail kar deti hain. Pehle extra
        // rows raw SQL se delete karo, phir rollback karo.
        $violations = (int) DB::selectOne(
            "SELECT COUNT(*) AS c FROM (SELECT employee_id, date FROM overtime_approvals GROUP BY employee_id, date HAVING COUNT(*) > 1) AS dup"
        )->c;
        if ($violations > 0) {
            throw new \RuntimeException("Cannot roll back the overtime partial unique: {$violations} employee/date pair(s) have more than one overtime row (rejected duplicates are legal under the partial rule but not under the plain unique). Delete the extras with raw SQL first, then roll back.");
        }

        DB::statement('DROP INDEX IF EXISTS overtime_approvals_live_unique');
        DB::statement('CREATE UNIQUE INDEX overtime_approvals_employee_id_date_unique ON overtime_approvals (employee_id, date)');
    }

    /** Verify karo ke live index pending + approved cover karti hai. */
    private function verifyLiveIndexDefinition(): void
    {
        $def = $this->indexDefinition('overtime_approvals_live_unique');
        if (! str_contains($def, 'pending') || ! str_contains($def, 'approved')) {
            throw new \RuntimeException("Migration 000010 (overtime unique): the live overtime index was created with the wrong definition: {$def} — expected a partial unique index on (employee_id, date) WHERE status IN ('pending', 'approved').");
        }
    }

    /** Partial index ki live definition, driver-neutral. */
    private function indexDefinition(string $index): string
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'sqlite') {
            return (string) (DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'index' AND name = ?", [$index])?->sql ?? '');
        }

        return (string) (DB::selectOne('SELECT indexdef AS sql FROM pg_indexes WHERE indexname = ?', [$index])?->sql ?? '');
    }
};
