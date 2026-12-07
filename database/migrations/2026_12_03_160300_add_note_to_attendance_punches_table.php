<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // TEAM 2 FIX (full retest 2026-12-03): was NOT idempotent -
        // "duplicate column" on a re-run / partial migrate. Guard added.
        if (! Schema::hasColumn('attendance_punches', 'note')) {
            Schema::table('attendance_punches', function (Blueprint $table) {
                // HR-correction reason, e.g. "K40 missed fingerprint, verified by HR".
                // Nullable: biometric/CSV punches never carry a note.
                $table->string('note')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('attendance_punches', 'note')) {
            Schema::table('attendance_punches', function (Blueprint $table) {
                $table->dropColumn('note');
            });
        }
    }
};
