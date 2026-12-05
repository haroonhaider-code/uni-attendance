<?php // leaves par database-level overlap guard lagati hai — ek employee ki do chhuttiyan ek hi dates par na hon (sirf PostgreSQL)

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * leaves par database-level overlap guard lagati hai — ek employee ki do
 * chhuttiyan ek hi dates par na hon (sirf PostgreSQL).
 */
return new class extends Migration
{
    /**
     * P1 DB: leaves par DATABASE-level overlap guard nahi tha —
     * LeaveController::store/update mein app-level hasOverlap() check
     * (aur is fix ke saath approve() re-check) hi do pending/approved
     * leaves ko ek hi dates cover karne se rokta tha. Do overlapping
     * rows phir bhi kisi doosre writer se aa sakti thin (seeder,
     * punch-correction flow, raw SQL).
     *
     * PostgreSQL: asal exclusion constraint — ek employee ki do
     * pending/approved leaves ki date ranges overlap nahi kar sakti.
     * (employee_id equality ke liye btree_gist chahiye.)
     *
     * DEPLOY NOTE (Round 5, Technical P1-4): neeche wala
     * `CREATE EXTENSION IF NOT EXISTS btree_gist` ko SUPERUSER (ya
     * pg_extension-grant) chahiye — plain app user ko "permission denied
     * to create extension" milega aur `php artisan migrate` YAHIN mar
     * jayega, jabke pehli migrations chal chuki hongi. DEPLOY.md §2
     * extension ko migrate --force se PEHLE postgres superuser se
     * pre-create karta hai, is liye neeche wala statement server par
     * be-zarar no-op hai. Pre-create step kabhi NA hatayen.
     *
     * SQLite / MySQL: exclusion constraints hote hi nahi, is liye
     * guard wahan app-level hi rehta hai (hasOverlap() + approve() re-check).
     * Un drivers par yeh migration jaan boojh kar no-op hai.
     *
     * Master Report 7 (Team 2 P1-2 / Technical P1-2): SQLite gap ek
     * ACCEPTED laptop-only limitation hai, khamosh kami nahi —
     * Haroon ka laptop SQLite chalata hai (wahan exclusion constraint
     * hota hi nahi), is liye laptop par app-level hasOverlap() +
     * approve() re-check hi wahid hifazat hai, aur test suite use
     * check karta hai. Database-level guard SIRF university ke
     * PostgreSQL server par hai. Haroon ko confirm karna hai ke
     * btree_gist server par waqai chala tha (DEPLOY.md §2 pre-create
     * step) — yeh code se verify nahi ho sakta.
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

        // Agar maujooda data pehle se rule torta ho to zor se fail karo
        // (cryptic ALTER error ke bajaye) — pehle rows theek karo.
        $violations = (int) DB::selectOne(
            "SELECT COUNT(*) AS c FROM leaves a JOIN leaves b ON a.employee_id = b.employee_id AND a.id < b.id AND a.status IN ('pending', 'approved') AND b.status IN ('pending', 'approved') AND a.from_date <= b.to_date AND b.from_date <= a.to_date"
        )->c;
        if ($violations > 0) {
            throw new \RuntimeException("Cannot add leaves overlap guard: {$violations} overlapping pending/approved leave pair(s) already exist. Resolve them first (cancel/reject one of each pair).");
        }

        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');
        DB::statement("ALTER TABLE leaves ADD CONSTRAINT leaves_no_overlap EXCLUDE USING gist (employee_id WITH =, daterange(from_date, to_date, '[]') WITH &&) WHERE (status IN ('pending', 'approved'))");
    }

    /**
     * leaves se overlap guard constraint wapas hata deti hai (sirf PostgreSQL).
     */
    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE leaves DROP CONSTRAINT IF EXISTS leaves_no_overlap');
    }
};
