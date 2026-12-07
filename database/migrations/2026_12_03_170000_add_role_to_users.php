<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * users.role is the GATE authority: AppServiceProvider gates read
     * User::effectiveRole(), which is users.role first. Employee.role is
     * only the HR record on the staff file. The two are synced in
     * DatabaseSeeder and EmployeeController (store/update) so an admin
     * promoted/demoted on the employee record gets the same login rights.
     * Default 'employee': a login with no explicit role is a plain employee.
     *
     * TEAM 2 NOTE (full retest 2026-12-03): users.role is a plain STRING,
     * while employees.role is an ENUM ['employee','admin','super_admin']
     * - the two can drift (a typo'd users.role passes the DB and is
     * silently treated as rank 0 / employee by effectiveRole()). The
     * column is deliberately left a string here so 'hr'/'it' (new
     * migration 180000) are accepted without a second users migration;
     * validation must stay in EmployeeController (in:employee,hr,it,
     * admin,super_admin) - see TEAM2-REVIEW.md § ROLE DASHBOARDS.
     */
    public function up(): void
    {
        // TEAM 2 FIX: was NOT idempotent - guard added (same class of
        // bug as the 160000 blocker). No-op on already-migrated DBs.
        if (! Schema::hasColumn('users', 'role')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('role')->nullable()->default('employee');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'role')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('role');
            });
        }
    }
};
