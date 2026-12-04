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
// (Technical audit P1: the lookup pattern is '%role%', not
// '%role%IN%' — PostgreSQL normalises a CHECK definition to
// `role = ANY (ARRAY[...])`, which contains no 'IN', so the narrower
// pattern could find nothing and leave the old CHECK in place.)
//
// P0 FIX (Technical audit): the SQLite branch below used to be a
// no-op ("Laravel stores enums as plain varchar on SQLite") — WRONG.
// Laravel stores enum() on SQLite as VARCHAR + a CHECK constraint, so
// 'hr'/'it' inserts FAILED on Haroon's laptop with a CHECK violation
// even though the comment claimed they worked. SQLite now gets the
// same table-rebuild as migration 170200 (leaves): same columns, same
// foreign keys, same uniques/indexes — only the role CHECK widens.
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
                  AND pg_get_constraintdef(oid) ILIKE '%role%'
            ");
            foreach ($constraints as $constraint) {
                DB::statement('ALTER TABLE employees DROP CONSTRAINT "' . str_replace('"', '""', $constraint->conname) . '"');
            }
            DB::statement("ALTER TABLE employees ADD CONSTRAINT employees_role_check CHECK (role IN ({$list}))");
            return;
        }

        if ($driver === 'sqlite') {
            // SQLite cannot drop a CHECK constraint in place, so the
            // table is rebuilt (same columns, same foreign keys, same
            // uniques/indexes — only the role CHECK widens). Runs with
            // foreign keys off so the drop/rename cannot strand
            // references (users.employee_id points at this table).
            //
            // Master Report 7 (Team 2 P1-1): the rebuild below used to
            // be a FIXED column list — any column a LATER migration
            // added (joining_date 200100, photo_path 000003,
            // specialization / date_of_birth / category 000004) was
            // silently dropped when this migration's up() or down()
            // rebuilt the table, and the is_active index (000001) was
            // never recreated either. Carry them: detect each column /
            // index on the live table first, include it in the rebuild
            // when present (same conditional-carry pattern 170200
            // already uses for leaves half_day / half_period).
            $carryCols = [];
            foreach ([
                'joining_date' => 'DATE NULL',
                'photo_path' => 'VARCHAR(255) NULL',
                'specialization' => 'VARCHAR(255) NULL',
                'date_of_birth' => 'DATE NULL',
                'category' => 'VARCHAR(255) NULL',
            ] as $col => $def) {
                if (Schema::hasColumn('employees', $col)) {
                    $carryCols[$col] = $def;
                }
            }
            $hasIsActiveIndex = collect(Schema::getIndexes('employees'))
                ->contains(fn ($i) => ($i['name'] ?? null) === 'employees_is_active_index');
            $extraDefs = $carryCols === [] ? '' : ",\n                    ".implode(",\n                    ", array_map(fn ($c, $d) => "{$c} {$d}", array_keys($carryCols), $carryCols));
            $extraNames = $carryCols === [] ? '' : ', '.implode(', ', array_keys($carryCols));

            DB::statement('PRAGMA foreign_keys=OFF');
            try {
                // Item 21: a half-finished first run leaves
                // employees_new behind and the retry dies on "table
                // already exists" — drop any leftover first (same
                // guard 170200 already has for leaves_new).
                Schema::dropIfExists('employees_new');
                DB::statement("CREATE TABLE employees_new (
                    id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                    employee_id VARCHAR(255) NOT NULL UNIQUE,
                    name VARCHAR(255) NOT NULL,
                    designation VARCHAR(255) NULL,
                    email VARCHAR(255) NULL UNIQUE,
                    department_id INTEGER NULL,
                    shift_id INTEGER NULL,
                    campus VARCHAR(255) NOT NULL DEFAULT 'CFD Campus',
                    role VARCHAR(255) NOT NULL DEFAULT 'employee' CHECK (role IN ({$list})),
                    is_active TINYINT(1) NOT NULL DEFAULT 1,
                    created_at DATETIME NULL,
                    updated_at DATETIME NULL{$extraDefs},
                    FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE SET NULL,
                    FOREIGN KEY (shift_id) REFERENCES shifts (id) ON DELETE SET NULL
                )");
                DB::statement('INSERT INTO employees_new (id, employee_id, name, designation, email, department_id, shift_id, campus, role, is_active, created_at, updated_at'.$extraNames.') SELECT id, employee_id, name, designation, email, department_id, shift_id, campus, role, is_active, created_at, updated_at'.$extraNames.' FROM employees');
                Schema::drop('employees');
                Schema::rename('employees_new', 'employees');
                // FK-column indexes, like the original table had.
                DB::statement('CREATE INDEX employees_department_id_index ON employees (department_id)');
                DB::statement('CREATE INDEX employees_shift_id_index ON employees (shift_id)');
                if ($hasIsActiveIndex) {
                    DB::statement('CREATE INDEX employees_is_active_index ON employees (is_active)');
                }
            } finally {
                DB::statement('PRAGMA foreign_keys=ON');
            }

            return;
        }

        throw new \RuntimeException("Unsupported database driver for the employees role migration: {$driver} (supported: mysql, pgsql, sqlite).");
    }
};
