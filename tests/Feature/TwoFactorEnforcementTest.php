<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Security audit Q6 (Group C, 2026-12-08) - 2FA enforcement,
 * SAFE rollout.
 *
 * Flag TWO_FACTOR_ENFORCE_ROLES (config two_factor.enforce_roles)
 * default khali / OFF hai: bina flag ke koi enforced nahi hota.
 * Flag lagne par enforced role ka user bina confirmed 2FA ke
 * setup page par bheja jata hai - enroll kar sakta hai, lockout
 * NAHI hota (setup / confirm khule rehte hain). Confirmed 2FA
 * wala user pehle jaisa challenge deta hai.
 *
 * ENROLMENT DEPENDENCY: yeh enforcement tabhi lagana jab Haroon
 * (aur baaki enforced admins) PEHLE khud 2FA enroll kar chuke
 * hon. Flag ke baghair enforcement kuch nahi karta - Haroon ko
 * enroll karna hai, phir flag lagana hai (masalan
 * TWO_FACTOR_ENFORCE_ROLES=admin,hr,it).
 *
 * Run: php8.4 vendor/bin/phpunit --filter=TwoFactorEnforcementTest
 */
class TwoFactorEnforcementTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;
    protected User $superAdminUser;
    protected User $hrUser;
    protected User $staffUser;

    protected function setUp(): void
    {
        parent::setUp();

        $dept = Department::create(['name' => 'Computing Labs']);
        $shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $this->adminUser = $this->makeUser('7001', 'Admin User', 'admin@uni.local', $dept, $shift, 'admin');
        $this->superAdminUser = $this->makeUser('7007', 'Super Admin User', 'superadmin@uni.local', $dept, $shift, 'super_admin');
        $this->hrUser = $this->makeUser('7005', 'HR User', 'hr@uni.local', $dept, $shift, 'hr');
        $this->staffUser = $this->makeUser('7002', 'Staff User', 'staff@uni.local', $dept, $shift, 'employee');
    }

    protected function makeUser(string $code, string $name, string $email, Department $dept, Shift $shift, string $role): User
    {
        $employee = Employee::create([
            'employee_id' => $code,
            'name' => $name,
            'designation' => 'Assistant',
            'department_id' => $dept->id,
            'shift_id' => $shift->id,
            'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $employee->role = 'employee';
        $employee->save();

        $user = User::factory()->create([
            'name' => $name,
            'email' => $email,
            'employee_id' => $employee->id,
        ]);
        $user->role = $role;
        $user->save();

        return $user->fresh();
    }

    protected function enableEnforcement(): void
    {
        config(['two_factor.enforce_roles' => ['admin', 'hr', 'it']]);
    }

    protected function currentCode(User $user): string
    {
        return (new Google2FA())->getCurrentOtp($user->fresh()->two_factor_secret);
    }

    protected function confirmTwoFactor(User $user): void
    {
        $this->actingAs($user)->get(route('profile.two-factor.show'))->assertOk();
        $this->actingAs($user)
            ->post(route('profile.two-factor.confirm'), ['code' => $this->currentCode($user), 'current_password' => 'password'])
            ->assertRedirect(route('profile.two-factor.recovery-codes'));
    }

    /** Default OFF: bina 2FA ke admin dashboard khol sakta hai. */
    public function test_enforcement_off_by_default(): void
    {
        $this->assertSame([], config('two_factor.enforce_roles'));

        $this->actingAs($this->adminUser)
            ->get(route('dashboard'))
            ->assertOk();
    }

    /** Flag on: bina 2FA ke admin setup page par bheja jata hai. */
    public function test_enforced_admin_without_two_factor_is_sent_to_setup(): void
    {
        $this->enableEnforcement();

        $this->actingAs($this->adminUser)
            ->get(route('dashboard'))
            ->assertRedirect(route('profile.two-factor.show'));
    }

    /** Flag on: 'admin' super_admin ko bhi cover karta hai. */
    public function test_enforced_super_admin_is_covered_by_admin_role(): void
    {
        $this->enableEnforcement();

        $this->actingAs($this->superAdminUser)
            ->get(route('dashboard'))
            ->assertRedirect(route('profile.two-factor.show'));
    }

    /** Flag on: bina 2FA ke HR bhi setup par jata hai, plain employee nahi. */
    public function test_enforced_hr_is_sent_to_setup_but_plain_employee_is_not(): void
    {
        $this->enableEnforcement();

        $this->actingAs($this->hrUser)
            ->get(route('dashboard'))
            ->assertRedirect(route('profile.two-factor.show'));

        $this->actingAs($this->staffUser)
            ->get(route('dashboard'))
            ->assertOk();
    }

    /** Flag on: setup page khula rehta hai - dead-end lockout nahi. */
    public function test_enforced_admin_can_still_open_setup_and_enrol(): void
    {
        $this->enableEnforcement();

        $this->actingAs($this->adminUser)
            ->get(route('profile.two-factor.show'))
            ->assertOk()
            ->assertSee('Manual entry secret');

        // Enrolment poori kar sakta hai - phir challenge lagta hai.
        // (R13: confirm ne is session ka flag lagaya hai, is liye
        // fresh login jaisa karne ke liye flag saaf karo.)
        $this->confirmTwoFactor($this->adminUser);
        $this->assertNotNull($this->adminUser->fresh()->two_factor_confirmed_at);

        $this->actingAs($this->adminUser)
            ->withSession(['two_factor_authenticated' => false])
            ->get(route('dashboard'))
            ->assertRedirect(route('two-factor-challenge.show'));
    }

    /** Flag on: confirmed 2FA wala admin pehle jaisa challenge deta hai. */
    public function test_enforced_admin_with_confirmed_two_factor_is_challenged(): void
    {
        $this->enableEnforcement();
        $this->confirmTwoFactor($this->adminUser);

        // R13: confirm ne is session ka flag lagaya hai - fresh
        // login jaisa karne ke liye flag saaf karo.
        $this->actingAs($this->adminUser)
            ->withSession(['two_factor_authenticated' => false])
            ->get(route('dashboard'))
            ->assertRedirect(route('two-factor-challenge.show'));

        $this->actingAs($this->adminUser)
            ->withSession(['two_factor_authenticated' => true])
            ->get(route('dashboard'))
            ->assertOk();
    }

    /** Flag on: profile page khula rehta hai (password change ka rasta). */
    public function test_enforced_admin_can_still_open_profile_page(): void
    {
        $this->enableEnforcement();

        $this->actingAs($this->adminUser)
            ->get(route('profile.edit'))
            ->assertOk();
    }
}
