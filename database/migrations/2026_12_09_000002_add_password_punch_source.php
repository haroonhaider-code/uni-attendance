<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Red-team Group F (R11, 2026-12-09): the punch source enum
     * gains 'password'.
     *
     * WHAT THIS IS FOR: a punch verified by the device keypad
     * (ADMS verify code 0) is a password punch, not a biometric
     * one - until now it was stored as source 'biometric' with no
     * factors, which mislabels the record. The enum gains the
     * value so AdmsIngestionService can store the true source.
     *
     * WHAT THIS IS NOT FOR: this does NOT change any existing
     * row - no backfill: a punch stored before this fix keeps the
     * source it was stored with, even if it was mislabelled.
     * Pattern copied from migration 210100 (manual/correction
     * sources) and 2026_12_04_000008 (auto source), extended with
     * the verification columns in the SQLite rebuild.
     */
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        $check = "CHECK (source IN ('biometric', 'mobile', 'csv_import', 'manual', 'correction', 'auto', 'password'))";

        if ($driver === 'pgsql') {
            $checks = DB::select(
                "SELECT conname FROM pg_constraint WHERE conrelid = 'attendance_punches'::regclass AND contype = 'c' AND pg_get_constraintdef(oid) LIKE '%source%'"
            );
            foreach ($checks as $checkRow) {
                DB::statement('ALTER TABLE attendance_punches DROP CONSTRAINT "'.$checkRow->conname.'"');
            }
            DB::statement("ALTER TABLE attendance_punches ADD CONSTRAINT attendance_punches_source_check {$check}");

            return;
        }

        if ($driver === 'sqlite') {
            $this->rebuildSqlite($check);

            return;
        }

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE attendance_punches MODIFY source ENUM('biometric', 'mobile', 'csv_import', 'manual', 'correction', 'auto', 'password') NOT NULL DEFAULT 'biometric'");

            return;
        }

        throw new \RuntimeException("Unsupported database driver for the punch source migration: {$driver} (supported: pgsql, sqlite, mysql).");
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        // Backfill first: no row may hold a value the old enum forbids.
        // A password punch falls back to 'biometric' on downgrade -
        // it came from the device, and the old enum has no better fit.
        DB::statement("UPDATE attendance_punches SET source = 'biometric' WHERE source = 'password'");

        $check = "CHECK (source IN ('biometric', 'mobile', 'csv_import', 'manual', 'correction', 'auto'))";

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE attendance_punches DROP CONSTRAINT IF EXISTS attendance_punches_source_check');
            DB::statement("ALTER TABLE attendance_punches ADD CONSTRAINT attendance_punches_source_check {$check}");

            return;
        }

        if ($driver === 'sqlite') {
            $this->rebuildSqlite($check);

            return;
        }

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE attendance_punches MODIFY source ENUM('biometric', 'mobile', 'csv_import', 'manual', 'correction', 'auto') NOT NULL DEFAULT 'biometric'");

            return;
        }

        throw new \RuntimeException("Unsupported database driver for the punch source migration: {$driver} (supported: pgsql, sqlite, mysql).");
    }

    /** SQLite rebuild (pattern copied from migration 2026_12_04_000008). */
    private function rebuildSqlite(string $sourceCheck): void
    {
        // Migration 2026_12_07_000003 put ON UPDATE CASCADE on the
        // employee FK (HR employee-ID change) - the rebuild must
        // carry it, or punches stop following an ID change. Read
        // the live table definition instead of assuming it.
        $sql = DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'attendance_punches'")?->sql ?? '';
        $update = str_contains($sql, 'ON UPDATE CASCADE') ? ' ON UPDATE CASCADE' : '';

        DB::statement('PRAGMA foreign_keys=OFF');
        try {
            Schema::dropIfExists('attendance_punches_new');
            DB::statement("CREATE TABLE attendance_punches_new (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                device_serial VARCHAR(255) NULL,
                employee_id VARCHAR(255) NOT NULL,
                punch_time DATETIME NOT NULL,
                punch_type VARCHAR(255) NOT NULL CHECK (punch_type IN ('in', 'out')),
                source VARCHAR(255) NOT NULL DEFAULT 'biometric' {$sourceCheck},
                note VARCHAR(255) NULL,
                verification_factors VARCHAR(255) NULL,
                verification_status VARCHAR(255) NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE RESTRICT{$update},
                FOREIGN KEY (device_serial) REFERENCES devices (serial) ON DELETE SET NULL
            )");
            DB::statement('INSERT INTO attendance_punches_new (id, device_serial, employee_id, punch_time, punch_type, source, note, verification_factors, verification_status, created_at, updated_at) SELECT id, device_serial, employee_id, punch_time, punch_type, source, note, verification_factors, verification_status, created_at, updated_at FROM attendance_punches');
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
