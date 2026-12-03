<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// TEAM 2 — NEW migration (full retest 2026-12-03, TOP PRIORITY: ROLE
// DASHBOARDS). Haroon asked for HR and IT role dashboards, but the roles
// 'hr' and 'it' did NOT exist anywhere: employees.role is an ENUM of
// only ['employee','admin','super_admin'], users.role is a free string,
// EmployeeController validates in:employee,admin,super_admin, and every
// Gate is isAdmin()-only. This migration extends the employees.role
// ENUM to ['employee','hr','it','admin','super_admin'].
//
// IT fix (Role Testing): the PostgreSQL branch NO LONGER assumes the
// check-constraint name 'employees_role_check'. It discovers whatever
// CHECK constraint enforces the role list (via pg_constraint /
// pg_get_constraintdef) and drops that one, so the migration works
// whatever the constraint was actually named on the server. No manual
// `\d employees` check is needed before running any more.
//  3. SQLite branch is a no-op on purpose: Laravel stores enums as
//     plain varchar on SQLite, so 'hr'/'it' already insert on Haroon's
//     laptop without any change.
//  4. This file alone does NOT create HR/IT dashboards — Gates in
//     AppServiceProvider and DashboardController still treat hr/it as
//     non-admin (employee dashboard) until Team 1/3 add them.
//     User::effectiveRole() (fixed copy in team2/) already ranks hr/it.
return new class extends Migration
{
    private const ROLES = ['employee', 'hr', 'it', 'admin', 'super_admin'];

    private const OLD_ROLES = ['employee', 'admin', 'super_admin'];

    public function up(): void
    {
        $this->setRoles(self::ROLES);
    }

    public function down(): void
    {
        // Refuse to shrink the enum while hr/it rows exist — silently
        // rewriting their role would lock those users out of their role.
        $inUse = DB::table('employees')->whereIn('role', ['hr', 'it'])->exists();
        if ($inUse) {
            throw new \RuntimeException('Cannot roll back: employees with role hr/it still exist. Reassign them first.');
        }

        $this->setRoles(self::OLD_ROLES);
    }

    private function setRoles(array $roles): void
    {
        $driver = Schema::getConnection()->getDriverName();
        $list = "'".implode("','", $roles)."'";

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE employees MODIFY role ENUM({$list}) NOT NULL DEFAULT 'employee'");
            return;
        }

        if ($driver === 'pgsql') {
            // Defensive: find the actual CHECK constraint(s) enforcing the
            // role list instead of assuming the name 'employees_role_check'
            // (Laravel/PostgreSQL may have named it differently). A
            // constraint whose definition mentions role IN (...) is the one.
            $constraints = DB::select("
                SELECT conname FROM pg_constraint
                WHERE conrelid = 'employees'::regclass AND contype = 'c'
                  AND pg_get_constraintdef(oid) ILIKE '%role%IN%'
            ");
            foreach ($constraints as $constraint) {
                DB::statement('ALTER TABLE employees DROP CONSTRAINT "' . str_replace('"', '""', $constraint->conname) . '"');
            }
            DB::statement("ALTER TABLE employees ADD CONSTRAINT employees_role_check CHECK (role IN ({$list}))");
            return;
        }

        // sqlite (and any other driver): enum is stored as plain text,
        // no constraint to change — nothing to do.
    }
};
