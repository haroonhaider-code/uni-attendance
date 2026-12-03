<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_punches', function (Blueprint $table) {
            $table->id();
            $table->string('device_serial')->nullable();
            $table->string('employee_id')->index();
            $table->timestamp('punch_time');
            $table->enum('punch_type', ['in', 'out']);
            $table->enum('source', ['biometric', 'mobile', 'csv_import'])->default('biometric');
            $table->timestamps();
            $table->unique(['device_serial', 'employee_id', 'punch_time', 'punch_type'], 'punches_dedup_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_punches');
    }
};
