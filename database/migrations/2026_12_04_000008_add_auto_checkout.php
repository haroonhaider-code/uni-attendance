<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Auto check-out (Haroon, 2026-12-04).
     *
     * If an employee forgets to check out, the system checks them out
     * automatically at shift end (+ a configurable grace, default 0).
     *
     * - Global switch: auto_checkout_settings (one row, OFF by
     *   default - nothing changes anywhere until an Admin turns it
     *   ON). Global grace_minutes (default 0) applies to every shift
     *   that does not set its own grace.
     * - Per shift: shifts.auto_checkout_enabled (default false - a
     *   shift must opt in) + shifts.auto_checkout_grace_minutes
     *   (NULL = use the global grace).
     * - The punch source enum gains 'auto'. An auto check-out punch
     *   is saved with source = 'auto', device_serial NULL,
     *   verification_status 'not_applicable' - it is NEVER a
     *   biometric punch, and the note says so in plain words.
     *
     * SQLite rebuild (pattern from migration 210100): the source
     * CHECK lives in the table definition, so the table is rebuilt.
     * The rebuild MUST carry the verification columns added by
     * migration 000006 (verification_factors, verification_status)
     * - the 210100 rebuild predates them and would drop them.
     */
    public function up(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->boolean('auto_checkout_enabled')->default(false)->after('is_night_shift');
            $table->integer('auto_checkout_grace_minutes')->nullable()->after('auto_checkout_enabled');
        });

        Schema::create('auto_checkout_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_enabled')->default(false);
            $table->integer('grace_minutes')->default(0);
            $table->timestamps();
        });

        $this->addAutoSource();
    }

    public function down(): void
    {
        Schema::dropIfExists('auto_checkout_settings');

        Schema::table('shifts', function (Blueprint $table) {
            $table->dropColumn(['auto_checkout_enabled', 'auto_checkout_grace_minutes']);
        });

        // Rollback only: an 'auto' punch cannot keep a source value
        // the old enum forbids - re-label it 'mobile' (same choice
        // migration 210100 made for manual/correction on rollback).
        // The note still says "Auto check-out", so the history is not
        // silently rewritten as a real punch.
        DB::statement("UPDATE attendance_punches SET source = 'mobile' WHERE source = 'auto'");
        $this->removeAutoSource();
    }

    private function addAutoSource(): void
    {
        $this->setSourceCheck("CHECK (source IN ('biometric', 'mobile', 'csv_import', 'manual', 'correction', 'auto'))");
    }

    private function removeAutoSource(): void
    {
        $this->setSourceCheck("CHECK (source IN ('biometric', 'mobile', 'csv_import', 'manual', 'correction'))");
    }

    private function setSourceCheck(string $sourceCheck): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            $checks = DB::select(
                "SELECT conname FROM pg_constraint WHERE conrelid = 'attendance_punches'::regclass AND contype = 'c' AND pg_get_constraintdef(oid) LIKE '%source%'"
            );
            foreach ($checks as $check) {
                DB::statement('ALTER TABLE attendance_punches DROP CONSTRAINT "'.$check->conname.'"');
            }
            DB::statement('ALTER TABLE attendance_punches ADD CONSTRAINT attendance_punches_source_check '.$sourceCheck);

            return;
        }

        if ($driver === 'sqlite') {
            $this->rebuildSqlite($sourceCheck);

            return;
        }

        if ($driver === 'mysql') {
            $values = str_contains($sourceCheck, "'auto'")
                ? "ENUM('biometric', 'mobile', 'csv_import', 'manual', 'correction', 'auto')"
                : "ENUM('biometric', 'mobile', 'csv_import', 'manual', 'correction')";
            DB::statement("ALTER TABLE attendance_punches MODIFY source {$values} NOT NULL DEFAULT 'biometric'");

            return;
        }

        throw new \RuntimeException("Unsupported database driver for the punch source migration: {$driver} (supported: pgsql, sqlite, mysql).");
    }

    /**
     * SQLite rebuild (pattern copied from migration 210100, extended):
     * keeps the FKs (employee RESTRICT, device SET NULL), the dedup
     * unique index (the COALESCE form from migration 180400), every
     * index added since (180500's employee_id+punch_time composite
     * included) - AND the verification columns from migration 000006.
     */
    private function rebuildSqlite(string $sourceCheck): void
    {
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
                FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE RESTRICT,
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
