<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Device;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Security audit Q5 (Group C, 2026-12-08) - audit log mein
 * credential material nahi jana chahiye.
 *
 * - Device delete: comm_key_hash audit ke old_values mein nahi.
 * - User create / update / delete: two_factor_secret aur
 *   two_factor_recovery_codes (encrypted ciphertext bhi credential
 *   material hai) audit ke old/new values mein nahi.
 *
 * Run: php8.4 vendor/bin/phpunit --filter=SecurityGroupCAuditRedactionTest
 */
class SecurityGroupCAuditRedactionTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptLabs;
    protected Shift $shift;
    protected User $adminUser;
    protected User $superAdminUser;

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

        $this->adminUser = $this->makeUser('admin@uni.local', $adminEmployee, 'admin');
        $this->superAdminUser = $this->makeUser('superadmin@uni.local', $superAdminEmployee, 'super_admin');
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

    /** 2FA wala user banao (secret + recovery codes + confirmed). */
    protected function makeTwoFactorUser(string $email, Employee $employee): User
    {
        $user = $this->makeUser($email, $employee, 'employee');
        $user->two_factor_secret = 'JBSWY3DPEHPK3PXP';
        $user->two_factor_recovery_codes = ['aaa-bbb', 'ccc-ddd'];
        $user->two_factor_confirmed_at = now();
        $user->save();

        return $user->fresh();
    }

    /** Device delete ke audit mein comm_key_hash nahi hota. */
    public function test_device_delete_audit_has_no_comm_key_hash(): void
    {
        $this->actingAs($this->adminUser)
            ->post(route('devices.store'), [
                'name' => 'K40 Pro Test',
                'brand' => 'ZKTeco',
                'model' => 'K40 Pro',
                'serial' => 'K40TEST001',
                'connection_type' => 'csv_usb',
                'comm_key' => 'test-key-123',
            ])->assertRedirect(route('devices.index'));

        $device = Device::where('serial', 'K40TEST001')->firstOrFail();
        $this->assertNotNull($device->comm_key_hash);

        $this->actingAs($this->adminUser)
            ->delete(route('devices.destroy', $device))
            ->assertRedirect(route('devices.index'));

        $log = AuditLog::where('action', 'device.deleted')->firstOrFail();
        $this->assertArrayNotHasKey('comm_key_hash', $log->old_values ?? []);
    }

    /** User create ke audit mein 2FA secret / recovery codes nahi hote. */
    public function test_user_create_audit_has_no_two_factor_material(): void
    {
        $this->actingAs($this->adminUser)
            ->post(route('users.store'), [
                'name' => 'Fresh User',
                'email' => 'fresh@uni.local',
                'password' => 'CreatePass123',
                'password_confirmation' => 'CreatePass123',
                'employee_id' => null,
                'role' => 'employee',
            ])->assertRedirect(route('users.index'));

        $log = AuditLog::where('action', 'user.created')->firstOrFail();
        $this->assertArrayNotHasKey('two_factor_secret', $log->new_values ?? []);
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $log->new_values ?? []);
    }

    /** User update ke audit mein 2FA secret / recovery codes nahi hote. */
    public function test_user_update_audit_has_no_two_factor_material(): void
    {
        $employee = $this->makeEmployee('7010', 'Two Factor User');
        $user = $this->makeTwoFactorUser('twofa@uni.local', $employee);

        $this->actingAs($this->superAdminUser)
            ->put(route('users.update', $user), [
                'name' => 'Two Factor User',
                'email' => 'twofa@uni.local',
                'employee_id' => $employee->id,
                'role' => 'hr',
            ])->assertRedirect(route('users.index'));

        $log = AuditLog::where('action', 'user.updated')->firstOrFail();
        $this->assertArrayNotHasKey('two_factor_secret', $log->old_values ?? []);
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $log->old_values ?? []);
        $this->assertArrayNotHasKey('two_factor_secret', $log->new_values ?? []);
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $log->new_values ?? []);
    }

    /** User delete ke audit mein bhi 2FA secret / recovery codes nahi hote. */
    public function test_user_delete_audit_has_no_two_factor_material(): void
    {
        $employee = $this->makeEmployee('7011', 'Delete Me User');
        $user = $this->makeTwoFactorUser('deleteme@uni.local', $employee);

        $this->actingAs($this->superAdminUser)
            ->delete(route('users.destroy', $user))
            ->assertRedirect(route('users.index'));

        $log = AuditLog::where('action', 'user.deleted')->firstOrFail();
        $this->assertArrayNotHasKey('two_factor_secret', $log->old_values ?? []);
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $log->old_values ?? []);
    }
}
