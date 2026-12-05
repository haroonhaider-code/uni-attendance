<?php // attendance_punches par asli foreign keys lagati hai — employee code aur device serial ka link

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * attendance_punches par asli foreign keys lagati hai — employee code
 * aur device serial ka link.
 */
return new class extends Migration
{
    /**
     * P1 DB: attendance_punches par koi foreign key thi hi nahi —
     * punches aise employee codes / device serials ki taraf ishara kar
     * sakte the jo hain hi nahi (jaan boojh kar denormalised:
     * employee_id staff CODE string hai, employees PK nahi). Yeh asli
     * FKs lagati hai:
     *   punches.employee_id  -> employees.employee_id (restrict on delete)
     *   punches.device_serial -> devices.serial (null on delete)
     * Round 3 (Team 2 P1/P2): orphan punches ab kabhi chup chaap delete
     * nahi hote — migration unhe ginti hai, log karti hai aur tab tak
     * chalne se inkar karti hai jab tak admin jaan boojh kar hal na kare.
     * Employee FK RESTRICT hai, CASCADE nahi: employee delete karne se
     * uski punch history kabhi delete nahi honi chahiye (EmployeeController
     * aisi delete pehle se rokta hai; FK ab database level par bhi rokta hai).
     * Punch corrections (PunchCorrectionRequestController::approve) sirf asal employees ke liye punches banati hain, is liye un par koi asar nahi.
     */
    public function up(): void
    {
        // 1. Orphans ko FKs lagne se PEHLE hal karna hai — lekin kabhi
        // attendance history chup chaap delete kar ke nahi. Unhe gino,
        // log karo, aur saaf error ke saath RUK jao jo admin ko bataye
        // kitne hain aur kya karna hai (employee codes theek karo, ya
        // punches ka backup lo aur jaan boojh kar delete karo) — hal
        // hone par migration dobara chalegi. Anjaan device serials sirf
        // NULL kiye jate hain (punch bach jata hai, sirf device link
        // khatam hota hai), aur unki ginti bhi log hoti hai.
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
            \Illuminate\Support\Facades\Log::warning("Migration 180300: {$unknownSerials} punch(es) carry an unknown device serial — the serial is being set to NULL (the punch itself is kept).");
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

    /**
     * attendance_punches se dono foreign keys wapas hata deti hai.
     */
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
     * SQLite maujooda table mein foreign key ADD nahi kar sakta, is liye
     * table dobara banayi jati hai (wahi columns, wahi CHECKs, wahi unique
     * dedup index, wahi indexes — sirf do FKs ka farq). Pattern migration
     * 170200 (leaves rebuild) se liya gaya hai.
     */
    private function rebuildSqlite(bool $withFk): void
    {
        $fkEmployee = $withFk ? ",\n                    FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE RESTRICT" : '';
        $fkDevice = $withFk ? ",\n                    FOREIGN KEY (device_serial) REFERENCES devices (serial) ON DELETE SET NULL" : '';

        // Master Report 7 (Team 2 P1-4): dedup index ki shakal is par hai
        // ke migration 180400 chal chuki hai ya nahi — uska COALESCE
        // expression index hi NULL device_serials ko dedupe karwata hai.
        // Purana rebuild hamesha PLAIN unique index dobara banata tha, to
        // 180400 ke baad 180300 ka rollback NULL-device khaami chup chaap
        // dobara khol deta tha. Live table par jo form ho use carry karo
        // (sqlite_master mein index ki definition hoti hai).
        $dedupSql = DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'index' AND name = 'punches_dedup_unique'")?->sql ?? '';
        $useCoalesceDedup = str_contains($dedupSql, 'COALESCE');
        // Chaure source CHECK ke liye wahi carry (migration 210100):
        // 'manual' / 'correction' wali rows rebuild ke 3-value CHECK se
        // INSERT ... SELECT par reject ho jati thin.
        $hasWidenedSource = DB::table('attendance_punches')->whereIn('source', ['manual', 'correction'])->exists();
        $sourceCheck = $hasWidenedSource
            ? "CHECK (source IN ('biometric', 'mobile', 'csv_import', 'manual', 'correction'))"
            : "CHECK (source IN ('biometric', 'mobile', 'csv_import'))";

        DB::statement('PRAGMA foreign_keys=OFF');
        try {
            // Round 5 fix (Technical P2-12): FAIL hone wali pehli run
            // attendance_punches_new peeche chhor jati hai (rename hua hi
            // nahi), aur agli run "table attendance_punches_new already
            // exists" par mar jati thi — rebuild ab dobara chal sakta hai.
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
