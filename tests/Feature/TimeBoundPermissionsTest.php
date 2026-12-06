<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use App\Models\UserPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Time-bound per-user rights (Haroon, 2026-12-06, Phase 3): a
 * per-user grant can carry an expiry date. The gate treats an
 * expired grant as not granted — the right stops working the day
 * after expiry, and the "extra rights" tag stops showing.
 *
 * Conventions copied from RoleRightsTest: RefreshDatabase (phpunit.xml
 * SQLite in-memory), actingAs() per role, makeEmployee() / makeUser()
 * helpers (role is NOT mass-assignable — explicit assignment only).
 */
class TimeBoundPermissionsTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptLabs;
    protected Shift $shift;
    protected Employee $itEmployee;
    protected Employee $staffEmployee;
    protected User $superAdminUser;
    protected User $itUser;
    protected User $staffUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->deptLabs = Department::create(['name' => 'Computing Labs']);
        $this->shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $superAdminEmployee = $this->makeEmployee('7007', 'Super Admin User');
        $this->itEmployee = $this->makeEmployee('7006', 'IT User');
        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User');

        $this->superAdminUser = $this->makeUser('superadmin@uni.local', $superAdminEmployee, 'super_admin');
        $this->itUser = $this->makeUser('it@uni.local', $this->itEmployee, 'it');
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

    public function test_grant_works_before_its_expiry_date(): void
    {
        UserPermission::setGrants($this->itUser->id, 'it', ['view-reports' => true], Carbon::today()->addDays(5)->toDateString());

        $this->actingAs($this->itUser)
            ->get(route('reports.daily'))
            ->assertOk();
    }

    public function test_grant_is_refused_after_its_expiry_date(): void
    {
        UserPermission::setGrants($this->itUser->id, 'it', ['view-reports' => true], Carbon::today()->addDays(3)->toDateString());

        Carbon::setTestNow(Carbon::today()->addDays(4));

        $this->actingAs($this->itUser)
            ->get(route('reports.daily'))
            ->assertForbidden();
    }

    public function test_grant_without_expiry_never_lapses(): void
    {
        UserPermission::setGrants($this->itUser->id, 'it', ['view-reports' => true]);

        Carbon::setTestNow(Carbon::today()->addDays(90));

        $this->actingAs($this->itUser)
            ->get(route('reports.daily'))
            ->assertOk();
    }

    public function test_checklist_save_with_expiry_stores_the_date(): void
    {
        $expiry = Carbon::today()->addDays(7)->toDateString();

        $this->actingAs($this->superAdminUser)
            ->post(route('users.permissions.update', $this->itUser), [
                'permissions' => [
                    'reset-user-passwords' => 0,
                    'view-reports' => 1,
                    'view-department-employees' => 0,
                    'view-leave-balances' => 0,
                ],
                'expires_at' => $expiry,
            ])
            ->assertRedirect();

        // The stored value is a datetime string on SQLite (the
        // `date` cast serialises as Y-m-d H:i:s), so assert the date
        // through the model cast, not the raw stored string.
        $row = UserPermission::query()
            ->where('user_id', $this->itUser->id)
            ->where('permission', 'view-reports')
            ->firstOrFail();
        $this->assertTrue((bool) $row->granted);
        $this->assertSame($expiry, $row->expires_at->toDateString());
        $this->assertTrue(UserPermission::isGranted($this->itUser->id, 'view-reports'));
    }

    public function test_expired_grant_shows_no_extra_rights_tag(): void
    {
        UserPermission::setGrants($this->itUser->id, 'it', ['view-reports' => true], Carbon::today()->addDays(2)->toDateString());

        // While active the tag shows…
        $this->actingAs($this->superAdminUser)
            ->get(route('users.index'))
            ->assertOk()
            ->assertSee('extra rights');

        // …and once the date has passed it is gone.
        Carbon::setTestNow(Carbon::today()->addDays(3));

        $this->actingAs($this->superAdminUser)
            ->get(route('users.index'))
            ->assertOk()
            ->assertDontSee('extra rights');
    }

    public function test_re_saving_without_expiry_clears_the_old_expiry(): void
    {
        UserPermission::setGrants($this->itUser->id, 'it', ['view-reports' => true], Carbon::today()->addDays(2)->toDateString());
        Carbon::setTestNow(Carbon::today()->addDays(3));

        $this->assertFalse(UserPermission::isGranted($this->itUser->id, 'view-reports'));

        $this->actingAs($this->superAdminUser)
            ->post(route('users.permissions.update', $this->itUser), [
                'permissions' => [
                    'reset-user-passwords' => 0,
                    'view-reports' => 1,
                    'view-department-employees' => 0,
                    'view-leave-balances' => 0,
                ],
            ])
            ->assertRedirect();

        $this->assertTrue(UserPermission::isGranted($this->itUser->id, 'view-reports'));
    }
}
