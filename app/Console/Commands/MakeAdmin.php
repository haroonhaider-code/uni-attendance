<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Admin recovery command — app:make-admin (Dec 2026 wale 403 bug ka fix).
 * Kisi login ki role admin/super_admin bana kar us ko employee record se
 * link karta hai, bina password badle aur bina data khoye.
 */
class MakeAdmin extends Command
{
    /**
     * Dec 2026 wale 403 bug ka ek-command fix: agar /departments (ya koi
     * admin page) admin login ko "This action is unauthorized" kahe to
     * `php artisan app:make-admin haroon@uni.local` chalao. Yeh login ki
     * Gate role ko admin par majboor karta hai aur us ko employee 7044
     * se link karta hai — na password badalta hai, na data loss hota hai, dobara chalana safe hai.
     *
     * Round 3 (Team 4 P1): purana command sirf ADMIN bana sakta tha —
     * agar system mein zero super_admin reh jayen to wapas jaane ka koi
     * rasta nahi tha. `--super` usi login ko super_admin bana deta hai:
     * `php artisan app:make-admin haroon@uni.local --super`.
     *
     * @var string
     */
    protected $signature = 'app:make-admin {email=haroon@uni.local} {--employee=7044} {--super : Make the login a super_admin instead of admin (recovery when no super_admin is left)}';

    /**
     * @var string
     */
    protected $description = 'Make a login user an admin (role=admin) and link it to an employee record';

    /**
     * Admin banata hai: employee record aur user login dono ki role upgrade
     * karta hai (kabhi downgrade nahi), dono ko link karta hai, phir dobara
     * parh kar verify karta hai ke effective role waqai admin/super_admin
     * hai. Operator terminal se chalata hai (`php artisan app:make-admin`).
     * Return karta hai SUCCESS ya FAILURE (exit code).
     */
    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $employeeCode = (string) $this->option('employee');
        // Round 3 (Team 4 P1): --super zero super_admins wale system ko
        // recover karta hai; is ke baghair command ab bhi sirf admin banati hai.
        $targetRole = $this->option('super') ? 'super_admin' : 'admin';

        $employee = Employee::where('employee_id', $employeeCode)->first();
        if (! $employee) {
            $this->error("Employee {$employeeCode} not found. Run `php artisan db:seed` first.");
            return self::FAILURE;
        }

        // Employee record khud bhi admin hona chahiye (effectiveRole()
        // users.role aur employee.role mein se bara wala leti hai).
        // FIX (Team 1): sirf UPGRADE karo — is command ko dobara chala kar
        // kabhi super_admin ko admin par neeche na lao.
        // P1: purana check sirf 'employee' role ko upgrade karta tha — hr/it
        // user chup chaap "kamyab" hota tha jab ke hr/it hi rehta tha. Jo bhi
        // admin/super_admin nahi hai us ko upgrade karo. --super ke saath admin
        // ko bhi super_admin par upgrade kiya jata hai (flag ka maqsad yahi
        // hai); is ke baghair super_admin ko kabhi neeche nahi laya jata.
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

        // Query builder jaan boojh kar: mass-assignment ko bypass karta hai,
        // is liye role write kabhi chup chaap drop nahi ho sakti. Link hamesha
        // set hoti hai; role sirf UPGRADE hoti hai (is command ko --super ke
        // baghair dobara chalane se super_admin login kabhi admin par neeche
        // nahi aata; --super ke saath admin super_admin par upgrade hota hai).
        $needsUserUpgrade = $this->option('super')
            ? $user->role !== 'super_admin'
            : ! in_array($user->role, ['admin', 'super_admin'], true);
        DB::table('users')->where('email', $email)->update(
            $needsUserUpgrade
                ? ['role' => $targetRole, 'employee_id' => $employee->id]
                : ['employee_id' => $employee->id]
        );

        // P1: success print karne se PEHLE VERIFY karo — purana code "is now
        // admin" bina shart ke print karta tha, jab ke role write asal mein
        // lagi hi nahi hoti thi (hr/it users). Dono records dobara parho aur
        // zor se fail karo agar effective role abhi bhi admin nahi hai.
        $fresh = $user->fresh();
        $freshEmployee = $employee->fresh();
        if (! in_array($fresh->effectiveRole(), ['admin', 'super_admin'], true)
            || ($this->option('super') && $fresh->effectiveRole() !== 'super_admin')) {
            $this->error("FAILED: {$email} is still '{$fresh->effectiveRole()}' after the upgrade (employee role: {$freshEmployee->role}, login role: {$fresh->role}). No success was reported — check the roles and re-run.");
            return self::FAILURE;
        }
        $this->info("{$email} is now {$targetRole} (effective role: {$fresh->effectiveRole()}, linked employee: {$employeeCode} {$employee->name}).");
        $this->info('Log out and log in again, then open /departments.');

        return self::SUCCESS;
    }
}
