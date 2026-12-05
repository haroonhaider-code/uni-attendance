<?php // leaves.status mein 'cancelled' value jorti hai — cancel flow ke liye; SQLite par table rebuild hoti hai

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * leaves.status mein 'cancelled' value jorti hai — cancel flow ke liye;
 * SQLite par table rebuild hoti hai.
 */
return new class extends Migration
{
    /**
     * leaves.status enum mein 'cancelled' jorti hai (Panel Round 3 —
     * Cancel flow ko status=cancelled chahiye). Laravel enum() ko
     * PostgreSQL aur SQLite dono par VARCHAR + CHECK constraint ke tor
     * par store karta hai, is liye CHECK ko chaura karna hai —
     * seedha string likhna nahi, use database reject kar dega.
     *
     * P1 (Technical audit): SQLite rebuild se employee_id / decided_by
     * ke FK indexes khatam ho jate the (original table mein foreignId
     * se the) — phir har leaves query poori table scan karti thi. Ab
     * rename ke baad dobara banaye jate hain, up() AUR down() dono mein.
     * PostgreSQL branch pehle CHECK ka naam 'leaves_status_check' maan
     * leti thi — ab naam dynamically dhoondha jata hai
     * (findStatusCheck()), taake alag naam wali constraint migration na tore.
     */
    /**
     * PostgreSQL par leaves.status ki asal CHECK-constraint ka naam
     * dhoondhti hai (P1: kabhi 'leaves_status_check' maan kar na chalo —
     * alag tareeqe se bani database ka naam alag ho sakta hai).
     */
    private function findStatusCheck(): ?string
    {
        $row = DB::selectOne(
            "SELECT conname FROM pg_constraint WHERE conrelid = 'leaves'::regclass AND contype = 'c' AND pg_get_constraintdef(oid) ILIKE '%status%'"
        );

        return $row?->conname;
    }

    /**
     * leaves.status mein 'cancelled' jorti hai (driver ke hisaab se CHECK
     * chaura karti hai ya table rebuild karti hai).
     */
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            if ($name = $this->findStatusCheck()) {
                DB::statement('ALTER TABLE leaves DROP CONSTRAINT "' . $name . '"');
            }
            DB::statement("ALTER TABLE leaves ADD CONSTRAINT leaves_status_check CHECK (status IN ('pending', 'approved', 'rejected', 'cancelled'))");

            return;
        }

        if ($driver === 'sqlite') {
            // SQLite CHECK constraint jagah par drop nahi kar sakta,
            // is liye table dobara banayi jati hai (wahi columns, wahi
            // foreign keys — sirf status CHECK mein 'cancelled' barh jata
            // hai). Foreign keys band kar ke chalti hai taake drop/rename
            // se koi reference na toote.
            //
            // Master Report 7 (Team 2 P1-1): rebuild se composite index bhi
            // khatam ho jata hai jo migration 180500 lagati hai
            // (leaves_employee_id_status_from_date_to_date_index) — yeh us waqt
            // nahi tha jab yeh migration likhi gayi thi, is liye rebuild use
            // dobara nahi banata tha. half_day ki tarah carry karo: pehle live
            // table par check karo, phir rename ke baad dobara banao agar woh tha.
            $hasCompositeIndex = collect(Schema::getIndexes('leaves'))
                ->contains(fn ($i) => ($i['name'] ?? null) === 'leaves_employee_id_status_from_date_to_date_index');
            DB::statement('PRAGMA foreign_keys=OFF');
            try {
                // Round 6 (Technical P2): adhoori pehli run leaves_new
                // peeche chhor jati hai aur dobara run "table already
                // exists" par mar jata hai — pehle leftover drop karo.
                Schema::dropIfExists('leaves_new');
                DB::statement("CREATE TABLE leaves_new (
                    id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                    employee_id INTEGER NOT NULL,
                    type VARCHAR(255) NOT NULL CHECK (type IN ('casual', 'earned', 'sick')),
                    from_date DATE NOT NULL,
                    to_date DATE NOT NULL,
                    reason TEXT NULL,
                    status VARCHAR(255) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'approved', 'rejected', 'cancelled')),
                    decided_by INTEGER NULL,
                    decided_at DATETIME NULL,
                    decision_note TEXT NULL,
                    created_at DATETIME NULL,
                    updated_at DATETIME NULL,
                    FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE CASCADE,
                    FOREIGN KEY (decided_by) REFERENCES users (id) ON DELETE SET NULL
                )");
                DB::statement('INSERT INTO leaves_new (id, employee_id, type, from_date, to_date, reason, status, decided_by, decided_at, decision_note, created_at, updated_at) SELECT id, employee_id, type, from_date, to_date, reason, status, decided_by, decided_at, decision_note, created_at, updated_at FROM leaves');
                Schema::drop('leaves');
                Schema::rename('leaves_new', 'leaves');
                // P1: rebuild FK indexes gira deta hai — dobara banao
                // (employee_id + decided_by), warna is ke baad har leaves
                // query poori table scan karegi.
                DB::statement('CREATE INDEX leaves_employee_id_index ON leaves (employee_id)');
                DB::statement('CREATE INDEX leaves_decided_by_index ON leaves (decided_by)');
                if ($hasCompositeIndex) {
                    DB::statement('CREATE INDEX leaves_employee_id_status_from_date_to_date_index ON leaves (employee_id, status, from_date, to_date)');
                }
            } finally {
                DB::statement('PRAGMA foreign_keys=ON');
            }

            return;
        }

        throw new \RuntimeException("Unsupported database driver for the leaves status migration: {$driver} (supported: sqlite, pgsql).");
    }

    /**
     * leaves.status se 'cancelled' wapas hata deti hai — cancelled leaves
     * hon to rollback mana hai.
     */
    public function down(): void
    {
        // Jab tak cancelled leaves hain, rollback mana hai — value
        // hatane se aisi rows reh jayengi jinhe CHECK reject karega.
        if (DB::table('leaves')->where('status', 'cancelled')->exists()) {
            throw new \RuntimeException('Cannot roll back: cancelled leaves exist. Cancelled leaves ko pehle handle karein (e.g. unhe rejected mein badlein), phir rollback karein.');
        }

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            if ($name = $this->findStatusCheck()) {
                DB::statement('ALTER TABLE leaves DROP CONSTRAINT "' . $name . '"');
            }
            DB::statement("ALTER TABLE leaves ADD CONSTRAINT leaves_status_check CHECK (status IN ('pending', 'approved', 'rejected'))");

            return;
        }

        if ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys=OFF');
            try {
                // Round 6 (Technical P2): wahi leftover-table guard jo up() mein hai.
                Schema::dropIfExists('leaves_new');
                // Item 21: down() pehle half_day column ke BAGHAIR rebuild
                // karta tha (migration 180100 se baad mein aaya) aur uski
                // INSERT list mein woh nahi tha — 180100 ke baad 170200 ka
                // rollback har leave ka half-day flag chup chaap
                // gira deta tha. half_day ko rebuild se guzaro jab bhi woh live
                // table par ho (normal rollback mein hota hai); sirf
                // tab chhoro jab column waqai na ho.
                $hasHalfDay = Schema::hasColumn('leaves', 'half_day');
                $halfDayCol = $hasHalfDay ? ",\n                    half_day TINYINT(1) NOT NULL DEFAULT 0" : '';
                $halfDayInsert = $hasHalfDay ? ', half_day' : '';
                // half_period ke liye wahi rule (migration 200000, yeh
                // bhi is rebuild se nayi hai): ho to carry karo.
                $hasHalfPeriod = Schema::hasColumn('leaves', 'half_period');
                $halfPeriodCol = $hasHalfPeriod ? ",\n                    half_period VARCHAR(255) NULL" : '';
                $halfPeriodInsert = $hasHalfPeriod ? ', half_period' : '';
                // Master Report 7 (Team 2 P1-1): composite index ke liye
                // wahi carry jo migration 180500 lagati hai — 180500 ke
                // baad is migration ka rollback use chup chaap na giraye
                // (normal rollback mein 180500 ki down() pehle chal kar
                // use khud gira deti hai, lekin sirf 170200 ka targeted
                // rollback use warna kho deta), is liye index yahan bhi carry kiya jata hai.
                $hasCompositeIndex = collect(Schema::getIndexes('leaves'))
                    ->contains(fn ($i) => ($i['name'] ?? null) === 'leaves_employee_id_status_from_date_to_date_index');
                DB::statement("CREATE TABLE leaves_new (
                    id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                    employee_id INTEGER NOT NULL,
                    type VARCHAR(255) NOT NULL CHECK (type IN ('casual', 'earned', 'sick')),
                    from_date DATE NOT NULL,
                    to_date DATE NOT NULL,
                    reason TEXT NULL,
                    status VARCHAR(255) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'approved', 'rejected')),
                    decided_by INTEGER NULL,
                    decided_at DATETIME NULL,
                    decision_note TEXT NULL{$halfDayCol}{$halfPeriodCol},
                    created_at DATETIME NULL,
                    updated_at DATETIME NULL,
                    FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE CASCADE,
                    FOREIGN KEY (decided_by) REFERENCES users (id) ON DELETE SET NULL
                )");
                DB::statement('INSERT INTO leaves_new (id, employee_id, type, from_date, to_date, reason, status, decided_by, decided_at, decision_note'.$halfDayInsert.$halfPeriodInsert.', created_at, updated_at) SELECT id, employee_id, type, from_date, to_date, reason, status, decided_by, decided_at, decision_note'.$halfDayInsert.$halfPeriodInsert.', created_at, updated_at FROM leaves');
                Schema::drop('leaves');
                Schema::rename('leaves_new', 'leaves');
                // P1: wahi FK-index restore jo up() mein hai.
                DB::statement('CREATE INDEX leaves_employee_id_index ON leaves (employee_id)');
                DB::statement('CREATE INDEX leaves_decided_by_index ON leaves (decided_by)');
                if ($hasCompositeIndex) {
                    DB::statement('CREATE INDEX leaves_employee_id_status_from_date_to_date_index ON leaves (employee_id, status, from_date, to_date)');
                }
            } finally {
                DB::statement('PRAGMA foreign_keys=ON');
            }

            return;
        }

        throw new \RuntimeException("Unsupported database driver for the leaves status migration: {$driver} (supported: sqlite, pgsql).");
    }
};
