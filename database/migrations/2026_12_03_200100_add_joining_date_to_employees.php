<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Joining date (Role Test HR, pro-rata, 2026-12-03): employees.joining_date
     * drives LeaveBalance::proRatedEntitlement() — an employee who joins
     * mid-year gets a pro-rated entitlement for the joining year only.
     * Nullable: employees hired before this field existed keep the full
     * default entitlement. Guarded so re-running never errors.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('employees', 'joining_date')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->date('joining_date')->nullable()->after('campus');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('employees', 'joining_date')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->dropColumn('joining_date');
            });
        }
    }
};
