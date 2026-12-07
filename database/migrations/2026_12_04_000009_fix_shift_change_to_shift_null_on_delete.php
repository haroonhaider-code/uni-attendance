<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Master Report 8 P1: shift-change history was deleted with the shift.
     *
     * Migration 2026_12_04_000008 created shift_change_requests with
     * to_shift_id -> cascadeOnDelete() (its own docblock even says
     * "both nullable-on-delete", which was only true for
     * from_shift_id). Deleting a shift therefore deleted every
     * request that moved an employee TO it - the approved requests
     * ARE the shift history, so that must never happen. to_shift_id
     * becomes nullOnDelete(), like from_shift_id: the request row
     * survives with a NULL target shift.
     *
     * NEW migration (the 000008 migration already ran on Haroon's
     * laptop - it is NOT edited): the FK is dropped and re-added as
     * SET NULL. to_shift_id was also NOT NULL, so the column becomes
     * nullable first (a SET NULL FK on a NOT NULL column can never
     * fire). SQLite rebuild follows the repo's rebuild pattern
     * (migrations 210100 / 000006): full table copy, then the
     * (employee_id, status) index and the partial unique live index
     * are recreated.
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

    public function down(): void
    {
        // Refuse to roll back while a NULL to_shift_id exists - the
        // old column was NOT NULL and the old FK was CASCADE, so
        // those rows (history of a deleted shift) cannot go back.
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
     * SQLite rebuild (pattern from migrations 210100 / 000006):
     * the FK lives in the table definition, so the table is rebuilt
     * with to_shift_id nullable and its FK ON DELETE $action
     * (SET NULL up, CASCADE down). Carries every other column and
     * FK exactly as migration 000008 created them, plus the
     * (employee_id, status) index and the partial unique live index.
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
