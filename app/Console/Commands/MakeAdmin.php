<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Console\Command;

class MakeAdmin extends Command
{
    /**
     * One-command fix for the Dec 2026 403 bug: if /departments (or any
     * admin page) says "This action is unauthorized" for the admin login,
     * run `php artisan app:make-admin haroon@uni.local`. It forces the
     * login's Gate role to admin and links it to employee 7044 — no
     * password change, no data loss, safe to run repeatedly.
     *
     * @var string
     */
    protected $signature = 'app:make-admin {email=haroon@uni.local} {--employee=7044}';

    /**
     * @var string
     */
    protected $description = 'Make a login user an admin (role=admin) and link it to an employee record';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $employeeCode = (string) $this->option('employee');

        $employee = Employee::where('employee_id', $employeeCode)->first();
        if (! $employee) {
            $this->error("Employee {$employeeCode} not found. Run `php artisan db:seed` first.");
            return self::FAILURE;
        }

        // Employee record itself must be admin (effectiveRole() takes the
        // higher of users.role and employee.role). Explicit assignment —
        // users.role / Employee.role are set field-by-field, never by
        // mass-assignment (users.role is not $fillable any more).
        $employee->role = 'admin';
        $employee->save();

        $user = User::where('email', $email)->first();
        if (! $user) {
            $this->error("User {$email} not found. Run `php artisan db:seed` first (with ADMIN_PASSWORD set in .env).");
            return self::FAILURE;
        }

        $user->role = 'admin';
        $user->employee_id = $employee->id;
        $user->save();

        $fresh = $user->fresh();
        $this->info("{$email} is now admin (effective role: {$fresh->effectiveRole()}, linked employee: {$employeeCode} {$employee->name}).");
        $this->info('Log out and log in again, then open /departments.');

        return self::SUCCESS;
    }
}
