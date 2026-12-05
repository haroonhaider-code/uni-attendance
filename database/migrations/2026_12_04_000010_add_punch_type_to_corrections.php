<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration punch_correction_requests mein punch_type (in /
     * out / both) add karti hai (Master Report 8 P1-7): ek employee
     * + ek date par sirf ek live correction ka rule bahut mota tha
     * — jis employee ki usi din In punch BHI missing ho aur Out
     * punch BHI, use do corrections chahiye hoti thi (har punch ke
     * liye ek), lekin dedup rule sirf ek ki ijazat deta tha.
     * punch_type se rule ban jata hai ek live correction per
     * employee + date + punch_type: ek din ki 'in' aur 'out'
     * correction ab saath reh sakti hain, jabke usi din ki doosri 'in' ab bhi block hoti hai. Mojooda rows default 'both' hoti
     * hain (claimed times se backfill: sirf In -> 'in', sirf Out ->
     * 'out', dono ya koi bhi nahi -> 'both'), is liye history waisi
     * hi rehti hai aur purana dedup har purani row par barkarar
     * rehta hai. Partial unique (employee_id, date) se
     * (employee_id, date, punch_type) par chali jati hai — sirf live
     * statuses (pending + approved) ke liye; rejection ke baad
     * dobara file karna allowed rehta hai. MySQL: column add hota
     * hai, index wala hissa no-op hai (MySQL mein partial index
     * nahi hota; MySQL supported target nahi hai — PostgreSQL
     * server / SQLite laptop hi). 2026_12_04_000010 wali migrations
     * mein alphabetically PEHLE chalti hai, taake FK-restrict
     * migration (jo SQLite par is table ko rebuild karti hai) ko
     * column pehle se mil jaye.
     */
    /**
     * Migration aage barhao: punch_correction_requests mein punch_type add karo, claimed times se backfill karo aur live unique ko (employee_id, date, punch_type) tak barhao.
     */
    public function up(): void
    {
        Schema::table('punch_correction_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('punch_correction_requests', 'punch_type')) {
                $table->string('punch_type', 10)->default('both');
            }
        });

        // Claimed times se backfill karo (controller nayi rows ke liye
        // wohi values derive karta hai —
        // PunchCorrectionRequestController::store() dekhein).
        DB::statement("UPDATE punch_correction_requests SET punch_type = 'in' WHERE punch_type = 'both' AND claimed_out IS NULL AND claimed_in IS NOT NULL");
        DB::statement("UPDATE punch_correction_requests SET punch_type = 'out' WHERE punch_type = 'both' AND claimed_in IS NULL AND claimed_out IS NOT NULL");

        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            return;
        }

        // Purane rule se koi violation mumkin nahi (purani
        // (employee_id, date) live index ne har duplicate pair rok
        // rakha tha), lekin migration 000002 se pehle ki APPROVED row
        // wala pair ab bhi mojood ho sakta hai — check karo aur
        // khamoshi se unenforced index chhorne ki bajaye zor se fail ho.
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

    /**
     * Rollback: live index ko purani (employee_id, date) form par wapas lao, phir punch_type column hatao.
     */
    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver !== 'mysql') {
            DB::statement('DROP INDEX IF EXISTS punch_corrections_live_unique');
            // Rollback par purani (employee_id, date) live index dobara
            // banti hai — agar ek date ki do live rows ab sirf punch_type
            // se farq karti hon to yeh CREATE zor se fail hoga (database
            // index banane se mana kar dega), aur yehi safe hai.
            DB::statement("CREATE UNIQUE INDEX punch_corrections_live_unique ON punch_correction_requests (employee_id, date) WHERE status IN ('pending', 'approved')");
        }

        Schema::table('punch_correction_requests', function (Blueprint $table) {
            if (Schema::hasColumn('punch_correction_requests', 'punch_type')) {
                $table->dropColumn('punch_type');
            }
        });
    }

    /** Verify karo ke live index (employee_id, date, punch_type) cover karti hai. */
    private function verifyLiveIndexDefinition(): void
    {
        $def = $this->indexDefinition('punch_corrections_live_unique');
        if (! str_contains($def, 'punch_type') || ! str_contains($def, 'pending') || ! str_contains($def, 'approved')) {
            throw new \RuntimeException("Migration 000010 (punch_type): the live correction index was created with the wrong definition: {$def} — expected a partial unique index on (employee_id, date, punch_type) WHERE status IN ('pending', 'approved').");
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
