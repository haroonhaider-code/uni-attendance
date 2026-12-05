<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration paanch history tables ki employee FK ko CASCADE
     * se RESTRICT karti hai (Master Report 8 P1-8): employee delete
     * karne se uski poori history CASCADE-delete ho jati thi —
     * leaves, leave balances, punch corrections, overtime approvals
     * aur shift-change requests sab employee record ke saath mit
     * jate the. History insan se bachni chahiye: paanchon tables par
     * employee FK RESTRICT ho jati hai, is liye jis employee ki koi
     * history ho use delete hi nahi kiya ja sakta (app mein delete zor se fail hoga — pehle history resolve karo, ya employee ko
     * delete karne ki bajaye deactivate karo). attendance_punches
     * RESTRICT hi rehta hai (migration 180300 ne pehle se set kiya
     * tha) aur yahan chhera nahi jata. PostgreSQL / MySQL: FK drop
     * karke ON DELETE RESTRICT ke saath dobara lagti hai. SQLite: FK
     * table definition mein hota hai, is liye har table rebuild
     * hoti hai (repo pattern, migrations 210100 / 000006 / 000009):
     * poori table copy — har column, FK aur index saath le jaya
     * jata hai. leaves apne type/status CHECKs, head-decision
     * columns aur composite (employee_id, status, from_date,
     * to_date) index rakhti hai; corrections punch_type (migration
     * 2026_12_04_000010_add_punch_type_to_corrections alphabetically
     * pehle chalti hai) aur (employee_id, date, punch_type) live
     * partial unique rakhti hain; overtime (employee_id, date)
     * pending+approved partial unique (migration
     * 2026_12_04_000010_fix_overtime_unique_pending_approved
     * alphabetically pehle chalti hai) aur (status, date) index
     * rakhta hai; shift changes to_shift_id nullable SET NULL aur
     * apni live partial unique rakhti hain. PostgreSQL wala leaves
     * overlap exclusion constraint chhera NAHI jata (PG path sirf FK
     * badalta hai). down() paanchon par CASCADE wapas lati hai
     * (purana behaviour) — history mojood ho to bhi rollback safe
     * hai: CASCADE sirf tab farq dalta hai jab employee asal mein
     * delete ho.
     */
    /**
     * Migration aage barhao: paanchon history tables ki employee FK ko RESTRICT karo (swap('RESTRICT')).
     */
    public function up(): void
    {
        $this->swap('RESTRICT');
    }

    /**
     * Rollback: paanchon history tables ki employee FK ko CASCADE wapas karo (swap('CASCADE')).
     */
    public function down(): void
    {
        $this->swap('CASCADE');
    }

    /** Paanchon history tables ki employee FK ko $action par badlo. */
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
     * SQLite rebuilds (migrations 210100 / 000006 / 000009 wala
     * pattern): har history table ke liye ek _new table, poori copy,
     * phir drop + rename + har index dobara. $action employee FK ka
     * action hai (up par RESTRICT, down par CASCADE).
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

    /**
     * SQLite rebuild: leaves table dobara banao — employee FK ON DELETE $action, baqi sab columns/FKs/indexes waisi hi.
     */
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

    /**
     * SQLite rebuild: leave_balances table dobara banao — employee FK ON DELETE $action, baqi sab waisa hi.
     */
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

    /**
     * SQLite rebuild: punch_correction_requests table dobara banao — employee FK ON DELETE $action, punch_type aur live partial unique saath.
     */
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

    /**
     * SQLite rebuild: overtime_approvals table dobara banao — employee FK ON DELETE $action, status CHECK aur live partial unique saath.
     */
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

    /**
     * SQLite rebuild: shift_change_requests table dobara banao — employee FK ON DELETE $action, to_shift_id SET NULL aur live partial unique saath.
     */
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
