<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/**
 * Security audit Q6 (Group C, 2026-12-08) - password / role change
 * ke baad doosri sessions marni chahiye.
 *
 * Har test mein target user ki ek "chori shuda" session row sessions
 * table mein daali jati hai (phpunit mein SESSION_DRIVER=array hai,
 * is liye asal session rows wahan nahi banti - code sessions table
 * par seedha delete karta hai, is liye yeh row hi saboot hai).
 *
 * - Admin reset: target ki saari sessions marti hain.
 * - Email-link reset: target ki saari sessions marti hain.
 * - Role change (edit form): target ki saari sessions marti hain.
 * - Edit-form password change: target ki saari sessions marti hain.
 * - Khud ka password change: doosri sessions marti hain, current
 *   session bachti hai (dashboard phir bhi khulta hai).
 *
 * Run: php8.4 vendor/bin/phpunit --filter=SecurityGroupCSessionInvalidationTest
 */
class SecurityGroupCSessionInvalidationTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptLabs;
    protected Shift $shift;
    protected User $adminUser;
    protected User $superAdminUser;
    protected User $staffUser;
    protected Employee $staffEmployee;

    protected const NEW_PASSWORD = 'BrandNewPass123';

    protected function setUp(): void
    {
        parent::setUp();

        $this->deptLabs = Department::create(['name' => 'Computing Labs']);
        $this->shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $adminEmployee = $this->makeEmployee('7001', 'Admin User');
        $superAdminEmployee = $this->makeEmployee('7007', 'Super Admin User');
        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User');

        $this->adminUser = $this->makeUser('admin@uni.local', $adminEmployee, 'admin');
        $this->superAdminUser = $this->makeUser('superadmin@uni.local', $superAdminEmployee, 'super_admin');
        $this->staffUser = $this->makeUser('staff@uni.local', $this->staffEmployee, 'employee');
    }

    protected function makeEmployee(string $code, string $name): Employee
    {
        $employee = Employee::create([
            'employee_id' => $code,
            'name' => $name,
            'designation' => 'Assistant',
            'department_id' => $this->deptLabs->id,
            'shift_id' => $this->shift->id,
            'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $employee->role = 'employee';
        $employee->save();

        return $employee->fresh();
    }

    protected function makeUser(string $email, Employee $employee, string $role): User
    {
        $user = User::factory()->create([
            'name' => $employee->name,
            'email' => $email,
            'employee_id' => $employee->id,
        ]);
        $user->role = $role;
        $user->save();

        return $user->fresh();
    }

    /** Target user ki ek nakli "doosri device" session row daalo. */
    protected function plantStolenSession(User $user, string $id = 'stolen-session-id'): void
    {
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $user->id,
            'ip_address' => '203.0.113.9',
            'user_agent' => 'stolen-browser',
            'payload' => '{}',
            'last_activity' => now()->timestamp,
        ]);
    }

    protected function assertNoSessionsFor(User $user): void
    {
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
    }

    /** Admin reset ke baad target ki saari sessions marti hain. */
    public function test_admin_reset_kills_target_sessions(): void
    {
        $this->plantStolenSession($this->staffUser);

        $this->actingAs($this->superAdminUser)
            ->post(route('users.reset-password.update', $this->staffUser), [
                'password' => self::NEW_PASSWORD,
                'password_confirmation' => self::NEW_PASSWORD,
            ])->assertRedirect(route('users.index'));

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $this->staffUser->fresh()->password));
        $this->assertNoSessionsFor($this->staffUser);
    }

    /** Email-link reset ke baad target ki saari sessions marti hain. */
    public function test_email_link_reset_kills_target_sessions(): void
    {
        $this->plantStolenSession($this->staffUser);

        $token = Password::broker()->createToken($this->staffUser);

        $this->post(route('password.store'), [
            'token' => $token,
            'email' => $this->staffUser->email,
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $this->staffUser->fresh()->password));
        $this->assertNoSessionsFor($this->staffUser);
    }

    /** Role change ke baad target ki saari sessions marti hain. */
    public function test_role_change_kills_target_sessions(): void
    {
        $this->plantStolenSession($this->staffUser);

        $this->actingAs($this->superAdminUser)
            ->put(route('users.update', $this->staffUser), [
                'name' => $this->staffUser->name,
                'email' => $this->staffUser->email,
                'employee_id' => $this->staffEmployee->id,
                'role' => 'hr',
            ])->assertRedirect(route('users.index'));

        $this->assertSame('hr', $this->staffUser->fresh()->role);
        $this->assertNoSessionsFor($this->staffUser);
    }

    /** Edit-form password change ke baad bhi target ki sessions marti hain. */
    public function test_edit_form_password_change_kills_target_sessions(): void
    {
        $this->plantStolenSession($this->staffUser);

        $this->actingAs($this->adminUser)
            ->put(route('users.update', $this->staffUser), [
                'name' => $this->staffUser->name,
                'email' => $this->staffUser->email,
                'employee_id' => $this->staffEmployee->id,
                'role' => 'employee',
                'new_password' => self::NEW_PASSWORD,
                'new_password_confirmation' => self::NEW_PASSWORD,
                'current_password' => 'password',
            ])->assertRedirect(route('users.index'));

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $this->staffUser->fresh()->password));
        $this->assertNoSessionsFor($this->staffUser);
    }

    /** Khud ka password change: doosri sessions marti hain, current bachti hai. */
    public function test_self_password_change_kills_other_sessions_but_keeps_current(): void
    {
        $this->plantStolenSession($this->staffUser);

        $this->actingAs($this->staffUser)
            ->put(route('password.update'), [
                'current_password' => 'password',
                'password' => self::NEW_PASSWORD,
                'password_confirmation' => self::NEW_PASSWORD,
            ])->assertRedirect();

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $this->staffUser->fresh()->password));
        $this->assertNoSessionsFor($this->staffUser);

        // Current session zinda hai - dashboard phir bhi khulta hai.
        $this->actingAs($this->staffUser)
            ->get(route('dashboard'))
            ->assertOk();
    }
}
