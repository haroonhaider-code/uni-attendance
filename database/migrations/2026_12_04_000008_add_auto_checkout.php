<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration auto check-out deti hai (Haroon, 2026-12-04).
     * Agar employee check-out bhool jaye to system shift end (+
     * configurable grace, default 0) par khud check-out kar deta
     * hai. Global switch: auto_checkout_settings (ek row, default
     * OFF — Admin ON na kare to kahin kuch nahi badalta). Global
     * grace_minutes (default 0) har us shift par lagti hai jis ki
     * apni grace set na ho. Per shift: shifts.auto_checkout_enabled
     * (default false — shift ko opt-in karna parta hai) +
     * shifts.auto_checkout_grace_minutes (NULL ka matlab global
     * grace use karo). Punch source enum mein 'auto' add hota hai.
     * Auto check-out punch source = 'auto', device_serial NULL,
     * verification_status 'not_applicable' ke saath save hota hai —
     * yeh KABHI biometric punch nahi hota, aur note mein saaf lafzon
     * mein yehi likha hota hai. SQLite rebuild (migration 210100
     * wala pattern): source CHECK table definition mein hota hai, is
     * liye table dobara banti hai. Rebuild mein migration 000006
     * wale verification columns (verification_factors,
     * verification_status) LAZMI saath le jane hain — 210100 wala
     * rebuild un se pehle ka hai aur unhein gira deta.
     *
     *
     *
     */
    /**
     * Migration aage barhao: shifts mein auto check-out settings, auto_checkout_settings table banao, aur punch source mein 'auto' add karo.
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

    /**
     * Rollback: settings table aur shift columns hatao; 'auto' wali punches ko 'mobile' dobara label karke purana source CHECK wapas lagao.
     */
    public function down(): void
    {
        Schema::dropIfExists('auto_checkout_settings');

        Schema::table('shifts', function (Blueprint $table) {
            $table->dropColumn(['auto_checkout_enabled', 'auto_checkout_grace_minutes']);
        });

        // Sirf rollback ke liye: 'auto' punch purane enum mein mana hui
        // value ke saath nahi reh sakta — use 'mobile' dobara label karo
        // (210100 ne manual/correction ke rollback par wohi faisla kiya
        // tha). Note mein ab bhi 'Auto check-out' likha rehta hai, is liye
        // history khamoshi se asal punch ki tarah dobara nahi likhi jati.
        DB::statement("UPDATE attendance_punches SET source = 'mobile' WHERE source = 'auto'");
        $this->removeAutoSource();
    }

    /**
     * Punch source CHECK/ENUM mein 'auto' value add karo.
     */
    private function addAutoSource(): void
    {
        $this->setSourceCheck("CHECK (source IN ('biometric', 'mobile', 'csv_import', 'manual', 'correction', 'auto'))");
    }

    /**
     * Punch source CHECK/ENUM se 'auto' value hatao (purani list wapas lagao).
     */
    private function removeAutoSource(): void
    {
        $this->setSourceCheck("CHECK (source IN ('biometric', 'mobile', 'csv_import', 'manual', 'correction'))");
    }

    /**
     * Driver ke hisaab se source CHECK set karo — PostgreSQL par CHECK badlo, SQLite par table rebuild karo, MySQL par ENUM modify karo.
     */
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
     * SQLite rebuild (migration 210100 wala pattern, extended): FKs
     * (employee RESTRICT, device SET NULL), dedup unique index
     * (migration 180400 wala COALESCE form), baad ke saare indexes
     * (180500 ka employee_id+punch_time composite bhi) — AUR
     * migration 000006 wale verification columns bhi saath rehte hain.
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
