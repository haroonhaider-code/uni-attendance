<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * P1 DB: attendance_punches had NO foreign keys at all - punches
     * could point at employee codes / device serials that do not
     * exist (denormalised by design: employee_id is the staff CODE
     * string, not the employees PK). This adds real FKs:
     *   punches.employee_id  -> employees.employee_id (restrict on delete)
     *   punches.device_serial -> devices.serial (null on delete)
     * Round 3 (Team 2 P1/P2): orphan punches are NEVER deleted silently
     * any more - the migration counts them, logs them and refuses to run
     * until an admin resolves them deliberately. And the employee FK is
     * RESTRICT, not CASCADE: deleting an employee must never delete
     * their punch history (EmployeeController already refuses such a
     * delete; the FK now enforces it at the database level too).
     * Punch corrections (PunchCorrectionRequestController::approve) create
     * punches only for real employees, so they are unaffected.
     */
    public function up(): void
    {
        // 1. Orphans must be resolved BEFORE the FKs can be added - but
        // NEVER by silently deleting attendance history. Count them,
        // log them, and STOP with a clear error telling the admin how
        // many there are and what to do (fix the employee codes, or back
        // the punches up and delete them deliberately) - the migration
        // runs again once they are resolved. Unknown device serials are
        // only NULLED (the punch itself survives, it just loses its
        // device link), and that count is logged too.
        $orphanPunches = DB::table('attendance_punches')
            ->whereNotIn('employee_id', DB::table('employees')->select('employee_id'))
            ->count();
        if ($orphanPunches > 0) {
            \Illuminate\Support\Facades\Log::warning("Migration 180300: {$orphanPunches} punch(es) point at employee codes that do not exist. Resolve them before this migration can add the foreign keys.");
            throw new \RuntimeException("Migration 180300 refused: {$orphanPunches} punch(es) point at employee codes that do not exist. Fix the employee codes (or back those punches up and delete them deliberately), then re-run `php artisan migrate`. No punch was deleted by this migration.");
        }
        $unknownSerials = DB::table('attendance_punches')
            ->whereNotNull('device_serial')
            ->whereNotIn('device_serial', DB::table('devices')->select('serial'))
            ->count();
        if ($unknownSerials > 0) {
            \Illuminate\Support\Facades\Log::warning("Migration 180300: {$unknownSerials} punch(es) carry an unknown device serial - the serial is being set to NULL (the punch itself is kept).");
        }
        DB::table('attendance_punches')
            ->whereNotNull('device_serial')
            ->whereNotIn('device_serial', DB::table('devices')->select('serial'))
            ->update(['device_serial' => null]);

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            $this->rebuildSqlite(true);

            return;
        }

        Schema::table('attendance_punches', function ($table) {
            $table->foreign('employee_id')->references('employee_id')->on('employees')->restrictOnDelete();
            $table->foreign('device_serial')->references('serial')->on('devices')->nullOnDelete();
        });
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            $this->rebuildSqlite(false);

            return;
        }

        Schema::table('attendance_punches', function ($table) {
            $table->dropForeign(['employee_id']);
            $table->dropForeign(['device_serial']);
        });
    }

    /**
     * SQLite cannot ADD a foreign key to an existing table, so the
     * table is rebuilt (same columns, same CHECKs, same unique dedup
     * index, same indexes - plus/minus the two FKs). Pattern copied
     * from migration 170200 (leaves rebuild).
     */
    private function rebuildSqlite(bool $withFk): void
    {
        $fkEmployee = $withFk ? ",\n                    FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE RESTRICT" : '';
        $fkDevice = $withFk ? ",\n                    FOREIGN KEY (device_serial) REFERENCES devices (serial) ON DELETE SET NULL" : '';

        // Master Report 7 (Team 2 P1-4): the dedup index form depends
        // on whether migration 180400 already ran - its COALESCE
        // expression index is what makes NULL device_serials dedupe.
        // The old rebuild always recreated the PLAIN unique index, so
        // rolling back 180300 after 180400 silently re-opened the
        // NULL-device hole. Carry whichever form is on the live table
        // (sqlite_master holds the index definition).
        $dedupSql = DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'index' AND name = 'punches_dedup_unique'")?->sql ?? '';
        $useCoalesceDedup = str_contains($dedupSql, 'COALESCE');
        // Same carry for the widened source CHECK (migration 210100):
        // rows with source 'manual' / 'correction' would be rejected
        // by the rebuild's 3-value CHECK on INSERT ... SELECT.
        $hasWidenedSource = DB::table('attendance_punches')->whereIn('source', ['manual', 'correction'])->exists();
        $sourceCheck = $hasWidenedSource
            ? "CHECK (source IN ('biometric', 'mobile', 'csv_import', 'manual', 'correction'))"
            : "CHECK (source IN ('biometric', 'mobile', 'csv_import'))";

        DB::statement('PRAGMA foreign_keys=OFF');
        try {
            // Round 5 fix (Technical P2-12): a FAILED earlier run leaves
            // attendance_punches_new behind (the rename never happened),
            // and the next run died on "table attendance_punches_new
            // already exists" - the rebuild is now re-runnable.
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
                updated_at DATETIME NULL{$fkEmployee}{$fkDevice}
            )");
            DB::statement('INSERT INTO attendance_punches_new (id, device_serial, employee_id, punch_time, punch_type, source, note, created_at, updated_at) SELECT id, device_serial, employee_id, punch_time, punch_type, source, note, created_at, updated_at FROM attendance_punches');
            Schema::drop('attendance_punches');
            Schema::rename('attendance_punches_new', 'attendance_punches');
            if ($useCoalesceDedup) {
                DB::statement("CREATE UNIQUE INDEX punches_dedup_unique ON attendance_punches (COALESCE(device_serial, '__null_device__'), employee_id, punch_time, punch_type)");
            } else {
                DB::statement("CREATE UNIQUE INDEX punches_dedup_unique ON attendance_punches (device_serial, employee_id, punch_time, punch_type)");
            }
            DB::statement('CREATE INDEX attendance_punches_employee_id_index ON attendance_punches (employee_id)');
            DB::statement('CREATE INDEX attendance_punches_punch_time_index ON attendance_punches (punch_time)');
        } finally {
            DB::statement('PRAGMA foreign_keys=ON');
        }
    }
};
