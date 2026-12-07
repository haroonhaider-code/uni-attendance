<?php

namespace Tests\Feature;

use App\Models\AttendancePunch;
use App\Models\Delegation;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * M-5 (2026-12-07, fix/ingestion-auth): delegated acting Head
 * sees their departments on the Punches list.
 *
 * WHAT THIS COVERS: a plain employee with an active delegation
 * for Security sees Security punches (not just their own code),
 * and asking for another department's employee 403s. Without
 * the delegation they see only their own punch.
 *
 * WHAT THIS DOES NOT COVER: real DM behaviour (unchanged -
 * managedDepartmentId path) and the Daily Report / directory
 * scopes (already covered by their own tests).
 *
 * Run: php8.4 vendor/bin/phpunit --filter=PunchesDelegationScopeTest
 */
class PunchesDelegationScopeTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptLabs;
    protected Department $deptSecurity;
    protected Shift $shift;
    protected Employee $headEmployee;
    protected Employee $guardEmployee;
    protected Employee $labsEmployee;
    protected User $actingHead;
    protected User $superAdminUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->deptLabs = Department::create(['name' => 'Computing Labs']);
        $this->deptSecurity = Department::create(['name' => 'Security']);
        $this->shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $this->headEmployee = $this->makeEmployee('7001', 'Acting Head', $this->deptLabs);
        $this->guardEmployee = $this->makeEmployee('7002', 'Guard Bee', $this->deptSecurity);
        $this->labsEmployee = $this->makeEmployee('7003', 'Labs Staff', $this->deptLabs);

        $this->actingHead = $this->makeUser('acting@uni.local', $this->headEmployee, 'employee');

        $superEmployee = $this->makeEmployee('7007', 'Super Admin', $this->deptLabs);
        $this->superAdminUser = $this->makeUser('superadmin@uni.local', $superEmployee, 'super_admin');

        // One punch per employee, today.
        foreach (['7001', '7002', '7003'] as $code) {
            AttendancePunch::create([
                'employee_id' => $code,
                'punch_time' => now()->subHours(2)->format('Y-m-d H:i:s'),
                'punch_type' => 'in',
                'source' => 'biometric',
            ]);
        }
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

    protected function delegateToSecurity(): Delegation
    {
        return Delegation::grant(
            $this->actingHead,
            $this->deptSecurity,
            Carbon::today()->addDays(5)->toDateString(),
            $this->superAdminUser
        );
    }

    /** Bina delegation ke acting head sirf apni punch dekhta hai. */
    public function test_without_delegation_only_own_punch_is_visible(): void
    {
        // Row ke liye 'ID 7001' dekho - naam ('Acting Head')
        // nav mein bhi hota hai, is liye naam se row prove nahi
        // hoti; punch row mein 'ID <code>' likha hota hai.
        $this->actingAs($this->actingHead)
            ->get(route('punches.index'))
            ->assertOk()
            ->assertSee('ID 7001')
            ->assertDontSee('ID 7002')
            ->assertDontSee('ID 7003')
            ->assertDontSee('Guard Bee')
            ->assertDontSee('Labs Staff');
    }

    /** Delegation ke saath Security ki punches nazar aati hain, Labs ki nahi. */
    public function test_with_delegation_department_punches_are_visible(): void
    {
        $this->delegateToSecurity();

        $this->actingAs($this->actingHead)
            ->get(route('punches.index'))
            ->assertOk()
            ->assertSee('ID 7002')
            ->assertSee('Guard Bee')
            ->assertDontSee('ID 7001')
            ->assertDontSee('ID 7003')
            ->assertDontSee('Labs Staff');
    }

    /** Doosre department ka employee manga to 403. */
    public function test_other_department_employee_filter_is_forbidden(): void
    {
        $this->delegateToSecurity();

        $this->actingAs($this->actingHead)
            ->get(route('punches.index', ['employee_id' => '7003']))
            ->assertForbidden();
    }
}
