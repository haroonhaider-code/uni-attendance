<?php // punch de-dup fix karti hai — device_serial NULL ho to bhi duplicate punch na save ho

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * punch de-dup fix karti hai — device_serial NULL ho to bhi duplicate
 * punch na save ho.
 */
return new class extends Migration
{
    /**
     * P1 DB: device_serial NULL ho to punch de-dup haar jata tha.
     * Unique index (device_serial, employee_id, punch_time,
     * punch_type) har driver par NULLs ko DISTINCT samajhta hai, is liye
     * ek hi manual punch (device_serial NULL) do dafa save ho sakta tha — DB use kabhi pakarta hi nahi tha.
     * (AttendancePunchController::store mein app-level exists() check
     * pehle se hai; yeh uska DB backstop hai, aur har doosre writer
     * ke liye bhi, masalan punch corrections.)
     *
     * Har driver ka fix:
     * - PostgreSQL 16: UNIQUE ... NULLS NOT DISTINCT (native).
     * - SQLite / MySQL: COALESCE(device_serial, '__null_device__') par
     *   expression unique index — NULL serial ek fixed sentinel ban jata
     *   hai, to duplicates takra jate hain.
     * Pehle exact duplicates delete hote hain (sab se chhoti id rehti
     * hai), warna naya unique index ban hi nahi sakta.
     */
    public function up(): void
    {
        $this->dedupe();

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS punches_dedup_unique');
            DB::statement('CREATE UNIQUE INDEX punches_dedup_unique ON attendance_punches (device_serial, employee_id, punch_time, punch_type) NULLS NOT DISTINCT');

            return;
        }

        if ($driver === 'sqlite') {
            DB::statement('DROP INDEX IF EXISTS punches_dedup_unique');
            DB::statement("CREATE UNIQUE INDEX punches_dedup_unique ON attendance_punches (COALESCE(device_serial, '__null_device__'), employee_id, punch_time, punch_type)");

            return;
        }

        if ($driver === 'mysql') {
            // Master Report 7 (Team 2 P1-4): MySQL mein DROP INDEX IF
            // EXISTS hota hi nahi — baghair guard ke DROP dobara run /
            // aadhe rollback par zor se fail hota tha jab index pehle se
            // gaya hua hota. Pehle information_schema check karo.
            $exists = (bool) DB::selectOne("SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'attendance_punches' AND index_name = 'punches_dedup_unique' LIMIT 1");
            if ($exists) {
                DB::statement('DROP INDEX punches_dedup_unique ON attendance_punches');
            }
            DB::statement("CREATE UNIQUE INDEX punches_dedup_unique ON attendance_punches ((COALESCE(device_serial, '__null_device__')), employee_id, punch_time, punch_type)");

            return;
        }

        throw new \RuntimeException("Unsupported database driver for the punch dedup migration: {$driver} (supported: pgsql, sqlite, mysql).");
    }

    /**
     * NULL-safe de-dup index hatati hai aur purana plain unique index wapas lagati hai.
     */
    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS punches_dedup_unique');
            DB::statement('CREATE UNIQUE INDEX punches_dedup_unique ON attendance_punches (device_serial, employee_id, punch_time, punch_type)');

            return;
        }

        if ($driver === 'sqlite') {
            DB::statement('DROP INDEX IF EXISTS punches_dedup_unique');
            DB::statement('CREATE UNIQUE INDEX punches_dedup_unique ON attendance_punches (device_serial, employee_id, punch_time, punch_type)');

            return;
        }

        if ($driver === 'mysql') {
            // Master Report 7 (Team 2 P1-4): wahi guard jo up() mein hai.
            $exists = (bool) DB::selectOne("SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'attendance_punches' AND index_name = 'punches_dedup_unique' LIMIT 1");
            if ($exists) {
                DB::statement('DROP INDEX punches_dedup_unique ON attendance_punches');
            }
            DB::statement('CREATE UNIQUE INDEX punches_dedup_unique ON attendance_punches (device_serial, employee_id, punch_time, punch_type)');

            return;
        }

        throw new \RuntimeException("Unsupported database driver for the punch dedup migration: {$driver} (supported: pgsql, sqlite, mysql).");
    }

    /** Exact duplicate punches delete karti hai (ek hi employee/waqt/type aur ek jaisa ya dono-null serial), sab se chhoti id rakh kar. */
    private function dedupe(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement("DELETE FROM attendance_punches a USING attendance_punches b WHERE a.id > b.id AND a.employee_id = b.employee_id AND a.punch_time = b.punch_time AND a.punch_type = b.punch_type AND a.device_serial IS NOT DISTINCT FROM b.device_serial");

            return;
        }

        // SQLite + MySQL: har dedup key ki MIN(id) rakho, baqi delete karo.
        // (MySQL ko extra derived-table wrap chahiye — warna error 1093 —
        // aur wahi SQL SQLite par bhi chalti hai.)
        DB::statement("DELETE FROM attendance_punches WHERE id NOT IN (SELECT id FROM (SELECT MIN(id) AS id FROM attendance_punches GROUP BY COALESCE(device_serial, '__null_device__'), employee_id, punch_time, punch_type) AS keepers)");
    }
};
