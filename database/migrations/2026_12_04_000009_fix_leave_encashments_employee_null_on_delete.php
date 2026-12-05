<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration leave_encashments ki employee FK ko CASCADE se
     * SET NULL karti hai (Master Report 8 P2): encashment payment
     * history employee delete hone par bhi bachni chahiye, audit
     * history ki tarah. Migration 2026_12_04_000007 ne
     * leave_encashments employee_id -> cascadeOnDelete() ke saath
     * banayi thi, is liye employee delete karne se Paid markers mit
     * jate the jo ye sabit karte hain ke paisa diya gaya tha. FK
     * nullOnDelete() ho jati hai: row NULL employee ke saath bach
     * jati hai (din/rate/amount ka snapshot barkarar). employee_id
     * NOT NULL tha, is liye column pehle nullable hota hai. SQLite
     * rebuild repo wale pattern par hai (migrations 210100 /
     * 000006). NAYI migration hai (000007 wali Haroon ke laptop par
     * chal chuki hai — edit NAHI hoti).
     */
    /**
     * Migration aage barhao: leave_encashments.employee_id nullable karo aur FK ko CASCADE se SET NULL karo.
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

    /**
     * Rollback: pehle inkar karo agar NULL employee_id wali row ho, phir FK CASCADE aur column NOT NULL wapas karo.
     */
    public function down(): void
    {
        // Rollback se inkar karo jab tak NULL employee_id wali row ho
        // — purana column NOT NULL tha aur purani FK CASCADE thi, is
        // liye woh rows (delete hue employee ke Paid markers) wapas nahi ja sakti.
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
     * SQLite rebuild (migrations 210100 / 000006 wala pattern): har
     * column aur FK bilkul waisi hi jaisi migration 000007 ne banayi
     * thi, siwae employee_id ke (nullable, ON DELETE $action) — plus
     * (employee_id, year, type) wala unique index.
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
