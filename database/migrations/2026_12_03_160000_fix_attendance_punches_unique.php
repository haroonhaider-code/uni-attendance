<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // IDEMPOTENT fix (Panel Round 1, P2 #1 BLOCKER): the old 3-column
        // index name below only ever existed on a database that ran an
        // older version of the 070629 migration (Haroon's laptop). A fresh
        // database never had it, so dropping it unconditionally aborted
        // `php artisan migrate` on a clean install. Only drop it if it
        // actually exists, and only add the 4-column unique if missing.
        // This file is NOT deleted: Haroon's laptop may already have run it.
        $indexes = collect(Schema::getIndexes('attendance_punches'))
            ->pluck('name')->all();

        if (in_array('attendance_punches_device_serial_employee_id_punch_time_unique', $indexes, true)) {
            Schema::table('attendance_punches', function (Blueprint $table) {
                $table->dropUnique('attendance_punches_device_serial_employee_id_punch_time_unique');
            });
        }

        $indexes = collect(Schema::getIndexes('attendance_punches'))
            ->pluck('name')->all();

        if (! in_array('punches_dedup_unique', $indexes, true)) {
            Schema::table('attendance_punches', function (Blueprint $table) {
                $table->unique(['device_serial', 'employee_id', 'punch_time', 'punch_type'], 'punches_dedup_unique');
            });
        }
    }

    public function down(): void
    {
        $indexes = collect(Schema::getIndexes('attendance_punches'))
            ->pluck('name')->all();

        if (in_array('punches_dedup_unique', $indexes, true)) {
            if (Schema::getConnection()->getDriverName() === 'pgsql') {
                // Team 3 review 2026-12-15: baad wali migration
                // (180400) ne is unique ko PostgreSQL par plain
                // INDEX bana diya tha, constraint nahi raha - is
                // liye dropUnique() wahan "constraint does not
                // exist" (42704) se fail hota tha aur rollback ruk
                // jata tha. Dono sooratein girao. SQLite rasta
                // nahi chheda.
                DB::statement('ALTER TABLE attendance_punches DROP CONSTRAINT IF EXISTS punches_dedup_unique');
                DB::statement('DROP INDEX IF EXISTS punches_dedup_unique');
            } else {
                Schema::table('attendance_punches', function (Blueprint $table) {
                    $table->dropUnique('punches_dedup_unique');
                });
            }
        }

        $indexes = collect(Schema::getIndexes('attendance_punches'))
            ->pluck('name')->all();

        if (! in_array('attendance_punches_device_serial_employee_id_punch_time_unique', $indexes, true)) {
            Schema::table('attendance_punches', function (Blueprint $table) {
                $table->unique(['device_serial', 'employee_id', 'punch_time']);
            });
        }
    }
};
