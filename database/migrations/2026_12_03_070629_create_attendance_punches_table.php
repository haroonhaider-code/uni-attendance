<?php // attendance_punches table banati hai — har fingerprint punch (in/out) ka record

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * attendance_punches table banati hai — har fingerprint punch (in/out) ka record.
 */
return new class extends Migration
{
    /**
     * attendance_punches table banati hai.
     */
    public function up(): void
    {
        Schema::create('attendance_punches', function (Blueprint $table) {
            $table->id();
            $table->string('device_serial')->nullable(); // manual/mobile punch par machine nahi hoti, is liye nullable
            $table->string('employee_id')->index(); // ek employee ke punches tez dhoondhne ke liye index
            $table->timestamp('punch_time');
            $table->enum('punch_type', ['in', 'out']);
            $table->enum('source', ['biometric', 'mobile', 'csv_import'])->default('biometric');
            $table->timestamps();
            $table->unique(['device_serial', 'employee_id', 'punch_time', 'punch_type'], 'punches_dedup_unique'); // de-dup guard: ek hi punch (device + employee + waqt + in/out) dobara save na ho
        });
    }

    /**
     * attendance_punches table delete karti hai (rollback).
     */
    public function down(): void
    {
        Schema::dropIfExists('attendance_punches');
    }
};
