<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_punches', function (Blueprint $table) {
            // HR-correction reason, e.g. "K40 missed fingerprint, verified by HR".
            // Nullable: biometric/CSV punches never carry a note.
            $table->string('note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('attendance_punches', function (Blueprint $table) {
            $table->dropColumn('note');
        });
    }
};
