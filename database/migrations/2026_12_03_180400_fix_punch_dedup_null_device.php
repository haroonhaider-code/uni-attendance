<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * P1 DB: punch dedup was defeated when device_serial is NULL.
     * The unique index (device_serial, employee_id, punch_time,
     * punch_type) treats NULLs as DISTINCT on every driver, so the
     * same manual punch (device_serial NULL) could be saved twice —
     * the DB never caught it. (AttendancePunchController::store
     * already has an app-level exists() check; this is the DB backstop
     * for it and for any other writer, e.g. punch corrections.)
     *
     * Fix per driver:
     * - PostgreSQL 16: UNIQUE ... NULLS NOT DISTINCT (native).
     * - SQLite / MySQL: expression unique index on
     *   COALESCE(device_serial, '__null_device__') — a NULL serial
     *   becomes a fixed sentinel, so duplicates collide.
     * Exact duplicates are deleted first (keep the lowest id), or the
     * new unique index cannot be created.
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
            DB::statement('DROP INDEX punches_dedup_unique ON attendance_punches');
            DB::statement("CREATE UNIQUE INDEX punches_dedup_unique ON attendance_punches ((COALESCE(device_serial, '__null_device__')), employee_id, punch_time, punch_type)");

            return;
        }

        throw new \RuntimeException("Unsupported database driver for the punch dedup migration: {$driver} (supported: pgsql, sqlite, mysql).");
    }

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
            DB::statement('DROP INDEX punches_dedup_unique ON attendance_punches');
            DB::statement('CREATE UNIQUE INDEX punches_dedup_unique ON attendance_punches (device_serial, employee_id, punch_time, punch_type)');

            return;
        }

        throw new \RuntimeException("Unsupported database driver for the punch dedup migration: {$driver} (supported: pgsql, sqlite, mysql).");
    }

    /** Delete exact duplicate punches (same employee/time/type and same-or-both-null serial), keeping the lowest id. */
    private function dedupe(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement("DELETE FROM attendance_punches a USING attendance_punches b WHERE a.id > b.id AND a.employee_id = b.employee_id AND a.punch_time = b.punch_time AND a.punch_type = b.punch_type AND a.device_serial IS NOT DISTINCT FROM b.device_serial");

            return;
        }

        // SQLite + MySQL: keep MIN(id) per dedup key, delete the rest.
        // (MySQL needs the extra derived-table wrap — error 1093
        // otherwise — and the same SQL works on SQLite.)
        DB::statement("DELETE FROM attendance_punches WHERE id NOT IN (SELECT id FROM (SELECT MIN(id) AS id FROM attendance_punches GROUP BY COALESCE(device_serial, '__null_device__'), employee_id, punch_time, punch_type) AS keepers)");
    }
};
