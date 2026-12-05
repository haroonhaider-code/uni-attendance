<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration PostgreSQL wale leaves overlap exclusion
     * constraint ko half-day aware banati hai (Round 8 fix, Panel).
     * Constraint (migration 180700, 000009 ne head_approved tak
     * barhaya) sirf daterange(from_date, to_date, '[]') compare
     * karta tha, half-day ka koi farq nahi — is liye ek hi din ki
     * do complementary half-day leaves (first_half + second_half),
     * jinhein app-level hasOverlap() / isComplementaryHalf() ijazat
     * deta hai (0.5 + 0.5 = ek poora din), PostgreSQL par 23xxx
     * exclusion violation se block ho jati thi. Fix: daterange ki
     * jagah half-day-aware tsrange. Ek din ki first_half us din ke
     * [00:00, 12:00) cover karti hai, second_half [12:00, 24:00),
     * aur baqi sab (full-day leave, multi-day leave, ya ek din se
     * zyada wali half-day row — jo app kabhi file nahi karta)
     * [from_date ki 00:00, to_date ke agle din ki 00:00) cover karta
     * hai. tsrange '[)' bounds use karta hai, is liye ek din ke
     * dono hisse dopahar 12 baje chhoo kar bhi overlap nahi karte,
     * jabke poora din dono hisson se overlap karta hai, wohi half
     * apne jaisi se overlap karta hai, aur aas-paas wale poore din
     * overlap nahi karte — bilkul app-level rule, ab database se
     * bhi enforce. Full-day overlap protection waisi hi hai:
     * full-day leave apni dates ki har leave se takrati hai, half
     * ho ya full. Sirf PostgreSQL, 180700 / 000009 wale pattern
     * par: SQLite/MySQL par no-op (wahan exclusion constraint nahi
     * hota — laptop par app-level check hi protection hai). down()
     * 000009 wala daterange constraint wapas lati hai (jo half-day
     * wali ghalat block dobara le aata hai — 'down' ka matlab yehi
     * hai yahan). btree_gist employee_id equality ke liye ab bhi
     * chahiye (neeche CREATE EXTENSION tab no-op hai jab DEPLOY.md
     * §2 ke mutabiq pehle se bana ho, 180700 jaisa).
     *
     *
     */
    /**
     * Migration aage barhao: PostgreSQL par leaves overlap constraint ko half-day-aware tsrange se badlo.
     */
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        $this->replaceConstraint(['pending', 'head_approved', 'approved']);
    }

    /**
     * Rollback: overlap constraint ko 000009 wala daterange form wapas lao (half-day wali ghalat block dobara aa jayegi).
     */
    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        $list = "'pending', 'head_approved', 'approved'";

        DB::statement('ALTER TABLE leaves DROP CONSTRAINT IF EXISTS leaves_no_overlap');
        DB::statement("ALTER TABLE leaves ADD CONSTRAINT leaves_no_overlap EXCLUDE USING gist (employee_id WITH =, daterange(from_date, to_date, '[]') WITH &&) WHERE (status IN ({$list}))");
    }

    /** leaves_no_overlap drop karo (agar ho) aur half-day-aware range + diye gaye status list ke saath dobara lagao. */
    private function replaceConstraint(array $statuses): void
    {
        $list = "'".implode("', '", $statuses)."'";

        // Zor se fail ho (cryptic ALTER error ki bajaye) agar mojooda
        // data rule todta ho — pehle rows theek karo. Check mein WOHI
        // half-day-aware range use hoti hai jo constraint mein hai, is
        // liye pehle se file hui complementary first_half +
        // second_half pair violation nahi gini jati (purana daterange
        // check migration ko bilkul usi pair par fail kar deta).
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
     * Ek leave row ki half-day-aware time range, tsrange expression
     * ke tor par. $alias column names ko qualify karta hai ('a' / 'b'
     * violation self-join ke liye, '' constraint ke andar bare
     * columns ke liye).
     *
     * Shuru: ek din ki second_half ho to dopahar 12, warna from_date
     * ki aadhi raat. Khatam: ek din ki first_half ho to dopahar 12,
     * warna to_date ke agle din ki aadhi raat. Ek din se zyada wali
     * half-day row (app kabhi file nahi karta) poori range par girti
     * hai, is liye ehtiyat se full day ki tarah treat hoti hai.
     * Expression immutable hai (column refs + CASE + timestamps par
     * interval arithmetic), jaisa exclusion constraint ko chahiye hota hai.
     */
    private function halfAwareRange(string $alias): string
    {
        $c = $alias === '' ? '' : $alias.'.';

        return "tsrange({$c}from_date::timestamp + CASE WHEN {$c}half_day AND {$c}from_date = {$c}to_date AND {$c}half_period = 'second_half' THEN INTERVAL '12 hours' ELSE INTERVAL '0 hours' END, CASE WHEN {$c}half_day AND {$c}from_date = {$c}to_date AND {$c}half_period = 'first_half' THEN {$c}from_date::timestamp + INTERVAL '12 hours' ELSE ({$c}to_date + 1)::timestamp END)";
    }
};
