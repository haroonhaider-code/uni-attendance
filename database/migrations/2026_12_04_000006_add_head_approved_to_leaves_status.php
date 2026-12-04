<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Two-step leave approval (2026-12-04, P0-1): add 'head_approved'
     * to the leaves.status list — the intermediate step between
     * 'pending' and 'approved'. A Department Head's approval moves a
     * leave pending -> head_approved (NOT approved, no balance
     * consumed); HR/admin then final-approve head_approved -> approved
     * (balance consumed there). Same widen-the-CHECK pattern as
     * migration 2026_12_03_170200 (which added 'cancelled'): Laravel
     * stores enum() as VARCHAR + CHECK on PostgreSQL and SQLite, so
     * the CHECK is widened — never a blind string write, which the
     * database would reject.
     *
     * SQLite rebuild carries every leaves column added since 170200
     * (half_day, half_period) and recreates the FK indexes plus the
     * composite index (180500) when it was there — same carry rules
     * as 170200's down().
     *
     * NOTE: the PostgreSQL overlap exclusion constraint (migration
     * 180700, leaves_no_overlap) still lists only ('pending',
     * 'approved') — a head_approved row is not covered by it on PG.
     * That is safe in practice: the app-level hasOverlap() now
     * counts head_approved too, so no filing or edit can create an
     * overlapping live leave, and finalApprove() re-checks the
     * approved-only overlap inside its transaction. Extending the
     * exclusion constraint itself is a separate, server-side change.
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
            DB::statement("ALTER TABLE leaves ADD CONSTRAINT leaves_status_check CHECK (status IN ('pending', 'head_approved', 'approved', 'rejected', 'cancelled'))");

            return;
        }

        if ($driver === 'sqlite') {
            $hasCompositeIndex = collect(Schema::getIndexes('leaves'))
                ->contains(fn ($i) => ($i['name'] ?? null) === 'leaves_employee_id_status_from_date_to_date_index');
            // half_day (180100) and half_period (200000) both ran
            // before this migration in a normal sequence — carry them
            // whenever they exist, omit only when genuinely absent.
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

    public function down(): void
    {
        // Refuse to roll back while head_approved leaves exist —
        // dropping the value would leave rows the CHECK rejects.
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
