<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add 'cancelled' to the leaves.status enum (Panel Round 3 — the
     * Cancel flow needs status=cancelled). Laravel stores enum() as a
     * VARCHAR + CHECK constraint on both PostgreSQL and SQLite, so the
     * fix is to widen that CHECK — never a blind string write, which
     * the database would reject.
     *
     * P1 (Technical audit): the SQLite rebuild DROPPED the FK indexes
     * on employee_id / decided_by (the original table had them via
     * foreignId) — every leaves query then table-scanned. They are
     * recreated after the rename, in up() AND down(). The PostgreSQL
     * branch also assumed the CHECK constraint is literally named
     * 'leaves_status_check' — it is now looked up dynamically
     * (findStatusCheck()), so a differently-named constraint cannot
     * break the migration.
     */
    /**
     * Find the actual CHECK-constraint name guarding leaves.status on
     * PostgreSQL (P1: never assume it is 'leaves_status_check' — a
     * differently-created database names it differently).
     */
    private function findStatusCheck(): ?string
    {
        $row = DB::selectOne(
            "SELECT conname FROM pg_constraint WHERE conrelid = 'leaves'::regclass AND contype = 'c' AND pg_get_constraintdef(oid) ILIKE '%status%'"
        );

        return $row?->conname;
    }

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
            // SQLite cannot drop a CHECK constraint in place, so the
            // table is rebuilt (same columns, same foreign keys — only
            // the status CHECK gains 'cancelled'). Runs with foreign
            // keys off so the drop/rename cannot strand references.
            //
            // Master Report 7 (Team 2 P1-1): the rebuild also drops
            // the composite index migration 180500 adds
            // (leaves_employee_id_status_from_date_to_date_index) —
            // it did not exist when this migration was written, so
            // the rebuild never recreated it. Carry it like half_day
            // below: detect it on the live table first, recreate it
            // after the rename when it was there.
            $hasCompositeIndex = collect(Schema::getIndexes('leaves'))
                ->contains(fn ($i) => ($i['name'] ?? null) === 'leaves_employee_id_status_from_date_to_date_index');
            DB::statement('PRAGMA foreign_keys=OFF');
            try {
                // Round 6 (Technical P2): a half-finished first run
                // leaves leaves_new behind and the retry dies on
                // "table already exists" — drop any leftover first.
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
                // P1: the rebuild drops the FK indexes — recreate them
                // (employee_id + decided_by), or every leaves query
                // table-scans from here on.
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

    public function down(): void
    {
        // Refuse to roll back while cancelled leaves exist — dropping
        // the value would leave rows the CHECK rejects.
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
                // Round 6 (Technical P2): same leftover-table guard as up().
                Schema::dropIfExists('leaves_new');
                // Item 21: down() used to rebuild WITHOUT the half_day
                // column (added later by migration 180100) and its
                // INSERT list omitted it — rolling back 170200 after
                // 180100 had run silently dropped every leave's
                // half-day flag. Carry half_day through the rebuild
                // whenever it exists on the live table (it does in a
                // normal rollback sequence); omit it only when the
                // column is genuinely absent.
                $hasHalfDay = Schema::hasColumn('leaves', 'half_day');
                $halfDayCol = $hasHalfDay ? ",\n                    half_day TINYINT(1) NOT NULL DEFAULT 0" : '';
                $halfDayInsert = $hasHalfDay ? ', half_day' : '';
                // Same rule for half_period (migration 200000, also
                // newer than this rebuild): carry it when present.
                $hasHalfPeriod = Schema::hasColumn('leaves', 'half_period');
                $halfPeriodCol = $hasHalfPeriod ? ",\n                    half_period VARCHAR(255) NULL" : '';
                $halfPeriodInsert = $hasHalfPeriod ? ', half_period' : '';
                // Master Report 7 (Team 2 P1-1): same carry for the
                // composite index migration 180500 adds — a rollback
                // of this migration after 180500 must not silently
                // drop it (180500's own down() runs first in a normal
                // rollback and drops it itself, but a targeted
                // rollback of 170200 alone would lose it otherwise).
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
                // P1: same FK-index restore as up().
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
