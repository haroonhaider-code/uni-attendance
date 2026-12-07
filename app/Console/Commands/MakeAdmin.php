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
     * login's Gate role to admin and links it to employee 7044 - no
     * password change, no data loss, safe to run repeatedly.
     *
     * Round 3 (Team 4 P1): the old command could only make an ADMIN -
     * if the system was left with zero super_admins there was no way
     * back. `--super` upgrades the same login to super_admin instead:
     * `php artisan app:make-admin haroon@uni.local --super`.
     *
     * @var string
     */
    protected $signature = 'app:make-admin {email=haroon@uni.local} {--employee=7044} {--super : Make the login a super_admin instead of admin (recovery when no super_admin is left)}';

    /**
     * @var string
     */
    protected $description = 'Make a login user an admin (role=admin) and link it to an employee record';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $employeeCode = (string) $this->option('employee');
        // Round 3 (Team 4 P1): --super recovers a system with zero
        // super_admins; without it the command still only makes an admin.
        $targetRole = $this->option('super') ? 'super_admin' : 'admin';

        $employee = Employee::where('employee_id', $employeeCode)->first();
        if (! $employee) {
            $this->error("Employee {$employeeCode} not found. Run `php artisan db:seed` first.");
            return self::FAILURE;
        }

        // Employee record itself must be admin (effectiveRole() takes the
        // higher of users.role and employee.role).
        // FIX (Team 1): only UPGRADE - never demote a super_admin down
        // to admin by running this command again.
        // P1: the old check upgraded ONLY role 'employee' - an hr/it
        // user silently "succeeded" while staying hr/it. Upgrade
        // anything that is not already admin/super_admin. With --super,
        // an admin is also upgraded to super_admin (that is the point
        // of the flag); without it, a super_admin is never lowered.
        $needsEmployeeUpgrade = $this->option('super')
            ? $employee->role !== 'super_admin'
            : ! in_array($employee->role, ['admin', 'super_admin'], true);
        if ($needsEmployeeUpgrade) {
            DB::table('employees')->where('employee_id', $employeeCode)->update(['role' => $targetRole]);
        }

        $user = User::where('email', $email)->first();
        if (! $user) {
            $this->error("User {$email} not found. Run `php artisan db:seed` first (with ADMIN_PASSWORD set in .env).");
            return self::FAILURE;
        }

        // Query builder on purpose: bypasses mass-assignment, so the role
        // write can never be silently dropped. The link is always set;
        // the role is only UPGRADED (a super_admin login is never
        // demoted to admin by re-running this command without --super;
        // with --super an admin is upgraded to super_admin).
        $needsUserUpgrade = $this->option('super')
            ? $user->role !== 'super_admin'
            : ! in_array($user->role, ['admin', 'super_admin'], true);
        DB::table('users')->where('email', $email)->update(
            $needsUserUpgrade
                ? ['role' => $targetRole, 'employee_id' => $employee->id]
                : ['employee_id' => $employee->id]
        );

        // P1: VERIFY before printing success - the old code printed
        // "is now admin" unconditionally, even when the role write had
        // not actually taken effect (hr/it users). Re-read both records
        // and fail loudly if the effective role is still not admin.
        $fresh = $user->fresh();
        $freshEmployee = $employee->fresh();
        if (! in_array($fresh->effectiveRole(), ['admin', 'super_admin'], true)
            || ($this->option('super') && $fresh->effectiveRole() !== 'super_admin')) {
            $this->error("FAILED: {$email} is still '{$fresh->effectiveRole()}' after the upgrade (employee role: {$freshEmployee->role}, login role: {$fresh->role}). No success was reported - check the roles and re-run.");
            return self::FAILURE;
        }
        $this->info("{$email} is now {$targetRole} (effective role: {$fresh->effectiveRole()}, linked employee: {$employeeCode} {$employee->name}).");
        $this->info('Log out and log in again, then open /departments.');

        return self::SUCCESS;
    }
}
