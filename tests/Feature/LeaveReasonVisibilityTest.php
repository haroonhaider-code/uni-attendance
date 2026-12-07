<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Leave;
use App\Models\RolePermission;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Leave reason visibility + Decide panel (Haroon, 2026-12-07).
 *
 * Bug: the deciding manager could not see the leave reason on the
 * list page (approved blind) while the detail page showed it
 * unmasked. Fix: the reason is shown to the manager who can decide
 * a pending leave in their department. Layout: the old crammed
 * Approve/Reject forms in the last table column are gone - each
 * decidable row has one compact Decide button that opens a
 * full-width panel row under it (Alpine toggle, same pattern as
 * the department directory accordion).
 *
 * Run: php artisan test --filter=LeaveReasonVisibilityTest
 * (Uses the phpunit.xml SQLite in-memory database; never run against
 * the live database.)
 */
class LeaveReasonVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected Department $dept;
    protected Department $deptNoManager;
    protected Shift $shift;
    protected Employee $staffEmployee;
    protected Employee $noManagerEmployee;
    protected User $superAdminUser;
    protected User $managerUser;
    protected User $hrUser;
    protected User $staffUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dept = Department::create(['name' => 'Computing Labs']);
        $this->deptNoManager = Department::create(['name' => 'Library']);
        $this->shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $adminEmployee = $this->makeEmployee('7001', 'Admin User', $this->dept);
        $managerEmployee = $this->makeEmployee('7010', 'Manager User', $this->dept);
        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User', $this->dept);
        $this->noManagerEmployee = $this->makeEmployee('7003', 'No Manager Staff', $this->deptNoManager);
        $hrEmployee = $this->makeEmployee('7011', 'HR User', $this->dept);

        $this->superAdminUser = $this->makeUser('superadmin@uni.local', $adminEmployee, 'super_admin');
        $this->managerUser = $this->makeUser('dept-head@uni.local', $managerEmployee, 'department_manager');
        $this->hrUser = $this->makeUser('hr-main@uni.local', $hrEmployee, 'hr');
        $this->staffUser = $this->makeUser('staff@uni.local', $this->staffEmployee, 'employee');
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
        // Role is not mass-assignable - explicit assignment only.
        $user->role = $role;
        $user->save();

        return $user->fresh();
    }

    protected function pendingLeave(Employee $employee, string $from = '2026-12-07', string $to = '2026-12-08'): Leave
    {
        return Leave::create([
            'employee_id' => $employee->id,
            'type' => 'casual',
            'from_date' => $from,
            'to_date' => $to,
            'reason' => 'Family wedding in Lahore',
            'status' => 'pending',
            'half_day' => false,
        ]);
    }

    /** A head_approved leave as the old two-step design left it. */
    protected function legacyHeadApproved(Leave $leave): Leave
    {
        $leave->status = 'head_approved';
        $leave->head_decided_by = $this->managerUser->id;
        $leave->head_decided_at = now();
        $leave->save();

        return $leave->fresh();
    }

    /** Full grant set for a role: defaults, with $overrides applied. */
    protected function roleGrants(string $role, array $overrides = []): array
    {
        $grants = [];
        foreach (RolePermission::toggleDefinitions($role) as $key => $meta) {
            $grants[$key] = ($meta['default'] ?? false) ? '1' : '0';
        }

        return array_merge($grants, $overrides);
    }

    /** Save Role Rights as super_admin, exactly like the page does. */
    protected function saveRoleRights(string $role, array $overrides = []): void
    {
        $this->actingAs($this->superAdminUser)
            ->put(route('role-rights.update', ['role' => $role]), [
                'role' => $role,
                'permissions' => $this->roleGrants($role, $overrides),
            ])->assertRedirect();
        RolePermission::forgetCache();
    }

    /** The deciding manager sees the reason on a decidable pending
     * leave, plus the Decide button and its panel forms. */
    public function test_manager_sees_reason_and_decide_panel_on_decidable_pending_leave(): void
    {
        $leave = $this->pendingLeave($this->staffEmployee);

        $response = $this->actingAs($this->managerUser)->get(route('leaves.index'));
        $response->assertOk();
        $response->assertSee('Family wedding in Lahore');
        $response->assertDontSee('[hidden');
        $response->assertSee('Decide');
        $response->assertSee(route('leaves.approve', $leave));
        $response->assertSee(route('leaves.reject', $leave));
    }

    /** Toggle OFF: the reason stays hidden and the Decide panel is
     * gone - the manager still reads the row, but cannot decide. */
    public function test_manager_reason_hidden_and_no_decide_panel_when_toggle_off(): void
    {
        $leave = $this->pendingLeave($this->staffEmployee);
        $this->saveRoleRights('department_manager', ['approve-leaves' => '0']);

        $response = $this->actingAs($this->managerUser)->get(route('leaves.index'));
        $response->assertOk();
        $response->assertSee('Staff User');
        $response->assertDontSee('Family wedding in Lahore');
        $response->assertSee('[hidden');
        $response->assertDontSee(route('leaves.approve', $leave));
        $response->assertDontSee(route('leaves.reject', $leave));
        $response->assertDontSee('Approve</button>');
        $response->assertDontSee('Reject</button>');
    }

    /** Another department's leave is not even listed, so its reason
     * cannot leak to this manager. */
    public function test_manager_reason_hidden_for_other_department(): void
    {
        $this->pendingLeave($this->noManagerEmployee);

        $response = $this->actingAs($this->managerUser)->get(route('leaves.index'));
        $response->assertOk();
        $response->assertDontSee('No Manager Staff');
        $response->assertDontSee('Family wedding in Lahore');
    }

    /** Decided leaves stay hidden to the manager, and no Decide
     * button is offered on them. */
    public function test_manager_reason_hidden_for_decided_leaves(): void
    {
        $approved = $this->pendingLeave($this->staffEmployee);
        $this->actingAs($this->managerUser)
            ->post(route('leaves.approve', $approved), ['decision_note' => 'OK.']);
        $this->assertSame('approved', $approved->fresh()->status);

        $this->legacyHeadApproved($this->pendingLeave($this->staffEmployee, '2026-12-09', '2026-12-10'));

        $response = $this->actingAs($this->managerUser)->get(route('leaves.index'));
        $response->assertOk();
        $response->assertDontSee('Family wedding in Lahore');
        $response->assertSee('[hidden');
        $response->assertDontSee(route('leaves.approve', $approved));
    }

    /** Admin, HR and the leave owner see the reason exactly as
     * before - this change adds the deciding manager, nothing else. */
    public function test_admin_hr_owner_reason_unchanged(): void
    {
        $this->pendingLeave($this->staffEmployee);

        $this->actingAs($this->superAdminUser)->get(route('leaves.index'))
            ->assertOk()->assertSee('Family wedding in Lahore');
        $this->actingAs($this->hrUser)->get(route('leaves.index'))
            ->assertOk()->assertSee('Family wedding in Lahore');
        $this->actingAs($this->staffUser)->get(route('leaves.index'))
            ->assertOk()->assertSee('Family wedding in Lahore');
    }

    /** ?decide= opens that row's panel; the detail page decides in
     * place (Haroon, 2026-12-07: Approve / Reject buttons on the
     * leave page itself, no link back to the list). A leave the
     * manager cannot decide never opens. */
    public function test_decide_param_opens_panel_for_decidable_leave_only(): void
    {
        $leave = $this->pendingLeave($this->staffEmployee);
        $other = $this->pendingLeave($this->noManagerEmployee);

        $response = $this->actingAs($this->managerUser)
            ->get(route('leaves.index', ['decide' => $leave->id]));
        $response->assertOk();
        $response->assertSee('open: true');

        $response = $this->actingAs($this->managerUser)
            ->get(route('leaves.index', ['decide' => $other->id]));
        $response->assertOk();
        $response->assertDontSee('open: true');

        $show = $this->actingAs($this->managerUser)->get(route('leaves.show', $leave));
        $show->assertOk();
        $show->assertSee('Decide this leave');
        $show->assertSee('>Approve</button>', false);
        $show->assertSee(route('leaves.approve', $leave), false);
    }

    /** HR sees the Final Approve panel on a legacy head_approved
     * leave; the manager never does. */
    public function test_hr_sees_final_approve_panel_on_head_approved_leave(): void
    {
        $leave = $this->legacyHeadApproved($this->pendingLeave($this->staffEmployee));

        $response = $this->actingAs($this->hrUser)->get(route('leaves.index'));
        $response->assertOk();
        $response->assertSee('Final Approve');
        $response->assertSee(route('leaves.final-approve', $leave));

        $response = $this->actingAs($this->managerUser)->get(route('leaves.index'));
        $response->assertOk();
        $response->assertDontSee(route('leaves.final-approve', $leave));
    }
}
