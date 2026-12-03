<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Index on punch_time: the punches list filters by date/month/range
        // with whereDate('punch_time', ...) — without this it table-scans.
        Schema::table('attendance_punches', function (Blueprint $table) {
            $table->index('punch_time');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_punches', function (Blueprint $table) {
            $table->dropIndex(['punch_time']);
        });
    }
};
