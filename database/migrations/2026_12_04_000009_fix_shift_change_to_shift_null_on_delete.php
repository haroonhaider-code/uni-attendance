<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration shift_change_requests ki to_shift_id FK ko
     * CASCADE se SET NULL karti hai (Master Report 8 P1):
     * shift-change history shift ke saath delete ho jati thi.
     * Migration 2026_12_04_000008 ne shift_change_requests
     * to_shift_id -> cascadeOnDelete() ke saath banayi thi (uski
     * docblock mein likha bhi tha 'both nullable-on-delete', jo
     * sirf from_shift_id ke liye sach tha). Shift delete karne se
     * har woh request mit jati thi jo employee ko US shift mein le
     * jati thi — aur approved requests HI shift history hain, is
     * liye aisa kabhi nahi hona chahiye. to_shift_id nullOnDelete()
     * ho jati hai, from_shift_id ki tarah: request row NULL target
     * shift ke saath bach jati hai. NAYI migration hai (000008 wali
     * Haroon ke laptop par chal chuki hai — edit NAHI hoti): FK drop
     * karke SET NULL ke saath dobara lagti hai. to_shift_id NOT NULL
     * bhi thi, is liye column pehle nullable hota hai (NOT NULL
     * column par SET NULL wali FK kabhi fire hi nahi ho sakti).
     * SQLite rebuild repo wale pattern par hai (migrations 210100 /
     * 000006): poori table copy, phir (employee_id, status) index
     * aur partial unique live index dobara bante hain.
     */
    /**
     * Migration aage barhao: shift_change_requests.to_shift_id nullable karo aur FK ko CASCADE se SET NULL karo.
     */
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE shift_change_requests ALTER COLUMN to_shift_id DROP NOT NULL');
            DB::statement('ALTER TABLE shift_change_requests DROP CONSTRAINT IF EXISTS shift_change_requests_to_shift_id_foreign');
            DB::statement('ALTER TABLE shift_change_requests ADD CONSTRAINT shift_change_requests_to_shift_id_foreign FOREIGN KEY (to_shift_id) REFERENCES shifts (id) ON DELETE SET NULL');

            return;
        }

        if ($driver === 'sqlite') {
            $this->rebuildSqlite('SET NULL');

            return;
        }

        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE shift_change_requests MODIFY to_shift_id BIGINT UNSIGNED NULL');
            DB::statement('ALTER TABLE shift_change_requests DROP FOREIGN KEY shift_change_requests_to_shift_id_foreign');
            DB::statement('ALTER TABLE shift_change_requests ADD CONSTRAINT shift_change_requests_to_shift_id_foreign FOREIGN KEY (to_shift_id) REFERENCES shifts (id) ON DELETE SET NULL');

            return;
        }

        throw new \RuntimeException("Unsupported database driver for the shift-change FK migration: {$driver} (supported: pgsql, sqlite, mysql).");
    }

    /**
     * Rollback: pehle inkar karo agar NULL to_shift_id wali row ho, phir FK CASCADE aur column NOT NULL wapas karo.
     */
    public function down(): void
    {
        // Rollback se inkar karo jab tak NULL to_shift_id wali row ho
        // — purana column NOT NULL tha aur purani FK CASCADE thi, is
        // liye woh rows (delete hue shift ki history) wapas nahi ja sakti.
        if (DB::table('shift_change_requests')->whereNull('to_shift_id')->exists()) {
            throw new \RuntimeException('Cannot roll back: shift change requests with a deleted target shift (NULL to_shift_id) exist. Restore the shift first, then roll back.');
        }

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE shift_change_requests DROP CONSTRAINT IF EXISTS shift_change_requests_to_shift_id_foreign');
            DB::statement('ALTER TABLE shift_change_requests ADD CONSTRAINT shift_change_requests_to_shift_id_foreign FOREIGN KEY (to_shift_id) REFERENCES shifts (id) ON DELETE CASCADE');
            DB::statement('ALTER TABLE shift_change_requests ALTER COLUMN to_shift_id SET NOT NULL');

            return;
        }

        if ($driver === 'sqlite') {
            $this->rebuildSqlite('CASCADE');

            return;
        }

        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE shift_change_requests DROP FOREIGN KEY shift_change_requests_to_shift_id_foreign');
            DB::statement('ALTER TABLE shift_change_requests ADD CONSTRAINT shift_change_requests_to_shift_id_foreign FOREIGN KEY (to_shift_id) REFERENCES shifts (id) ON DELETE CASCADE');
            DB::statement('ALTER TABLE shift_change_requests MODIFY to_shift_id BIGINT UNSIGNED NOT NULL');

            return;
        }

        throw new \RuntimeException("Unsupported database driver for the shift-change FK migration: {$driver} (supported: pgsql, sqlite, mysql).");
    }

    /**
     * SQLite rebuild (migrations 210100 / 000006 wala pattern): FK
     * table definition mein hota hai, is liye table to_shift_id
     * nullable aur uski FK ON DELETE $action ke saath dobara banti
     * hai (up par SET NULL, down par CASCADE). Baqi har column aur
     * FK bilkul waisi hi jaisi migration 000008 ne banayi thi, plus
     * (employee_id, status) index aur partial unique live index.
     */
    private function rebuildSqlite(string $action): void
    {
        $nullable = $action === 'SET NULL' ? 'NULL' : 'NOT NULL';
        DB::statement('PRAGMA foreign_keys=OFF');
        try {
            Schema::dropIfExists('shift_change_requests_new');
            DB::statement("CREATE TABLE shift_change_requests_new (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                employee_id INTEGER NOT NULL,
                from_shift_id INTEGER NULL,
                to_shift_id INTEGER {$nullable},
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
                FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE CASCADE,
                FOREIGN KEY (from_shift_id) REFERENCES shifts (id) ON DELETE SET NULL,
                FOREIGN KEY (to_shift_id) REFERENCES shifts (id) ON DELETE {$action},
                FOREIGN KEY (head_decided_by) REFERENCES users (id) ON DELETE SET NULL,
                FOREIGN KEY (decided_by) REFERENCES users (id) ON DELETE SET NULL
            )");
            DB::statement('INSERT INTO shift_change_requests_new (id, employee_id, from_shift_id, to_shift_id, effective_from, reason, status, head_decided_by, head_decided_at, head_decision_note, decided_by, decided_at, decision_note, applied_at, created_at, updated_at) SELECT id, employee_id, from_shift_id, to_shift_id, effective_from, reason, status, head_decided_by, head_decided_at, head_decision_note, decided_by, decided_at, decision_note, applied_at, created_at, updated_at FROM shift_change_requests');
            Schema::drop('shift_change_requests');
            Schema::rename('shift_change_requests_new', 'shift_change_requests');
            DB::statement('CREATE INDEX shift_change_requests_employee_id_status_index ON shift_change_requests (employee_id, status)');
            DB::statement("CREATE UNIQUE INDEX shift_changes_live_unique ON shift_change_requests (employee_id, effective_from) WHERE status IN ('pending', 'head_approved', 'approved')");
        } finally {
            DB::statement('PRAGMA foreign_keys=ON');
        }
    }
};
