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
     */
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE leaves DROP CONSTRAINT IF EXISTS leaves_status_check');
            DB::statement("ALTER TABLE leaves ADD CONSTRAINT leaves_status_check CHECK (status IN ('pending', 'approved', 'rejected', 'cancelled'))");

            return;
        }

        if ($driver === 'sqlite') {
            // SQLite cannot drop a CHECK constraint in place, so the
            // table is rebuilt (same columns, same foreign keys — only
            // the status CHECK gains 'cancelled'). Runs with foreign
            // keys off so the drop/rename cannot strand references.
            DB::statement('PRAGMA foreign_keys=OFF');
            try {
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
            DB::statement('ALTER TABLE leaves DROP CONSTRAINT IF EXISTS leaves_status_check');
            DB::statement("ALTER TABLE leaves ADD CONSTRAINT leaves_status_check CHECK (status IN ('pending', 'approved', 'rejected'))");

            return;
        }

        if ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys=OFF');
            try {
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
                    decision_note TEXT NULL,
                    created_at DATETIME NULL,
                    updated_at DATETIME NULL,
                    FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE CASCADE,
                    FOREIGN KEY (decided_by) REFERENCES users (id) ON DELETE SET NULL
                )");
                DB::statement('INSERT INTO leaves_new (id, employee_id, type, from_date, to_date, reason, status, decided_by, decided_at, decision_note, created_at, updated_at) SELECT id, employee_id, type, from_date, to_date, reason, status, decided_by, decided_at, decision_note, created_at, updated_at FROM leaves');
                Schema::drop('leaves');
                Schema::rename('leaves_new', 'leaves');
            } finally {
                DB::statement('PRAGMA foreign_keys=ON');
            }

            return;
        }

        throw new \RuntimeException("Unsupported database driver for the leaves status migration: {$driver} (supported: sqlite, pgsql).");
    }
};
