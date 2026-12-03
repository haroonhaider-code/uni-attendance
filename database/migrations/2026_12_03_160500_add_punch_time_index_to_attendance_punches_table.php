<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // TEAM 2 FIX (full retest 2026-12-03): was NOT idempotent —
        // adding the same index twice fails ("duplicate key name"). Same
        // getIndexes guard pattern already proven in 160000. No-op on a
        // DB that already has the index.
        $indexes = collect(Schema::getIndexes('attendance_punches'))
            ->pluck('name')->all();

        if (! in_array('attendance_punches_punch_time_index', $indexes, true)) {
            // Index on punch_time: the punches list filters by date/month/range
            // with whereDate('punch_time', ...) — without this it table-scans.
            Schema::table('attendance_punches', function (Blueprint $table) {
                $table->index('punch_time');
            });
        }
    }

    public function down(): void
    {
        $indexes = collect(Schema::getIndexes('attendance_punches'))
            ->pluck('name')->all();

        if (in_array('attendance_punches_punch_time_index', $indexes, true)) {
            Schema::table('attendance_punches', function (Blueprint $table) {
                $table->dropIndex(['punch_time']);
            });
        }
    }
};
