<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration punch_correction_requests ki duplicate rokne
     * wali partial unique index ko pending se pending+approved tak
     * barhati hai (live-test fix, 2026-12-04, LeaveBusinessLogicTest
     * #6). APPROVED correction ke baad dobara file ho jati thi,
     * kyunke purani index sirf pending ko rokti thi — ab ek
     * employee ki ek date par sirf EK live (pending ya approved)
     * correction ho sakti hai, database khud rokta hai. Rejection
     * ke baad dobara file karna ab bhi allowed hai (rejected rows
     * index mein nahi aati). MySQL par no-op hai — MySQL mein
     * partial index hota hi nahi, aur MySQL supported target bhi
     * nahi hai.
     *
     *
     *
     *
     *
     *
     */
    /**
     * Migration aage barhao: purani pending-only index hata kar pending+approved wali live unique index lagao (pehle duplicates check karo).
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
            // Round 5 fix (Technical P2-11): purana message kehta tha
            // 'duplicates ko approve/reject karo' — lekin jis pair mein
            // APPROVED row ho usay app se theek nahi kiya ja sakta
            // (un-approve ka rasta hai hi nahi, by design). Message ab
            // yehi batata hai aur raw SQL se hal deta hai; sirf PENDING
            // wale pairs app se extra rows reject karke theek ho sakte
            // hain. Is migration se koi row change nahi hoti.
            throw new \RuntimeException("Cannot extend correction uniqueness to approved rows: {$violations} employee/date pair(s) already have more than one pending/approved correction request. Resolve them first: if a pair has only PENDING rows, reject the extras in the app; if a pair contains an APPROVED row, it cannot be un-approved in the app — resolve it with raw SQL, e.g. UPDATE punch_correction_requests SET status = 'rejected' WHERE id = <id of the duplicate row to drop> (check first which row the approved punch came from), then re-run `php artisan migrate`. No row was changed by this migration.");
        }

        DB::statement('DROP INDEX IF EXISTS punch_corrections_live_unique');
        DB::statement("CREATE UNIQUE INDEX punch_corrections_live_unique ON punch_correction_requests (employee_id, date) WHERE status IN ('pending', 'approved')");
        DB::statement('DROP INDEX IF EXISTS punch_corrections_pending_unique');
        // Master Report 7 (Team 2 P1-6): purani tartib pehle pending
        // index drop karti thi, phir CREATE ... IF NOT EXISTS ghalat
        // definition wali live index ko khamoshi se rehne deta tha
        // (masalan pending-only index live naam se). Pehle live index
        // drop karo (ghalat leftover saaf), phir IF NOT EXISTS ke
        // baghair create karo taake ghalti zor se fail ho, phir pending
        // index drop karo — aur success se pehle verify karo ke live
        // definition mein 'pending' aur 'approved' dono hain.
        $this->verifyLiveIndexDefinition();
    }

    /**
     * Rollback: live index hata kar pending-only index wapas lagao (aur uski definition verify karo).
     */
    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS punch_corrections_pending_unique');
        // Round 5 note (Technical P2-11): rollback par pending-only
        // index bina violation check ke dobara banti hai — agar us
        // waqt pending duplicates hon to yeh CREATE INDEX zor se fail
        // hoga (database index banane se mana kar dega), aur yehi
        // safe hai: rollback ruk jayega bajaye is ke ke duplicates
        // khamoshi se reh jayein.
        DB::statement("CREATE UNIQUE INDEX punch_corrections_pending_unique ON punch_correction_requests (employee_id, date) WHERE status = 'pending'");
        DB::statement('DROP INDEX IF EXISTS punch_corrections_live_unique');
        // Master Report 7 (Team 2 P1-6): up() wali tartib + verify yahan bhi
        // (purani down() mein ulta wohi IF NOT EXISTS wala masla tha).
        $this->verifyPendingIndexDefinition();
    }

    /**
     * Live (pending+approved) index ki definition verify karo —
     * uski WHERE clause mein dono statuses hone chahiye, warna
     * re-file protection khamoshi se ghalat hogi.
     */
    private function verifyLiveIndexDefinition(): void
    {
        $def = $this->indexDefinition('punch_corrections_live_unique');
        if (! str_contains($def, 'pending') || ! str_contains($def, 'approved')) {
            throw new \RuntimeException("Migration 000002: the live correction index was created with the wrong definition: {$def} — expected a partial unique index on (employee_id, date) WHERE status IN ('pending', 'approved').");
        }
    }

    /**
     * Rollback ke baad pending-only index ki definition verify karo.
     */
    private function verifyPendingIndexDefinition(): void
    {
        $def = $this->indexDefinition('punch_corrections_pending_unique');
        if (! str_contains($def, 'pending') || str_contains($def, 'approved')) {
            throw new \RuntimeException("Migration 000002 rollback: the pending correction index was created with the wrong definition: {$def} — expected a partial unique index on (employee_id, date) WHERE status = 'pending'.");
        }
    }

    /**
     * Partial index ki live definition, driver-neutral (SQLite:
     * sqlite_master, PostgreSQL: pg_indexes).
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
