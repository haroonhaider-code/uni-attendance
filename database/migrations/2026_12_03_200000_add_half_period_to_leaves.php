<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Half-day AM/PM (Panel P1, 2026-12-03): leaves.half_period records
     * WHICH half of a half-day leave the employee is off — first_half
     * (morning) or second_half (afternoon). Nullable: full-day leaves
     * store NULL. Guarded so re-running the migration never errors.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('leaves', 'half_period')) {
            Schema::table('leaves', function (Blueprint $table) {
                $table->string('half_period', 20)->nullable()->after('half_day');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('leaves', 'half_period')) {
            Schema::table('leaves', function (Blueprint $table) {
                $table->dropColumn('half_period');
            });
        }
    }
};
