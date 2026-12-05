<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration PostgreSQL wale leaves overlap exclusion
     * constraint (migration 180700, leaves_no_overlap) ko
     * head_approved tak barhati hai (Master Report 8 P2). Pehle
     * constraint sirf ('pending', 'approved') list karta tha —
     * head_approved leave us se cover nahi hoti thi, is liye server
     * par do overlapping leaves dono head_approved mein baith sakti
     * thi, halanke app-level hasOverlap() head_approved ko ginta
     * hai. Sirf PostgreSQL, bilkul 180700 wale pattern par:
     * SQLite/MySQL par no-op (wahan exclusion constraint hota hi
     * nahi — laptop par app-level check hi protection hai, jaisa
     * 180700 mein likha hai). PostgreSQL par constraint drop karke
     * ('pending', 'head_approved', 'approved') ke saath dobara
     * lagta hai, aur pehle se ghalat data ho to zor se fail hota
     * hai. down() purani do-status wali list wapas lati hai.
     */
    /**
     * Migration aage barhao: PostgreSQL par leaves overlap constraint ko ('pending', 'head_approved', 'approved') tak barhao.
     */
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        $this->replaceConstraint(['pending', 'head_approved', 'approved']);
    }

    /**
     * Rollback: overlap constraint ko purani ('pending', 'approved') list par wapas lao.
     */
    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        $this->replaceConstraint(['pending', 'approved']);
    }

    /** leaves_no_overlap drop karo (agar ho) aur diye gaye status list ke saath dobara lagao. */
    private function replaceConstraint(array $statuses): void
    {
        $list = "'".implode("', '", $statuses)."'";

        // Pehle zor se fail ho (cryptic ALTER error ki bajaye) agar
        // mojooda data rule todta ho — pehle rows theek karo.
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
