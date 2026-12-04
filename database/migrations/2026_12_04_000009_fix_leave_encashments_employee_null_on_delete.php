<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Master Report 8 P2: encashment payment history must survive
     * an employee deletion, like audit history.
     *
     * Migration 2026_12_04_000007 created leave_encashments with
     * employee_id -> cascadeOnDelete(), so deleting an employee
     * deleted the Paid markers that prove money was paid. The FK
     * becomes nullOnDelete(): the row survives with a NULL employee
     * (days/rate/amount snapshot intact). employee_id was NOT NULL,
     * so the column becomes nullable first. SQLite rebuild follows
     * the repo's rebuild pattern (migrations 210100 / 000006).
     *
     * NEW migration (the 000007 migration already ran on Haroon's
     * laptop — it is NOT edited).
     */
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE leave_encashments ALTER COLUMN employee_id DROP NOT NULL');
            DB::statement('ALTER TABLE leave_encashments DROP CONSTRAINT IF EXISTS leave_encashments_employee_id_foreign');
            DB::statement('ALTER TABLE leave_encashments ADD CONSTRAINT leave_encashments_employee_id_foreign FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE SET NULL');

            return;
        }

        if ($driver === 'sqlite') {
            $this->rebuildSqlite('SET NULL');

            return;
        }

        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE leave_encashments MODIFY employee_id BIGINT UNSIGNED NULL');
            DB::statement('ALTER TABLE leave_encashments DROP FOREIGN KEY leave_encashments_employee_id_foreign');
            DB::statement('ALTER TABLE leave_encashments ADD CONSTRAINT leave_encashments_employee_id_foreign FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE SET NULL');

            return;
        }

        throw new \RuntimeException("Unsupported database driver for the encashment FK migration: {$driver} (supported: pgsql, sqlite, mysql).");
    }

    public function down(): void
    {
        // Refuse to roll back while a NULL employee_id exists — the
        // old column was NOT NULL and the old FK was CASCADE, so
        // those rows (Paid markers of a deleted employee) cannot go back.
        if (DB::table('leave_encashments')->whereNull('employee_id')->exists()) {
            throw new \RuntimeException('Cannot roll back: leave encashments with a deleted employee (NULL employee_id) exist. Those Paid markers cannot be re-attached to a deleted employee.');
        }

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE leave_encashments DROP CONSTRAINT IF EXISTS leave_encashments_employee_id_foreign');
            DB::statement('ALTER TABLE leave_encashments ADD CONSTRAINT leave_encashments_employee_id_foreign FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE CASCADE');
            DB::statement('ALTER TABLE leave_encashments ALTER COLUMN employee_id SET NOT NULL');

            return;
        }

        if ($driver === 'sqlite') {
            $this->rebuildSqlite('CASCADE');

            return;
        }

        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE leave_encashments DROP FOREIGN KEY leave_encashments_employee_id_foreign');
            DB::statement('ALTER TABLE leave_encashments ADD CONSTRAINT leave_encashments_employee_id_foreign FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE CASCADE');
            DB::statement('ALTER TABLE leave_encashments MODIFY employee_id BIGINT UNSIGNED NOT NULL');

            return;
        }

        throw new \RuntimeException("Unsupported database driver for the encashment FK migration: {$driver} (supported: pgsql, sqlite, mysql).");
    }

    /**
     * SQLite rebuild (pattern from migrations 210100 / 000006):
     * carries every column and FK exactly as migration 000007
     * created them, except employee_id (nullable, ON DELETE
     * $action), plus the unique (employee_id, year, type) index.
     */
    private function rebuildSqlite(string $action): void
    {
        $nullable = $action === 'SET NULL' ? 'NULL' : 'NOT NULL';
        DB::statement('PRAGMA foreign_keys=OFF');
        try {
            Schema::dropIfExists('leave_encashments_new');
            DB::statement("CREATE TABLE leave_encashments_new (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                employee_id INTEGER {$nullable},
                year INTEGER NOT NULL,
                type VARCHAR(255) NOT NULL,
                encashable_days NUMERIC(8, 1) NOT NULL DEFAULT 0,
                rate_per_day NUMERIC(10, 2) NULL,
                amount NUMERIC(12, 2) NOT NULL DEFAULT 0,
                status VARCHAR(255) NOT NULL DEFAULT 'unpaid',
                paid_by INTEGER NULL,
                paid_at DATETIME NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE {$action},
                FOREIGN KEY (paid_by) REFERENCES users (id) ON DELETE SET NULL
            )");
            DB::statement('INSERT INTO leave_encashments_new (id, employee_id, year, type, encashable_days, rate_per_day, amount, status, paid_by, paid_at, created_at, updated_at) SELECT id, employee_id, year, type, encashable_days, rate_per_day, amount, status, paid_by, paid_at, created_at, updated_at FROM leave_encashments');
            Schema::drop('leave_encashments');
            Schema::rename('leave_encashments_new', 'leave_encashments');
            DB::statement('CREATE UNIQUE INDEX leave_encashments_employee_id_year_type_unique ON leave_encashments (employee_id, year, type)');
        } finally {
            DB::statement('PRAGMA foreign_keys=ON');
        }
    }
};
