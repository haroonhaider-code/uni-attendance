<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Round 3 (Team 2 P2): the punch source enum had no 'manual' or
     * 'correction' value, so HR manual punches and approved correction
     * punches were both saved as 'mobile' and could only be told apart
     * by parsing the note. The enum gains both values; existing rows
     * are backfilled from their notes ('Punch correction #…' →
     * 'correction', 'HR correction:…' → 'manual'). Anything else saved
     * as 'mobile' stays 'mobile' (a genuine mobile punch).
     *
     * - PostgreSQL: the enum is a CHECK constraint — drop the old one
     *   (found by lookup, never assumed by name), backfill, add the
     *   new one.
     * - SQLite: the CHECK lives in the table definition — rebuild the
     *   table (same pattern as migration 180300), then backfill.
     * - MySQL: MODIFY the ENUM column, then backfill.
     */
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            // Drop every CHECK constraint on attendance_punches that
            // mentions the source column (Laravel names it
            // attendance_punches_source_check, but look it up instead
            // of assuming).
            $checks = DB::select(
                "SELECT conname FROM pg_constraint WHERE conrelid = 'attendance_punches'::regclass AND contype = 'c' AND pg_get_constraintdef(oid) LIKE '%source%'"
            );
            foreach ($checks as $check) {
                DB::statement('ALTER TABLE attendance_punches DROP CONSTRAINT "'.$check->conname.'"');
            }
            $this->backfill();
            DB::statement("ALTER TABLE attendance_punches ADD CONSTRAINT attendance_punches_source_check CHECK (source IN ('biometric', 'mobile', 'csv_import', 'manual', 'correction'))");

            return;
        }

        if ($driver === 'sqlite') {
            $this->rebuildSqlite("CHECK (source IN ('biometric', 'mobile', 'csv_import', 'manual', 'correction'))");
            $this->backfill();

            return;
        }

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE attendance_punches MODIFY source ENUM('biometric', 'mobile', 'csv_import', 'manual', 'correction') NOT NULL DEFAULT 'biometric'");
            $this->backfill();

            return;
        }

        throw new \RuntimeException("Unsupported database driver for the punch source migration: {$driver} (supported: pgsql, sqlite, mysql).");
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        // Backfill first: no row may hold a value the old enum forbids.
        DB::statement("UPDATE attendance_punches SET source = 'mobile' WHERE source IN ('manual', 'correction')");

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE attendance_punches DROP CONSTRAINT IF EXISTS attendance_punches_source_check');
            DB::statement("ALTER TABLE attendance_punches ADD CONSTRAINT attendance_punches_source_check CHECK (source IN ('biometric', 'mobile', 'csv_import'))");

            return;
        }

        if ($driver === 'sqlite') {
            $this->rebuildSqlite("CHECK (source IN ('biometric', 'mobile', 'csv_import'))");

            return;
        }

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE attendance_punches MODIFY source ENUM('biometric', 'mobile', 'csv_import') NOT NULL DEFAULT 'biometric'");

            return;
        }

        throw new \RuntimeException("Unsupported database driver for the punch source migration: {$driver} (supported: pgsql, sqlite, mysql).");
    }

    /** Re-label existing rows from their notes (see class docblock). */
    private function backfill(): void
    {
        DB::statement("UPDATE attendance_punches SET source = 'correction' WHERE source = 'mobile' AND note LIKE 'Punch correction #%'");
        DB::statement("UPDATE attendance_punches SET source = 'manual' WHERE source = 'mobile' AND note LIKE 'HR correction:%'");
    }

    /**
     * SQLite rebuild (pattern copied from migration 180300): the CHECK
     * lives in the table definition, so the table is rebuilt with the
     * given source CHECK. Keeps the FKs (employee RESTRICT, device
     * SET NULL — same as migration 180300 after its Round 3 fix), the
     * dedup unique index (the COALESCE form from migration 180400),
     * and every index added since (180500's employee_id+punch_time
     * composite included).
     */
    private function rebuildSqlite(string $sourceCheck): void
    {
        DB::statement('PRAGMA foreign_keys=OFF');
        try {
            // Round 5 fix (Technical P2-12): same leftover-table guard
            // as migration 180300 — a failed earlier run leaves
            // attendance_punches_new behind; the rebuild is re-runnable.
            Schema::dropIfExists('attendance_punches_new');
            DB::statement("CREATE TABLE attendance_punches_new (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                device_serial VARCHAR(255) NULL,
                employee_id VARCHAR(255) NOT NULL,
                punch_time DATETIME NOT NULL,
                punch_type VARCHAR(255) NOT NULL CHECK (punch_type IN ('in', 'out')),
                source VARCHAR(255) NOT NULL DEFAULT 'biometric' {$sourceCheck},
                note VARCHAR(255) NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE RESTRICT,
                FOREIGN KEY (device_serial) REFERENCES devices (serial) ON DELETE SET NULL
            )");
            DB::statement('INSERT INTO attendance_punches_new (id, device_serial, employee_id, punch_time, punch_type, source, note, created_at, updated_at) SELECT id, device_serial, employee_id, punch_time, punch_type, source, note, created_at, updated_at FROM attendance_punches');
            Schema::drop('attendance_punches');
            Schema::rename('attendance_punches_new', 'attendance_punches');
            DB::statement("CREATE UNIQUE INDEX punches_dedup_unique ON attendance_punches (COALESCE(device_serial, '__null_device__'), employee_id, punch_time, punch_type)");
            DB::statement('CREATE INDEX attendance_punches_employee_id_index ON attendance_punches (employee_id)');
            DB::statement('CREATE INDEX attendance_punches_punch_time_index ON attendance_punches (punch_time)');
            DB::statement('CREATE INDEX attendance_punches_employee_id_punch_time_index ON attendance_punches (employee_id, punch_time)');
        } finally {
            DB::statement('PRAGMA foreign_keys=ON');
        }
    }
};
