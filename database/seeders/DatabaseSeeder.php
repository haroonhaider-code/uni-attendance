<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\User;
use Illuminate\Database\Seeder;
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
        $employee = Employee::firstOrCreate(
            ['employee_id' => '7044'],
            ['name' => 'Haroon Haider', 'designation' => 'Assistant, Computing Labs', 'department_id' => $dept->id, 'shift_id' => $shift->id, 'role' => 'admin']
        );

        // Default leave balances (casual 15 / earned 10 / sick 10) for
        // every employee on record, current year.
        foreach (Employee::all() as $emp) {
            LeaveBalance::forEmployee($emp->id, now()->year);
        }

        // Login user: public registration is DISABLED (routes/auth.php), so
        // a fresh database has no way to log in unless the seeder creates
        // the admin account. The password is NEVER hard-coded here: set
        // ADMIN_PASSWORD in .env before running `php artisan db:seed`
        // (see .env.example). If the user already exists, firstOrCreate
        // leaves it untouched, so re-seeding never resets the password.
        //
        // The password is read via config('app.admin_password'), NOT
        // env() directly: after `php artisan config:cache` (standard on a
        // server) env() returns null outside config files, so seeding on a
        // cached-config server would silently create no login user.
        // Seed BEFORE running `config:cache` (see DEPLOY.md).
        $adminPassword = config('app.admin_password');

        if (! $adminPassword) {
            $this->command?->warn('ADMIN_PASSWORD is not set in .env: no login user was created. Set ADMIN_PASSWORD and re-run `php artisan db:seed`.');

            return;
        }

        // Fail loudly on a weak admin password (Panel Round 1, P4 #4):
        // minimum 12 characters. A weak first password would otherwise be
        // permanent, because re-seeding never resets an existing password.
        if (strlen($adminPassword) < 12) {
            throw new \RuntimeException('ADMIN_PASSWORD must be at least 12 characters long. Set a strong password in .env and re-run `php artisan db:seed`. No login user was created.');
        }

        $user = User::firstOrCreate(
            ['email' => 'haroon@uni.local'],
            [
                'name' => 'Haroon Haider',
                'password' => Hash::make($adminPassword),
                'email_verified_at' => now(),
            ]
        );

        // Link the login account to its staff record (users.employee_id):
        // this powers the "My Today" card and the default "my punches"
        // filter on the dashboard / punches list. Also sync the Gate
        // role: users.role is the Gate authority, Employee.role is the
        // HR record — the admin account gets users.role = 'admin' so the
        // gates (manage-employees, approve-leaves, ...) pass for Haroon.
        if (! $user->employee_id) {
            $user->update(['employee_id' => $employee->id]);
        }
        if ($employee->role !== 'admin') {
            $employee->update(['role' => 'admin']);
        }
        if ($user->fresh()->role !== 'admin') {
            $user->update(['role' => 'admin']);
        }

        // Leave balances for the admin employee (in case the employee
        // already existed before the balance seeding above ran).
        LeaveBalance::forEmployee($employee->id, now()->year);
    }
}
