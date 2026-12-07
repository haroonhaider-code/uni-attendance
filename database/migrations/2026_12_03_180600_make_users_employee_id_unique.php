<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * P1 DB: users.employee_id was NOT unique - two login accounts
     * could link to the same employee record, so effectiveRole(),
     * isActiveAccount() and the "linked user" sync could disagree
     * about who that employee is. This makes it unique.
     *
     * Duplicates are resolved BEFORE the constraint is added: for
     * each employee_id held by several users, only the earliest
     * account (lowest id) keeps the link; the others are unlinked
     * (employee_id = NULL) - never deleted, so no login is lost.
     */
    public function up(): void
    {
        DB::statement("UPDATE users SET employee_id = NULL WHERE employee_id IS NOT NULL AND id NOT IN (SELECT id FROM (SELECT MIN(id) AS id FROM users WHERE employee_id IS NOT NULL GROUP BY employee_id) AS keepers)");

        $indexes = collect(Schema::getIndexes('users'))->pluck('name')->all();
        if (! in_array('users_employee_id_unique', $indexes, true)) {
            Schema::table('users', function ($table) {
                $table->unique('employee_id');
            });
        }
    }

    public function down(): void
    {
        $indexes = collect(Schema::getIndexes('users'))->pluck('name')->all();
        if (in_array('users_employee_id_unique', $indexes, true)) {
            Schema::table('users', function ($table) {
                $table->dropUnique('users_employee_id_unique');
            });
        }
    }
};
