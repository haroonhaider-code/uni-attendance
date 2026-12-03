<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // No Model::unguard() here (Panel Round 1, P4): seeding relies on
        // each model's $fillable only. Department/Shift/Employee/User all
        // declare $fillable for every field used below.
        $dept = \App\Models\Department::firstOrCreate(['name' => 'Computing Labs']);
        $shift = \App\Models\Shift::firstOrCreate(
            ['name' => 'Faculty Shift'],
            ['start_time' => '09:00', 'late_time' => '10:00', 'min_exit_time' => '14:00', 'end_time' => '17:00']
        );
        // Round 6: Employee::$fillable no longer contains 'role', so
        // it is not passed to firstOrCreate() — the forced query-builder
        // update below (role sync first) sets 'super_admin' on every
        // run, create or existing row.
        $employee = Employee::firstOrCreate(
            ['employee_id' => '7044'],
            ['name' => 'Haroon Haider', 'designation' => 'Assistant, Computing Labs', 'department_id' => $dept->id, 'shift_id' => $shift->id]
        );

        // Roles (canonical): employee, hr, it, department_manager
        // (Department Manager / Department Head — ONE value only),
        // admin,
        // super_admin. 'department_manager' is assigned ONLY by a
        // super_admin (EmployeeController / UserController enforce
        // this); it is scoped to the manager's own department.
        // Default leave balances (casual 15 / earned 10 / sick 10) for
        // every employee on record, current year.
        foreach (Employee::all() as $emp) {
            LeaveBalance::forEmployee($emp->id, now()->year);
        }

        // FIX (403 bug, Dec 2026) — ROLE SYNC FIRST, BEFORE ANY PASSWORD
        // CHECK. The old seeder returned early / threw when ADMIN_PASSWORD
        // was missing or short, so the role sync below never ran: the
        // existing haroon@uni.local kept users.role = 'employee' (the
        // migration 170000 default), which shadowed Employee 7044's
        // 'admin' role, and every Gate denied him with 403 on
        // /departments even after `db:seed`. Role sync now runs ALWAYS,
        // for an existing user as well as a new one, and uses the query
        // builder so mass-assignment can never silently drop the write.
        // Employee 7044 is forced to 'super_admin' too — firstOrCreate only
        // applies its values on CREATE, never on an existing row.
        DB::table('employees')->where('employee_id', '7044')->update(['role' => 'super_admin']);
        $employee = $employee->fresh();

        $existingUser = User::where('email', 'haroon@uni.local')->first();
        if ($existingUser) {
            DB::table('users')->where('email', 'haroon@uni.local')->update([
                'role' => 'super_admin',
                'employee_id' => $employee->id,
            ]);
            $this->command?->info('haroon@uni.local role set to super_admin + linked to employee 7044.');
        }

        // Login user: public registration is DISABLED (routes/auth.php), so
        // a fresh database has no way to log in unless the seeder creates
        // the admin account. The password is NEVER hard-coded here: set
        // ADMIN_PASSWORD in .env before running `php artisan db:seed`
        // (see .env.example).
        //
        // The password is read via config('app.admin_password'), NOT
        // env() directly: after `php artisan config:cache` (standard on a
        // server) env() returns null outside config files, so seeding on a
        // cached-config server would silently create no login user.
        // Seed BEFORE running `config:cache` (see DEPLOY.md).
        // If config is cached from before ADMIN_PASSWORD was set, run
        // `php artisan config:clear` first, then re-run `db:seed`.
        $adminPassword = config('app.admin_password');

        // IT fix (Role Testing): FAIL LOUDLY, do not warn-and-exit-0. A missing
        // ADMIN_PASSWORD used to leave a fresh install with NO admin login
        // while `php artisan db:seed` still exited 0. Throwing here makes
        // db:seed exit non-zero with a clear message. This runs AFTER the
        // role sync above, so the sync is never blocked by a bad password.
        if (! $adminPassword) {
            throw new \RuntimeException('SETUP FAILED: ADMIN_PASSWORD is not set in .env — no admin login user was created. Set ADMIN_PASSWORD (12+ characters) in .env and re-run `php artisan db:seed`. (Role sync above still ran.)');
        }

        // IT fix (Role Testing): a short ADMIN_PASSWORD also FAILS LOUDLY
        // (throws, db:seed exits non-zero) instead of warning and exiting 0
        // with no admin login. A weak first password would otherwise be
        // permanent, because re-seeding never resets an existing password.
        // This check is AFTER the role sync above, so it can never block it.
        if (strlen($adminPassword) < 12) {
            throw new \RuntimeException('SETUP FAILED: ADMIN_PASSWORD must be at least 12 characters long — no admin login user was created. Set a strong password in .env and re-run `php artisan db:seed`. (Role sync above still ran.)');
        }

        // Round 5 P0 #3: 'role' is NOT in User::$fillable any more,
        // so it must not ride along in this firstOrCreate() — it would
        // be silently dropped. The DB::table update just below sets the
        // role explicitly (query builder), for new and existing users.
        $user = User::firstOrCreate(
            ['email' => 'haroon@uni.local'],
            [
                'name' => 'Haroon Haider',
                'password' => Hash::make($adminPassword),
                'email_verified_at' => now(),
                'employee_id' => $employee->id,
            ]
        );

        // Link the login account to its staff record (users.employee_id):
        // this powers the "My Today" card and the default "my punches"
        // filter on the dashboard / punches list. Also sync the Gate
        // role: users.role is the Gate authority, Employee.role is the
        // HR record — the owner account gets users.role = 'super_admin' so the
        // gates (manage-employees, approve-leaves, ...) pass for Haroon.
        // (Already done above via query builder for existing users; this
        // covers the just-created user as well.)
        DB::table('users')->where('email', 'haroon@uni.local')->update([
            'role' => 'super_admin',
            'employee_id' => $employee->id,
        ]);

        // Leave balances for the admin employee (in case the employee
        // already existed before the balance seeding above ran).
        LeaveBalance::forEmployee($employee->id, now()->year);
    }
}
