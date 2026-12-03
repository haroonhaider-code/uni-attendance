<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * P1 DB: attendance_punches had NO foreign keys at all — punches
     * could point at employee codes / device serials that do not
     * exist (denormalised by design: employee_id is the staff CODE
     * string, not the employees PK). This adds real FKs:
     *   punches.employee_id  -> employees.employee_id (cascade on delete)
     *   punches.device_serial -> devices.serial (null on delete)
     * Orphans are cleaned FIRST (bad punches deleted, unknown serials
     * nulled), so the FKs cannot fail on existing data. Punch
     * corrections (PunchCorrectionRequestController::approve) create
     * punches only for real employees, so they are unaffected.
     */
    public function up(): void
    {
        // 1. Clean orphans first — otherwise ADD CONSTRAINT fails.
        DB::table('attendance_punches')
            ->whereNotIn('employee_id', DB::table('employees')->select('employee_id'))
            ->delete();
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
            $table->foreign('employee_id')->references('employee_id')->on('employees')->cascadeOnDelete();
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
     * index, same indexes — plus/minus the two FKs). Pattern copied
     * from migration 170200 (leaves rebuild).
     */
    private function rebuildSqlite(bool $withFk): void
    {
        $fkEmployee = $withFk ? ",\n                    FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE CASCADE" : '';
        $fkDevice = $withFk ? ",\n                    FOREIGN KEY (device_serial) REFERENCES devices (serial) ON DELETE SET NULL" : '';

        DB::statement('PRAGMA foreign_keys=OFF');
        try {
            DB::statement("CREATE TABLE attendance_punches_new (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                device_serial VARCHAR(255) NULL,
                employee_id VARCHAR(255) NOT NULL,
                punch_time DATETIME NOT NULL,
                punch_type VARCHAR(255) NOT NULL CHECK (punch_type IN ('in', 'out')),
                source VARCHAR(255) NOT NULL DEFAULT 'biometric' CHECK (source IN ('biometric', 'mobile', 'csv_import')),
                note VARCHAR(255) NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL{$fkEmployee}{$fkDevice}
            )");
            DB::statement('INSERT INTO attendance_punches_new (id, device_serial, employee_id, punch_time, punch_type, source, note, created_at, updated_at) SELECT id, device_serial, employee_id, punch_time, punch_type, source, note, created_at, updated_at FROM attendance_punches');
            Schema::drop('attendance_punches');
            Schema::rename('attendance_punches_new', 'attendance_punches');
            DB::statement("CREATE UNIQUE INDEX punches_dedup_unique ON attendance_punches (device_serial, employee_id, punch_time, punch_type)");
            DB::statement('CREATE INDEX attendance_punches_employee_id_index ON attendance_punches (employee_id)');
            DB::statement('CREATE INDEX attendance_punches_punch_time_index ON attendance_punches (punch_time)');
        } finally {
            DB::statement('PRAGMA foreign_keys=ON');
        }
    }
};
