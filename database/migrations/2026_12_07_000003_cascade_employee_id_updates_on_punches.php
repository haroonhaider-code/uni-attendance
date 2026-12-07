<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Employee ID change (Haroon, 2026-12-07): HR ko employee code
     * badalne ka haq hai, admin jaisa. Punches employee_id STRING
     * se bandhe hain (AttendancePunch belongsTo Employee employee_id
     * par, FK bhi hai) - lekin FK par ON UPDATE NO ACTION tha, is
     * liye code dono taraf se badla hi nahi ja sakta tha: employee
     * pehle badlo to FK rokta hai (purani punches purane code par
     * hain), punches pehle badlo to FK rokta hai (naya code abhi
     * employee par nahi hai). Dono order 500 dete the. Is liye FK
     * ON UPDATE CASCADE hota hai: code badalte hi punches khud naye
     * code par chali jati hain. ON DELETE RESTRICT waisa hi rehta
     * hai (history kabhi delete nahi hoti). Dedup collision ho to
     * update ab bhi unique index par gire ga - controller pehle
     * check karta hai aur saaf error deta hai.
     *
     * SQLite: table rebuild (repo pattern, migrations 210100 /
     * 000008) - saare columns, FKs aur indexes carry hote hain.
     * PostgreSQL / MySQL: FK drop karke dobara lagao.
     */
    public function up(): void
    {
        $this->swap(true);
    }

    public function down(): void
    {
        $this->swap(false);
    }

    private function swap(bool $cascade): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql' || $driver === 'mysql') {
            $update = $cascade ? 'ON UPDATE CASCADE' : '';
            if ($driver === 'pgsql') {
                DB::statement('ALTER TABLE attendance_punches DROP CONSTRAINT IF EXISTS attendance_punches_employee_id_foreign');
                DB::statement("ALTER TABLE attendance_punches ADD CONSTRAINT attendance_punches_employee_id_foreign FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE RESTRICT {$update}");
            } else {
                DB::statement('ALTER TABLE attendance_punches DROP FOREIGN KEY attendance_punches_employee_id_foreign');
                DB::statement("ALTER TABLE attendance_punches ADD CONSTRAINT attendance_punches_employee_id_foreign FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE RESTRICT {$update}");
            }

            return;
        }

        if ($driver === 'sqlite') {
            $this->rebuildSqlite($cascade);

            return;
        }

        throw new \RuntimeException("Unsupported database driver for the punch employee FK migration: {$driver} (supported: pgsql, sqlite, mysql).");
    }

    /**
     * SQLite rebuild (pattern from migration 000008): saare columns
     * (verification columns samet), device FK, dedup unique index
     * (COALESCE form), aur indexes carry hote hain. Sirf employee
     * FK par ON UPDATE CASCADE lagta / utarta hai.
     */
    private function rebuildSqlite(bool $cascade): void
    {
        $update = $cascade ? ' ON UPDATE CASCADE' : '';
        // Source CHECK current table se uthao, taake 'auto' jaisi
        // values rebuild mein na gir jayein.
        $sql = DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'attendance_punches'")?->sql ?? '';
        $sourceCheck = str_contains($sql, "'auto'")
            ? "CHECK (source IN ('biometric', 'mobile', 'csv_import', 'manual', 'correction', 'auto'))"
            : "CHECK (source IN ('biometric', 'mobile', 'csv_import', 'manual', 'correction'))";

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
