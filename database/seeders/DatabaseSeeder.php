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
        // Schedule (2026-12-05, Haroon ki clarification): Sat/Sun
        // sirf REGULAR staff ke liye off hain — Security aur
        // Maintenance staff weekend par bhi aate hain. In shifts
        // ka off-day rule shift par hi stored hai (WorkSchedule),
        // ek global Mon-Fri rule nahi.
        // Security Shift: night shift (20:00–04:00), 7 din kaam —
        // off_days khali [] matlab koi weekly off nahi. Rotating
        // duty roster shift-change se badla jata hai.
        \App\Models\Shift::firstOrCreate(
            ['name' => 'Security Shift'],
            ['start_time' => '20:00', 'late_time' => '20:30', 'min_exit_time' => '02:00', 'end_time' => '04:00', 'is_night_shift' => true, 'off_days' => []]
        );
        // Security department + Day shift (guard roster,
        // 2026-12-06): Security Head yahan ke guards manage karta
        // hai. firstOrCreate — re-seed par duplicate nahi banta.
        // Night shift (Security Shift) upar pehle se seeded hai —
        // Day shift us ka alternate hai (08:00-16:00, weekly,
        // off_days NULL = default Sat+Sun; guard-admin shift form
        // se badal sakta hai).
        \App\Models\Department::firstOrCreate(['name' => 'Security']);
        \App\Models\Shift::firstOrCreate(
            ['name' => 'Security Day Shift'],
            ['start_time' => '08:00', 'late_time' => '08:30', 'min_exit_time' => '12:00', 'end_time' => '16:00', 'pattern_type' => 'weekly', 'off_days' => null]
        );
        // Maintenance Shift: rotating pattern — 6 din ka cycle,
        // positions 5-6 off (4 din kaam, 2 din off), anchor
        // 2026-12-07 (Monday). Cycle anchor se gina jata hai.
        \App\Models\Shift::firstOrCreate(
            ['name' => 'Maintenance Shift'],
            ['start_time' => '08:00', 'late_time' => '08:30', 'min_exit_time' => '12:00', 'end_time' => '16:00', 'pattern_type' => 'rotating', 'rotation_cycle_days' => 6, 'rotation_anchor_date' => '2026-12-07', 'rotation_off_positions' => [5, 6]]
        );
        // Round 6: Employee::$fillable no longer contains 'role', so
        // it is not passed to firstOrCreate() — it is set by the
        // query-builder update on the FRESH-INSTALL path only (see the
        // bottom of this seeder). Round 5 fix (Technical P2-17): the
        // old comment here claimed the role sync ran "on every run" —
        // it does not. When an admin login already exists the seeder
        // returns early above and the employee role is NOT re-synced.
        // That is safe: User::effectiveRole() takes the higher of the
        // login role and the employee role, so the login stays admin
        // either way; the sync only matters on a fresh install, where
        // login and employee roles must start in step.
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
        // Item 6: LeaveBalance::forEmployee() is READ-ONLY now — the
        // old calls here were no-ops and a fresh seed created ZERO
        // balance rows (and year-end earned carry was then lost for
        // leave-free employees, because rolloverYear() skips staff
        // with no prior-year row). Use ensureFor() per type instead.
        foreach (Employee::all() as $emp) {
            foreach (array_keys(LeaveBalance::DEFAULT_ENTITLEMENT) as $type) {
                LeaveBalance::ensureFor($emp->id, $type, now()->year);
            }
        }

        // Two-step leave approval (2026-12-04, P1-1): seed ONE demo
        // Department Head (Computing Labs) so the two-step flow can be
        // tested on a fresh install — and on a re-run, so an existing
        // laptop database gets the demo login too. Runs BEFORE the
        // adminExists early return below, so re-seeding an existing
        // install still creates it. Idempotent: nothing is created or
        // overwritten when a department_manager login already exists.
        $this->seedDemoDepartmentManager($dept, $shift);

        // Role Rights defaults (Haroon, 2026-12-06): role-level
        // permission rows — only the granted=true defaults are
        // written (see RolePermissionSeeder); a fresh table with no
        // rows behaves exactly like today's hard-coded gates.
        $this->call(RolePermissionSeeder::class);

        // Role templates (Haroon, 2026-12-06, Phase 3): seeds the
        // "Security Head" preset (see RoleTemplateSeeder).
        $this->call(RoleTemplateSeeder::class);

        // Fix (Technical P1-11): the old seeder FORCED the demo super_admin
        // (7044 / haroon@uni.local) on EVERY run — it overwrote the role
        // and link of that account even after Haroon had changed them, and
        // it threw when ADMIN_PASSWORD was missing even though an admin
        // already existed. Now: if ANY admin/super_admin LOGIN already
        // exists, the seeder creates nothing and overwrites nothing — it
        // only ensures the leave balances above.
        // Round 3 (Team 2 P1): the check is USER-only. The old check also
        // counted Employee.role — so a database where only the EMPLOYEE
        // row was admin (and no admin LOGIN existed) skipped the login
        // creation entirely, leaving a system with no way to log in as
        // an admin. An admin employee record without an admin login is
        // exactly the case that needs the fresh-install login created.
        // The demo admin is created ONLY on a fresh database with no admin
        // login at all.
        $adminExists = User::whereIn('role', ['admin', 'super_admin'])->exists();
        if ($adminExists) {
            $this->command?->info('An admin account already exists — seeder will not create or overwrite any admin login.');
            foreach (array_keys(LeaveBalance::DEFAULT_ENTITLEMENT) as $type) {
                LeaveBalance::ensureFor($employee->id, $type, now()->year);
            }

            // Master Report 7 (Technical P1-1 / Team 1 P1-1): the
            // early return above also skipped the ROLE SYNC — a
            // re-run never re-linked a login whose users.employee_id
            // was NULL. Haroon's own login (haroon@uni.local) is
            // exactly that case: if its link to employee 7044 is
            // NULL, the owner-delete test 403s because
            // actorEmployeeId() returns 0. Repair ONLY a NULL link
            // for haroon@uni.local → employee 7044 — never overwrite
            // an existing link, never touch any other account. (The
            // email fallback in LeaveController::actorEmployeeId()
            // covers unlinked owners in the app; this repair makes
            // the stored link correct again.)
            $haroonUser = User::where('email', 'haroon@uni.local')->first();
            if ($haroonUser && $haroonUser->employee_id === null) {
                $haroonEmployee = Employee::where('employee_id', '7044')->first();
                if ($haroonEmployee) {
                    $haroonUser->employee_id = $haroonEmployee->id;
                    $haroonUser->save();
                    $this->command?->info('Re-linked haroon@uni.local to employee 7044 (link was NULL).');
                }
            }

            return;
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
        // db:seed exit non-zero with a clear message. This only runs on a
        // fresh database with no admin yet (see the adminExists check above).
        if (! $adminPassword) {
            throw new \RuntimeException('SETUP FAILED: ADMIN_PASSWORD is not set in .env — no admin login user was created. Set ADMIN_PASSWORD (12+ characters) in .env and re-run `php artisan db:seed`.');
        }

        // IT fix (Role Testing): a short ADMIN_PASSWORD also FAILS LOUDLY
        // (throws, db:seed exits non-zero) instead of warning and exiting 0
        // with no admin login. A weak first password would otherwise be
        // permanent, because re-seeding never resets an existing password.
        // This only runs on a fresh database with no admin yet (see above).
        // Master Report 10: the rule is now the SAME as UserController
        // (Password::min(12)->letters()->numbers()) — the old check
        // accepted a 12-letter password with no digit, so the FIRST
        // admin login was weaker than every password the app itself
        // enforces afterwards.
        if (strlen($adminPassword) < 12 || ! preg_match('/[A-Za-z]/', $adminPassword) || ! preg_match('/[0-9]/', $adminPassword)) {
            throw new \RuntimeException('SETUP FAILED: ADMIN_PASSWORD must be at least 12 characters long and contain both letters and numbers — no admin login user was created. Set a strong password in .env and re-run `php artisan db:seed`.');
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
        // (Sets the role for the just-created user — users.role is not
        // mass-assignable, so it is set here via the query builder.)
        DB::table('users')->where('email', 'haroon@uni.local')->update([
            'role' => 'super_admin',
            'employee_id' => $employee->id,
        ]);
        // Fresh install only: the staff record holds super_admin too, so the
        // login role and the employee role start in step (no drift).
        DB::table('employees')->where('employee_id', '7044')->update(['role' => 'super_admin']);

        // Leave balances for the admin employee (in case the employee
        // already existed before the balance seeding above ran).
        // Item 6: ensureFor() — forEmployee() is read-only, see above.
        foreach (array_keys(LeaveBalance::DEFAULT_ENTITLEMENT) as $type) {
            LeaveBalance::ensureFor($employee->id, $type, now()->year);
        }
    }

    /**
     * Demo Department Head (two-step approval, 2026-12-04, P1-1).
     *
     * Employee 7050 "Demo Department Head", Head of Computing Labs,
     * login head@uni.local, role department_manager on BOTH records
     * (login + employee, kept in step like the admin seed). The
     * password comes from DEMO_MANAGER_PASSWORD in .env (via
     * config('app.demo_manager_password')) — NEVER hard-coded here,
     * same rule as ADMIN_PASSWORD. When it is missing or shorter
     * than 12 characters the LOGIN is skipped with a warning (not a
     * throw — unlike ADMIN_PASSWORD, a missing demo login must never
     * break seeding an existing install); the employee record is
     * still created, so setting DEMO_MANAGER_PASSWORD and re-running
     * `php artisan db:seed` creates the login then. Change the demo
     * password after first login, or delete the demo accounts once a
     * real Department Head exists.
     */
    protected function seedDemoDepartmentManager(\App\Models\Department $dept, \App\Models\Shift $shift): void
    {
        $employee = Employee::firstOrCreate(
            ['employee_id' => '7050'],
            ['name' => 'Demo Department Head', 'designation' => 'Head, Computing Labs', 'department_id' => $dept->id, 'shift_id' => $shift->id, 'email' => 'head@uni.local']
        );
        // 'role' is not mass-assignable — explicit assignment only.
        if ($employee->role !== 'department_manager') {
            $employee->role = 'department_manager';
            $employee->save();
        }
        foreach (array_keys(LeaveBalance::DEFAULT_ENTITLEMENT) as $type) {
            LeaveBalance::ensureFor($employee->id, $type, now()->year);
        }

        // A department_manager login already exists (demo or real) —
        // nothing to seed.
        if (User::where('role', 'department_manager')->exists()) {
            return;
        }

        $password = config('app.demo_manager_password');
        if (! $password) {
            $this->command?->warn('DEMO_MANAGER_PASSWORD is not set in .env — demo Department Head login (head@uni.local) was NOT created. Set DEMO_MANAGER_PASSWORD (12+ characters) and re-run `php artisan db:seed` to create it.');

            return;
        }
        if (strlen($password) < 12) {
            $this->command?->warn('DEMO_MANAGER_PASSWORD must be at least 12 characters — demo Department Head login (head@uni.local) was NOT created.');

            return;
        }

        User::firstOrCreate(
            ['email' => 'head@uni.local'],
            [
                'name' => 'Demo Department Head',
                'password' => Hash::make($password),
                'email_verified_at' => now(),
                'employee_id' => $employee->id,
            ]
        );
        // 'role' is not mass-assignable — set via the query builder.
        DB::table('users')->where('email', 'head@uni.local')->update([
            'role' => 'department_manager',
            'employee_id' => $employee->id,
        ]);
        $this->command?->info('Demo Department Head login created: head@uni.local (Computing Labs). Change its password after first login.');
    }
}
