<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Master Report 8 P1-8: deleting an employee CASCADE-deleted
     * their whole history — leaves, leave balances, punch
     * corrections, overtime approvals and shift-change requests all
     * vanished with the employee record. History must survive the
     * person: the employee FK on all five tables becomes RESTRICT,
     * so an employee with any history cannot be deleted at all
     * (the delete fails loudly in the app — resolve the history
     * first, or deactivate the employee instead of deleting them).
     * attendance_punches stays RESTRICT as-is (migration 180300
     * already set it) and is NOT touched here.
     *
     * PostgreSQL / MySQL: drop the FK and re-add it ON DELETE
     * RESTRICT. SQLite: the FK lives in the table definition, so
     * each table is rebuilt (repo pattern, migrations 210100 /
     * 000006 / 000009): full table copy carrying EVERY column, FK
     * and index — leaves keeps its type/status CHECKs, head-decision
     * columns and composite (employee_id, status, from_date,
     * to_date) index; corrections keeps punch_type (migration
     * 2026_12_04_000010_add_punch_type_to_corrections runs first
     * alphabetically) and the (employee_id, date, punch_type) live
     * partial unique; overtime keeps the (employee_id, date)
     * pending+approved partial unique (migration
     * 2026_12_04_000010_fix_overtime_unique_pending_approved runs
     * first alphabetically) and its (status, date) index;
     * shift changes keep to_shift_id nullable SET NULL and their
     * live partial unique. The PostgreSQL leaves overlap exclusion
     * constraint is NOT touched (PG path only swaps the FK).
     *
     * down() restores CASCADE on all five (the old behaviour) —
     * a rollback while history exists is still safe: CASCADE only
     * matters when an employee is actually deleted.
     */
    public function up(): void
    {
        $this->swap('RESTRICT');
    }

    public function down(): void
    {
        $this->swap('CASCADE');
    }

    /** Swap the employee FK on all five history tables to $action. */
    private function swap(string $action): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql' || $driver === 'mysql') {
            foreach (['leaves', 'leave_balances', 'punch_correction_requests', 'overtime_approvals', 'shift_change_requests'] as $table) {
                if ($driver === 'pgsql') {
                    DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$table}_employee_id_foreign");
                    DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_employee_id_foreign FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE {$action}");
                } else {
                    DB::statement("ALTER TABLE {$table} DROP FOREIGN KEY {$table}_employee_id_foreign");
                    DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_employee_id_foreign FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE {$action}");
                }
            }

            return;
        }

        if ($driver === 'sqlite') {
            $this->rebuildSqlite($action);

            return;
        }

        throw new \RuntimeException("Unsupported database driver for the employee-history FK migration: {$driver} (supported: pgsql, sqlite, mysql).");
    }

    /**
     * SQLite rebuilds (pattern from migrations 210100 / 000006 /
     * 000009): one _new table per history table, full copy, then
     * drop + rename + recreate every index. $action is the employee
     * FK action (RESTRICT up, CASCADE down).
     */
    private function rebuildSqlite(string $action): void
    {
        DB::statement('PRAGMA foreign_keys=OFF');
        try {
            $this->rebuildLeaves($action);
            $this->rebuildLeaveBalances($action);
            $this->rebuildCorrections($action);
            $this->rebuildOvertime($action);
            $this->rebuildShiftChanges($action);
        } finally {
            DB::statement('PRAGMA foreign_keys=ON');
        }
    }

    private function rebuildLeaves(string $action): void
    {
        Schema::dropIfExists('leaves_new');
        DB::statement("CREATE TABLE leaves_new (
            id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
            employee_id INTEGER NOT NULL,
            type VARCHAR(255) NOT NULL CHECK (\"type\" IN ('casual', 'earned', 'sick')),
            from_date DATE NOT NULL,
            to_date DATE NOT NULL,
            reason TEXT NULL,
            status VARCHAR(255) NOT NULL DEFAULT 'pending' CHECK (\"status\" IN ('pending', 'head_approved', 'approved', 'rejected', 'cancelled')),
            half_day INTEGER NOT NULL DEFAULT 0,
            half_period VARCHAR(20) NULL,
            head_decided_by INTEGER NULL,
            head_decided_at DATETIME NULL,
            head_decision_note TEXT NULL,
            decided_by INTEGER NULL,
            decided_at DATETIME NULL,
            decision_note TEXT NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE {$action},
            FOREIGN KEY (head_decided_by) REFERENCES users (id) ON DELETE SET NULL,
            FOREIGN KEY (decided_by) REFERENCES users (id) ON DELETE SET NULL
        )");
        DB::statement('INSERT INTO leaves_new (id, employee_id, type, from_date, to_date, reason, status, half_day, half_period, head_decided_by, head_decided_at, head_decision_note, decided_by, decided_at, decision_note, created_at, updated_at) SELECT id, employee_id, type, from_date, to_date, reason, status, half_day, half_period, head_decided_by, head_decided_at, head_decision_note, decided_by, decided_at, decision_note, created_at, updated_at FROM leaves');
        Schema::drop('leaves');
        Schema::rename('leaves_new', 'leaves');
        DB::statement('CREATE INDEX leaves_employee_id_index ON leaves (employee_id)');
        DB::statement('CREATE INDEX leaves_head_decided_by_index ON leaves (head_decided_by)');
        DB::statement('CREATE INDEX leaves_decided_by_index ON leaves (decided_by)');
        DB::statement('CREATE INDEX leaves_employee_id_status_from_date_to_date_index ON leaves (employee_id, status, from_date, to_date)');
    }

    private function rebuildLeaveBalances(string $action): void
    {
        Schema::dropIfExists('leave_balances_new');
        DB::statement("CREATE TABLE leave_balances_new (
            id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
            employee_id INTEGER NOT NULL,
            year INTEGER NOT NULL,
            type VARCHAR(255) NOT NULL CHECK (\"type\" IN ('casual', 'earned', 'sick')),
            entitled INTEGER NOT NULL DEFAULT 0,
            used INTEGER NOT NULL DEFAULT 0,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE {$action}
        )");
        DB::statement('INSERT INTO leave_balances_new (id, employee_id, year, type, entitled, used, created_at, updated_at) SELECT id, employee_id, year, type, entitled, used, created_at, updated_at FROM leave_balances');
        Schema::drop('leave_balances');
        Schema::rename('leave_balances_new', 'leave_balances');
        DB::statement('CREATE INDEX leave_balances_employee_id_index ON leave_balances (employee_id)');
        DB::statement('CREATE UNIQUE INDEX leave_balances_employee_id_year_type_unique ON leave_balances (employee_id, year, type)');
    }

    private function rebuildCorrections(string $action): void
    {
        Schema::dropIfExists('punch_correction_requests_new');
        DB::statement("CREATE TABLE punch_correction_requests_new (
            id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
            employee_id INTEGER NOT NULL,
            date DATE NOT NULL,
            claimed_in TIME NULL,
            claimed_out TIME NULL,
            reason TEXT NOT NULL,
            status VARCHAR(255) NOT NULL DEFAULT 'pending' CHECK (\"status\" IN ('pending', 'approved', 'rejected')),
            decided_by INTEGER NULL,
            decided_at DATETIME NULL,
            decision_note TEXT NULL,
            head_decided_by INTEGER NULL,
            head_decided_at DATETIME NULL,
            head_decision_note TEXT NULL,
            punch_type VARCHAR(10) NOT NULL DEFAULT 'both',
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE {$action},
            FOREIGN KEY (decided_by) REFERENCES users (id) ON DELETE SET NULL,
            FOREIGN KEY (head_decided_by) REFERENCES users (id) ON DELETE SET NULL
        )");
        DB::statement('INSERT INTO punch_correction_requests_new (id, employee_id, date, claimed_in, claimed_out, reason, status, decided_by, decided_at, decision_note, head_decided_by, head_decided_at, head_decision_note, punch_type, created_at, updated_at) SELECT id, employee_id, date, claimed_in, claimed_out, reason, status, decided_by, decided_at, decision_note, head_decided_by, head_decided_at, head_decision_note, punch_type, created_at, updated_at FROM punch_correction_requests');
        Schema::drop('punch_correction_requests');
        Schema::rename('punch_correction_requests_new', 'punch_correction_requests');
        DB::statement('CREATE INDEX punch_correction_requests_employee_id_index ON punch_correction_requests (employee_id)');
        DB::statement('CREATE INDEX punch_correction_requests_decided_by_index ON punch_correction_requests (decided_by)');
        DB::statement('CREATE INDEX punch_correction_requests_head_decided_by_index ON punch_correction_requests (head_decided_by)');
        DB::statement("CREATE UNIQUE INDEX punch_corrections_live_unique ON punch_correction_requests (employee_id, date, punch_type) WHERE status IN ('pending', 'approved')");
    }

    private function rebuildOvertime(string $action): void
    {
        Schema::dropIfExists('overtime_approvals_new');
        DB::statement("CREATE TABLE overtime_approvals_new (
            id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
            employee_id INTEGER NOT NULL,
            date DATE NOT NULL,
            minutes INTEGER NOT NULL,
            status VARCHAR(255) NOT NULL DEFAULT 'pending' CHECK (\"status\" IN ('pending', 'approved', 'rejected')),
            note TEXT NULL,
            decision_note TEXT NULL,
            decided_by INTEGER NULL,
            decided_at DATETIME NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE {$action},
            FOREIGN KEY (decided_by) REFERENCES users (id) ON DELETE SET NULL
        )");
        DB::statement('INSERT INTO overtime_approvals_new (id, employee_id, date, minutes, status, note, decision_note, decided_by, decided_at, created_at, updated_at) SELECT id, employee_id, date, minutes, status, note, decision_note, decided_by, decided_at, created_at, updated_at FROM overtime_approvals');
        Schema::drop('overtime_approvals');
        Schema::rename('overtime_approvals_new', 'overtime_approvals');
        DB::statement('CREATE INDEX overtime_approvals_employee_id_index ON overtime_approvals (employee_id)');
        DB::statement('CREATE INDEX overtime_approvals_decided_by_index ON overtime_approvals (decided_by)');
        DB::statement('CREATE INDEX overtime_approvals_status_date_index ON overtime_approvals (status, date)');
        DB::statement("CREATE UNIQUE INDEX overtime_approvals_live_unique ON overtime_approvals (employee_id, date) WHERE status IN ('pending', 'approved')");
    }

    private function rebuildShiftChanges(string $action): void
    {
        Schema::dropIfExists('shift_change_requests_new');
        DB::statement("CREATE TABLE shift_change_requests_new (
            id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
            employee_id INTEGER NOT NULL,
            from_shift_id INTEGER NULL,
            to_shift_id INTEGER NULL,
            effective_from DATE NOT NULL,
            reason VARCHAR(1000) NOT NULL,
            status VARCHAR(255) NOT NULL DEFAULT 'pending',
            head_decided_by INTEGER NULL,
            head_decided_at DATETIME NULL,
            head_decision_note TEXT NULL,
            decided_by INTEGER NULL,
            decided_at DATETIME NULL,
            decision_note TEXT NULL,
            applied_at DATETIME NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE {$action},
            FOREIGN KEY (from_shift_id) REFERENCES shifts (id) ON DELETE SET NULL,
            FOREIGN KEY (to_shift_id) REFERENCES shifts (id) ON DELETE SET NULL,
            FOREIGN KEY (head_decided_by) REFERENCES users (id) ON DELETE SET NULL,
            FOREIGN KEY (decided_by) REFERENCES users (id) ON DELETE SET NULL
        )");
        DB::statement('INSERT INTO shift_change_requests_new (id, employee_id, from_shift_id, to_shift_id, effective_from, reason, status, head_decided_by, head_decided_at, head_decision_note, decided_by, decided_at, decision_note, applied_at, created_at, updated_at) SELECT id, employee_id, from_shift_id, to_shift_id, effective_from, reason, status, head_decided_by, head_decided_at, head_decision_note, decided_by, decided_at, decision_note, applied_at, created_at, updated_at FROM shift_change_requests');
        Schema::drop('shift_change_requests');
        Schema::rename('shift_change_requests_new', 'shift_change_requests');
        DB::statement('CREATE INDEX shift_change_requests_employee_id_status_index ON shift_change_requests (employee_id, status)');
        DB::statement("CREATE UNIQUE INDEX shift_changes_live_unique ON shift_change_requests (employee_id, effective_from) WHERE status IN ('pending', 'head_approved', 'approved')");
    }
};
