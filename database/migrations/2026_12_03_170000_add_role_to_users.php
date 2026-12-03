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
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->nullable()->default('employee');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }
};
