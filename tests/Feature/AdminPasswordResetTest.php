<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use App\Models\UserPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Admin / IT password reset (Haroon, 2026-12-06).
 *
 * Target matrix - enforced in the gate AND the controller, not
 * just by hiding the button:
 *   target employee -> IT (with the individual grant), plain
 *     admin, or super_admin
 *   target hr / it / department_manager / admin / super_admin
 *     -> super_admin ONLY
 *   own password -> NEVER through this action (Update Password
 *     form instead).
 *
 * The email self-service reset cannot work (sending is OFF,
 * MAIL_MAILER=log), which is why this action exists.
 */
class AdminPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptLabs;
    protected Department $deptIt;
    protected Shift $shift;
    protected User $adminUser;
    protected User $superAdminUser;
    protected User $superAdminUser2;
    protected User $hrUser;
    protected User $itUser;
    protected User $itUserGranted;
    protected User $managerUser;
    protected User $staffUser;

    protected const NEW_PASSWORD = 'NewPass123456';

    protected function setUp(): void
    {
        parent::setUp();

        $this->deptLabs = Department::create(['name' => 'Computing Labs']);
        $this->deptIt = Department::create(['name' => 'IT Services']);
        $this->shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $adminEmployee = $this->makeEmployee('7001', 'Admin User', $this->deptLabs);
        $superAdminEmployee = $this->makeEmployee('7007', 'Super Admin User', $this->deptLabs);
        $superAdminEmployee2 = $this->makeEmployee('7009', 'Super Admin Two', $this->deptLabs);
        $hrEmployee = $this->makeEmployee('7005', 'HR User', $this->deptLabs);
        $itEmployee = $this->makeEmployee('7006', 'IT User', $this->deptLabs);
        $itEmployeeGranted = $this->makeEmployee('7008', 'IT Granted User', $this->deptLabs);
        $managerEmployee = $this->makeEmployee('7004', 'Manager User', $this->deptIt);
        $staffEmployee = $this->makeEmployee('7002', 'Staff User', $this->deptLabs);

        $this->adminUser = $this->makeUser('admin@uni.local', $adminEmployee, 'admin');
        $this->superAdminUser = $this->makeUser('superadmin@uni.local', $superAdminEmployee, 'super_admin');
        $this->superAdminUser2 = $this->makeUser('superadmin2@uni.local', $superAdminEmployee2, 'super_admin');
        $this->hrUser = $this->makeUser('hr@uni.local', $hrEmployee, 'hr');
        $this->itUser = $this->makeUser('it@uni.local', $itEmployee, 'it');
        $this->itUserGranted = $this->makeUser('itgranted@uni.local', $itEmployeeGranted, 'it');
        $this->managerUser = $this->makeUser('manager@uni.local', $managerEmployee, 'department_manager');
        $this->staffUser = $this->makeUser('staff@uni.local', $staffEmployee, 'employee');

        // The granted IT user holds the individual reset grant.
        UserPermission::setGrants((int) $this->itUserGranted->id, 'it', ['reset-user-passwords' => true]);
    }

    protected function makeEmployee(string $code, string $name, Department $dept): Employee
    {
        $employee = Employee::create([
            'employee_id' => $code,
            'name' => $name,
            'designation' => 'Assistant',
            'department_id' => $dept->id,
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

    protected function resetPayload(string $password = self::NEW_PASSWORD): array
    {
        return ['password' => $password, 'password_confirmation' => $password];
    }

    // -----------------------------------------------------------------
    // Allowed resets
    // -----------------------------------------------------------------

    public function test_admin_can_reset_employee_password_and_login_works(): void
    {
        $this->actingAs($this->adminUser)
            ->post(route('users.reset-password.update', $this->staffUser), $this->resetPayload())
            ->assertRedirect(route('users.index'));

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $this->staffUser->fresh()->password));

        // The new password really logs in (log out first - the
        // actingAs admin from the reset above is still signed in).
        $this->post(route('logout'));
        $this->post('/login', ['email' => $this->staffUser->email, 'password' => self::NEW_PASSWORD])
            ->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($this->staffUser);
    }

    public function test_it_with_grant_can_reset_employee_password(): void
    {
        $this->actingAs($this->itUserGranted)
            ->get(route('users.reset-password', $this->staffUser))
            ->assertOk();
        $this->actingAs($this->itUserGranted)
            ->post(route('users.reset-password.update', $this->staffUser), $this->resetPayload())
            ->assertRedirect();

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $this->staffUser->fresh()->password));
    }

    public function test_super_admin_can_reset_any_target(): void
    {
        foreach ([$this->staffUser, $this->hrUser, $this->itUser, $this->managerUser, $this->adminUser, $this->superAdminUser2] as $target) {
            $this->actingAs($this->superAdminUser)
                ->post(route('users.reset-password.update', $target), $this->resetPayload())
                ->assertRedirect();
            $this->assertTrue(Hash::check(self::NEW_PASSWORD, $target->fresh()->password));
        }
    }

    // -----------------------------------------------------------------
    // Forbidden targets
    // -----------------------------------------------------------------

    public function test_it_without_grant_gets_403(): void
    {
        $this->actingAs($this->itUser)
            ->get(route('users.reset-password', $this->staffUser))
            ->assertForbidden();
        $this->actingAs($this->itUser)
            ->post(route('users.reset-password.update', $this->staffUser), $this->resetPayload())
            ->assertForbidden();
        $this->assertFalse(Hash::check(self::NEW_PASSWORD, $this->staffUser->fresh()->password));
    }

    public function test_it_with_grant_gets_403_on_privileged_targets(): void
    {
        foreach ([$this->hrUser, $this->itUser, $this->managerUser, $this->adminUser, $this->superAdminUser] as $target) {
            $this->actingAs($this->itUserGranted)
                ->post(route('users.reset-password.update', $target), $this->resetPayload())
                ->assertForbidden();
            $this->assertFalse(Hash::check(self::NEW_PASSWORD, $target->fresh()->password));
        }
    }

    public function test_plain_admin_gets_403_on_privileged_targets(): void
    {
        foreach ([$this->hrUser, $this->itUser, $this->managerUser, $this->adminUser, $this->superAdminUser] as $target) {
            // Note: $this->adminUser resetting itself is the
            // own-password rule (also 403) - covered separately.
            if ((int) $target->id === (int) $this->adminUser->id) {
                continue;
            }
            $this->actingAs($this->adminUser)
                ->post(route('users.reset-password.update', $target), $this->resetPayload())
                ->assertForbidden();
            $this->assertFalse(Hash::check(self::NEW_PASSWORD, $target->fresh()->password));
        }
    }

    public function test_plain_admin_gets_403_resetting_super_admin(): void
    {
        $this->actingAs($this->adminUser)
            ->post(route('users.reset-password.update', $this->superAdminUser), $this->resetPayload())
            ->assertForbidden();
    }

    public function test_hr_and_employee_and_dm_get_403_on_the_reset_action(): void
    {
        foreach ([$this->hrUser, $this->staffUser, $this->managerUser] as $actor) {
            $this->actingAs($actor)
                ->post(route('users.reset-password.update', $this->staffUser), $this->resetPayload())
                ->assertForbidden();
        }
    }

    public function test_own_password_reset_through_this_action_is_blocked(): void
    {
        $this->actingAs($this->adminUser)
            ->post(route('users.reset-password.update', $this->adminUser), $this->resetPayload())
            ->assertForbidden();
        $this->actingAs($this->superAdminUser)
            ->post(route('users.reset-password.update', $this->superAdminUser), $this->resetPayload())
            ->assertForbidden();
        $this->actingAs($this->itUserGranted)
            ->post(route('users.reset-password.update', $this->itUserGranted), $this->resetPayload())
            ->assertForbidden();
    }

    // -----------------------------------------------------------------
    // Validation + audit
    // -----------------------------------------------------------------

    public function test_validation_rejects_short_and_letters_only_passwords(): void
    {
        $this->actingAs($this->adminUser)
            ->post(route('users.reset-password.update', $this->staffUser), $this->resetPayload('Short1'))
            ->assertSessionHasErrors('password');
        $this->actingAs($this->adminUser)
            ->post(route('users.reset-password.update', $this->staffUser), $this->resetPayload('lettersonlypassword'))
            ->assertSessionHasErrors('password');
        $this->actingAs($this->adminUser)
            ->post(route('users.reset-password.update', $this->staffUser), $this->resetPayload('123456789012'))
            ->assertSessionHasErrors('password');
        $this->actingAs($this->adminUser)
            ->post(route('users.reset-password.update', $this->staffUser), [
                'password' => self::NEW_PASSWORD,
                'password_confirmation' => 'Different123456',
            ])->assertSessionHasErrors('password');

        $this->assertFalse(Hash::check(self::NEW_PASSWORD, $this->staffUser->fresh()->password));
    }

    public function test_reset_is_audit_logged_without_the_password(): void
    {
        $this->actingAs($this->adminUser)
            ->post(route('users.reset-password.update', $this->staffUser), $this->resetPayload())
            ->assertRedirect();

        $entry = AuditLog::where('action', 'user.password_reset')->firstOrFail();
        $this->assertSame($this->adminUser->id, (int) $entry->user_id);
        $this->assertSame((int) $this->staffUser->id, (int) $entry->auditable_id);
        $this->assertSame($this->staffUser->email, $entry->new_values['email']);
        $this->assertSame($this->adminUser->email, $entry->new_values['reset_by']);
        // The password itself must never appear in the audit trail.
        $this->assertStringNotContainsString(self::NEW_PASSWORD, json_encode($entry->old_values).json_encode($entry->new_values));
    }

    public function test_users_list_shows_reset_button_only_for_allowed_targets(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('users.index'))->assertOk();

        // The button links to the reset form per row - it exists
        // for employee rows (allowed) and the page renders.
        $response->assertSee(route('users.reset-password', $this->staffUser));
        // ...but never for an HR row (plain admin may not reset HR).
        $response->assertDontSee(route('users.reset-password', $this->hrUser));
    }

    // -----------------------------------------------------------------
    // The old inline edit-form hole is closed too
    // -----------------------------------------------------------------

    public function test_plain_admin_cannot_reset_hr_password_via_edit_form(): void
    {
        $this->actingAs($this->adminUser)
            ->put(route('users.update', $this->hrUser), [
                'name' => $this->hrUser->name,
                'email' => $this->hrUser->email,
                'employee_id' => $this->hrUser->employee_id,
                'role' => 'hr',
                'new_password' => self::NEW_PASSWORD,
                'new_password_confirmation' => self::NEW_PASSWORD,
                'current_password' => 'password',
            ])->assertSessionHasErrors('new_password');

        $this->assertFalse(Hash::check(self::NEW_PASSWORD, $this->hrUser->fresh()->password));
    }

    public function test_plain_admin_can_still_reset_employee_password_via_edit_form(): void
    {
        $this->actingAs($this->adminUser)
            ->put(route('users.update', $this->staffUser), [
                'name' => $this->staffUser->name,
                'email' => $this->staffUser->email,
                'employee_id' => $this->staffUser->employee_id,
                'role' => 'employee',
                'new_password' => self::NEW_PASSWORD,
                'new_password_confirmation' => self::NEW_PASSWORD,
                'current_password' => 'password',
            ])->assertRedirect(route('users.index'));

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $this->staffUser->fresh()->password));
    }
}
