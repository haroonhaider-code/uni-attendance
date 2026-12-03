<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_punches', function (Blueprint $table) {
            $table->dropUnique('attendance_punches_device_serial_employee_id_punch_time_unique');
        });

        Schema::table('attendance_punches', function (Blueprint $table) {
            $table->unique(['device_serial', 'employee_id', 'punch_time', 'punch_type'], 'punches_dedup_unique');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_punches', function (Blueprint $table) {
            $table->dropUnique('punches_dedup_unique');
        });

        Schema::table('attendance_punches', function (Blueprint $table) {
            $table->unique(['device_serial', 'employee_id', 'punch_time']);
        });
    }
};
