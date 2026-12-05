<?php // punch_correction_requests par partial unique index lagati hai — ek employee ki ek date par sirf ek pending request

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * punch_correction_requests par partial unique index lagati hai — ek employee
 * ki ek date par sirf ek pending request.
 */
return new class extends Migration
{
    /**
     * Round 3 (Team 2 P2): correction requests par sirf app-level
     * duplicate check tha (ek hi employee + date + pending) — do
     * concurrent filings dono guzar sakti thin. Yeh DB backstop hai:
     * ek employee ki ek date par zyada se zyada EK pending request.
     *
     * PostgreSQL / SQLite: partial unique index (sirf pending rows) —
     * decide hui (approved/rejected) request dobara filing kabhi nahi rokti.
     * MySQL mein partial indexes hote hi nahi: wahan no-op hai (app-level
     * check hi wahid guard rehta hai; MySQL supported deployment target
     * nahi hai — DEPLOY.md dekhen).
     */
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            return;
        }

        // Agar maujooda data pehle se rule torta ho to zor se fail karo.
        $violations = (int) DB::selectOne(
            "SELECT COUNT(*) AS c FROM (SELECT employee_id, date FROM punch_correction_requests WHERE status = 'pending' GROUP BY employee_id, date HAVING COUNT(*) > 1) AS dup"
        )->c;
        if ($violations > 0) {
            throw new \RuntimeException("Cannot add pending-correction uniqueness: {$violations} employee/date pair(s) already have more than one pending correction request. Resolve them first (approve/reject the duplicates).");
        }

        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS punch_corrections_pending_unique ON punch_correction_requests (employee_id, date) WHERE status = \'pending\'');
    }

    /**
     * punch_correction_requests se pending unique index wapas hata deti hai
     * (sirf PostgreSQL/SQLite).
     */
    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS punch_corrections_pending_unique');
    }
};
