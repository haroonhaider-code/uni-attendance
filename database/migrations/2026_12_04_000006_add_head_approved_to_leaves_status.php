<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration leaves.status mein 'head_approved' add karti
     * hai — two-step leave approval (2026-12-04, P0-1), pending aur
     * approved ke beech ka step. Department Head ki approval leave
     * ko pending -> head_approved karti hai (approved NAHI, balance
     * nahi kat-ta); phir HR/admin head_approved -> approved karte
     * hain (balance wahan kat-ta hai). CHECK ko chaura karne ka wohi
     * pattern hai jo migration 2026_12_03_170200 ne 'cancelled' ke
     * liye use kiya tha: Laravel PostgreSQL aur SQLite par enum()
     * ko VARCHAR + CHECK ke tor par store karta hai, is liye CHECK
     * chaura hota hai — kabhi blind string write nahi, jise database
     * reject kar dega. SQLite rebuild mein 170200 ke baad ke saare
     * leaves columns (half_day, half_period) saath le jaye jate
     * hain, FK indexes aur composite index (180500) bhi dobara
     * bante hain. NOTE: PostgreSQL ka overlap exclusion constraint
     * (migration 180700, leaves_no_overlap) abhi bhi sirf
     * ('pending', 'approved') list karta hai — head_approved row PG
     * par us se cover nahi hoti. Amal mein safe hai: app-level
     * hasOverlap() head_approved ko bhi ginta hai, is liye koi
     * filing ya edit overlapping live leave nahi bana sakti, aur
     * finalApprove() apni transaction mein approved-only overlap
     * dobara check karta hai. Exclusion constraint ko barhana alag
     * server-side change hai (migration 000009 mein hua).
     *
     *
     */
    /**
     * leaves par status se mutaliq CHECK constraint ka naam dhoondo (naam assume nahi karna).
     */
    private function findStatusCheck(): ?string
    {
        $row = DB::selectOne(
            "SELECT conname FROM pg_constraint WHERE conrelid = 'leaves'::regclass AND contype = 'c' AND pg_get_constraintdef(oid) ILIKE '%status%'"
        );

        return $row?->conname;
    }

    /**
     * Migration aage barhao: leaves.status CHECK mein 'head_approved' add karo (PostgreSQL par CHECK badlo, SQLite par table rebuild karo).
     */
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            if ($name = $this->findStatusCheck()) {
                DB::statement('ALTER TABLE leaves DROP CONSTRAINT "' . $name . '"');
            }
            DB::statement("ALTER TABLE leaves ADD CONSTRAINT leaves_status_check CHECK (status IN ('pending', 'head_approved', 'approved', 'rejected', 'cancelled'))");

            return;
        }

        if ($driver === 'sqlite') {
            $hasCompositeIndex = collect(Schema::getIndexes('leaves'))
                ->contains(fn ($i) => ($i['name'] ?? null) === 'leaves_employee_id_status_from_date_to_date_index');
            // half_day (180100) aur half_period (200000) dono is migration se pehle
            // normal sequence mein chal chuke hote hain — jab mojood hon to saath le jao,
            // sirf tab chhoro jab waqai na hon.
            $hasHalfDay = Schema::hasColumn('leaves', 'half_day');
            $halfDayCol = $hasHalfDay ? ",\n                    half_day TINYINT(1) NOT NULL DEFAULT 0" : '';
            $halfDayInsert = $hasHalfDay ? ', half_day' : '';
            $hasHalfPeriod = Schema::hasColumn('leaves', 'half_period');
            $halfPeriodCol = $hasHalfPeriod ? ",\n                    half_period VARCHAR(255) NULL" : '';
            $halfPeriodInsert = $hasHalfPeriod ? ', half_period' : '';
            DB::statement('PRAGMA foreign_keys=OFF');
            try {
                Schema::dropIfExists('leaves_new');
                DB::statement("CREATE TABLE leaves_new (
                    id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                    employee_id INTEGER NOT NULL,
                    type VARCHAR(255) NOT NULL CHECK (type IN ('casual', 'earned', 'sick')),
                    from_date DATE NOT NULL,
                    to_date DATE NOT NULL,
                    reason TEXT NULL,
                    status VARCHAR(255) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'head_approved', 'approved', 'rejected', 'cancelled')),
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
     * Rollback: pehle inkar karo agar head_approved leaves hon, phir 'head_approved' ko status CHECK se hatao.
     */
    public function down(): void
    {
        // Rollback se inkar karo jab tak head_approved leaves hon —
        // value hata di to woh rows CHECK reject kar dega.
        if (DB::table('leaves')->where('status', 'head_approved')->exists()) {
            throw new \RuntimeException('Cannot roll back: head_approved leaves exist. Head-approved leaves ko pehle handle karein (HR se final approve ya reject karwayein), phir rollback karein.');
        }

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            if ($name = $this->findStatusCheck()) {
                DB::statement('ALTER TABLE leaves DROP CONSTRAINT "' . $name . '"');
            }
            DB::statement("ALTER TABLE leaves ADD CONSTRAINT leaves_status_check CHECK (status IN ('pending', 'approved', 'rejected', 'cancelled'))");

            return;
        }

        if ($driver === 'sqlite') {
            $hasCompositeIndex = collect(Schema::getIndexes('leaves'))
                ->contains(fn ($i) => ($i['name'] ?? null) === 'leaves_employee_id_status_from_date_to_date_index');
            $hasHalfDay = Schema::hasColumn('leaves', 'half_day');
            $halfDayCol = $hasHalfDay ? ",\n                    half_day TINYINT(1) NOT NULL DEFAULT 0" : '';
            $halfDayInsert = $hasHalfDay ? ', half_day' : '';
            $hasHalfPeriod = Schema::hasColumn('leaves', 'half_period');
            $halfPeriodCol = $hasHalfPeriod ? ",\n                    half_period VARCHAR(255) NULL" : '';
            $halfPeriodInsert = $hasHalfPeriod ? ', half_period' : '';
            DB::statement('PRAGMA foreign_keys=OFF');
            try {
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
                    decision_note TEXT NULL{$halfDayCol}{$halfPeriodCol},
                    created_at DATETIME NULL,
                    updated_at DATETIME NULL,
                    FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE CASCADE,
                    FOREIGN KEY (decided_by) REFERENCES users (id) ON DELETE SET NULL
                )");
                DB::statement('INSERT INTO leaves_new (id, employee_id, type, from_date, to_date, reason, status, decided_by, decided_at, decision_note'.$halfDayInsert.$halfPeriodInsert.', created_at, updated_at) SELECT id, employee_id, type, from_date, to_date, reason, status, decided_by, decided_at, decision_note'.$halfDayInsert.$halfPeriodInsert.', created_at, updated_at FROM leaves');
                Schema::drop('leaves');
                Schema::rename('leaves_new', 'leaves');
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
