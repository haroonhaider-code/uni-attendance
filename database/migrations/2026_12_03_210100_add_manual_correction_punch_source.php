<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration attendance_punches.source mein do nayi values
     * 'manual' aur 'correction' add karti hai. Pehle HR ki manual
     * punch aur approved correction punch dono 'mobile' save hoti
     * thi aur sirf note parh kar pehchani jati thi — ab source se
     * hi pata chal jata hai. Purani rows note se backfill hoti
     * hain ('Punch correction #...' -> 'correction',
     * 'HR correction:...' -> 'manual'); baqi 'mobile' wali rows
     * asli mobile punch hain, woh waisi hi rehti hain.
     * PostgreSQL mein CHECK drop karke naya lagta hai, SQLite mein
     * table rebuild hoti hai, MySQL mein ENUM modify hota hai.
     *
     *
     *
     *
     */
    /**
     * Migration aage barhao: source CHECK/ENUM mein 'manual' aur 'correction' add karo, purani rows note se backfill karo.
     */
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            // attendance_punches par source se mutaliq har CHECK drop
            // karo — naam guess nahi karna, lookup se dhoondna hai
            // (Laravel ka naam attendance_punches_source_check hota
            // hai, lekin assume nahi karte).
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

    /**
     * Rollback: pehle 'manual'/'correction' wali rows ko 'mobile' wapas karo, phir purana source CHECK/ENUM (sirf biometric, mobile, csv_import) wapas lagao.
     */
    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        // Pehle backfill: koi row aisi value na rakhe jo purana enum mana karta ho.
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

    /** Purani rows ko unke notes se dobara label karo (class docblock dekhein). */
    private function backfill(): void
    {
        DB::statement("UPDATE attendance_punches SET source = 'correction' WHERE source = 'mobile' AND note LIKE 'Punch correction #%'");
        DB::statement("UPDATE attendance_punches SET source = 'manual' WHERE source = 'mobile' AND note LIKE 'HR correction:%'");
    }

    /**
     * SQLite rebuild (migration 180300 wala pattern): CHECK table
     * definition mein hota hai, is liye table diye gaye source CHECK
     * ke saath dobara banti hai. FKs (employee RESTRICT, device SET
     * NULL — migration 180300 jaisi, uski Round 3 fix ke baad),
     * dedup unique index (migration 180400 wala COALESCE form) aur
     * baad ke saare indexes (180500 ka employee_id+punch_time
     * composite bhi) sab barkarar rehte hain.
     */
    private function rebuildSqlite(string $sourceCheck): void
    {
        DB::statement('PRAGMA foreign_keys=OFF');
        try {
            // Round 5 fix (Technical P2-12): migration 180300 wala
            // leftover-table guard — pehle ki failed run se
            // attendance_punches_new reh jaye to rebuild dobara chal sake (re-runnable).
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
