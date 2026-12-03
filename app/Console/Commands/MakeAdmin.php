<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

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
        // higher of users.role and employee.role).
        DB::table('employees')->where('employee_id', $employeeCode)->update(['role' => 'admin']);

        $user = User::where('email', $email)->first();
        if (! $user) {
            $this->error("User {$email} not found. Run `php artisan db:seed` first (with ADMIN_PASSWORD set in .env).");
            return self::FAILURE;
        }

        // Query builder on purpose: bypasses mass-assignment, so the role
        // write can never be silently dropped.
        DB::table('users')->where('email', $email)->update([
            'role' => 'admin',
            'employee_id' => $employee->id,
        ]);

        $fresh = $user->fresh();
        $this->info("{$email} is now admin (effective role: {$fresh->effectiveRole()}, linked employee: {$employeeCode} {$employee->name}).");
        $this->info('Log out and log in again, then open /departments.');

        return self::SUCCESS;
    }
}
