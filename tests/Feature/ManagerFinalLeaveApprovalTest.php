<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\RolePermission;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Manager final leave approval (Haroon, 2026-12-07): the Role Rights
 * toggle "Approve / reject leaves (final)" gives the Department Head
 * the right to FINALLY approve leaves - the leave does NOT go to HR
 * afterwards. The toggle is role-wide (Role Rights page, Department
 * Head role): granting it lets every manager approve finally,
 * revoking it forbids every manager - a single manager cannot be
 * granted or withheld individually (per-user checklist is grants-only
 * by design, and there is no per-user grant for a decision right).
 *
 * Revoking the toggle removes only the decision: the manager still
 * reads their own department's leaves (list + detail), and leaves
 * already decided - approved, or legacy head_approved awaiting HR -
 * are untouched by the flip.
 *
 * Run: php artisan test --filter=ManagerFinalLeaveApprovalTest
 * (Uses the phpunit.xml SQLite in-memory database; never run against
 * the live database.)
 */
class ManagerFinalLeaveApprovalTest extends TestCase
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
            'reason' => 'Test leave',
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

    protected function casualUsed(Employee $employee): float
    {
        return (float) (LeaveBalance::where('employee_id', $employee->id)
            ->where('year', 2026)->where('type', 'casual')->first()?->used ?? 0);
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
    }

    /** (a) Granted: manager approves finally - no HR step follows. */
    public function test_manager_approve_is_final_no_hr_step_follows(): void
    {
        $leave = $this->pendingLeave($this->staffEmployee);

        $response = $this->actingAs($this->managerUser)
            ->post(route('leaves.approve', $leave), ['decision_note' => 'OK from Head.']);

        $response->assertRedirect(route('leaves.index'));
        $this->assertSame('approved', $leave->fresh()->status);
        // 2026-12-07 (Mon) + 2026-12-08 (Tue) = 2 working days.
        $this->assertSame(2.0, $this->casualUsed($this->staffEmployee));
        // Owner told "approved"; HR got nothing - no step follows.
        $this->assertSame('approved', $this->staffUser->fresh()->notifications()->first()?->data['action']);
        $this->assertSame(0, $this->hrUser->fresh()->notifications()->count());
        // HR cannot final-approve it any more: it is already approved.
        $this->actingAs($this->hrUser)
            ->post(route('leaves.final-approve', $leave), ['decision_note' => 'Too late.'])
            ->assertSessionHasErrors('leave');
        $this->assertSame('approved', $leave->fresh()->status);
    }

    /** (b) Revoked: manager cannot decide, but still reads their department's leaves. */
    public function test_revoking_the_toggle_forbids_decisions_but_keeps_the_view(): void
    {
        $leave = $this->pendingLeave($this->staffEmployee);
        $this->saveRoleRights('department_manager', ['approve-leaves' => '0']);

        // Decide: both ways forbidden.
        $this->actingAs($this->managerUser)
            ->post(route('leaves.approve', $leave), ['decision_note' => 'Nope.'])
            ->assertForbidden();
        $this->actingAs($this->managerUser)
            ->post(route('leaves.reject', $leave), ['decision_note' => 'Nope.'])
            ->assertForbidden();
        $this->assertSame('pending', $leave->fresh()->status);

        // View: the list still opens with the colleague's row, the
        // detail page still opens, but no Approve/Reject buttons.
        $list = $this->actingAs($this->managerUser)->get(route('leaves.index'));
        $list->assertOk();
        $list->assertSee('Staff User');
        $list->assertDontSee('Approve</button>');
        $list->assertDontSee('Reject</button>');
        $this->actingAs($this->managerUser)->get(route('leaves.show', $leave))->assertOk();
    }

    /** (c) Revoking does not change leaves already approved. */
    public function test_revoking_the_toggle_does_not_change_already_approved_leaves(): void
    {
        $leave = $this->pendingLeave($this->staffEmployee);
        $this->actingAs($this->managerUser)
            ->post(route('leaves.approve', $leave), ['decision_note' => 'OK from Head.']);
        $this->assertSame('approved', $leave->fresh()->status);
        $this->assertSame(2.0, $this->casualUsed($this->staffEmployee));

        $this->saveRoleRights('department_manager', ['approve-leaves' => '0']);

        $this->assertSame('approved', $leave->fresh()->status);
        $this->assertSame(2.0, $this->casualUsed($this->staffEmployee));
        // And a fresh pending leave can no longer be decided.
        $second = $this->pendingLeave($this->staffEmployee, '2026-12-09', '2026-12-10');
        $this->actingAs($this->managerUser)
            ->post(route('leaves.approve', $second), ['decision_note' => 'Nope.'])
            ->assertForbidden();
    }

    /** (d) Revoking does not strand legacy head-approved leaves: HR can still finalise them. */
    public function test_revoking_the_toggle_does_not_strand_legacy_head_approved_leaves(): void
    {
        $leave = $this->legacyHeadApproved($this->pendingLeave($this->staffEmployee));
        $this->saveRoleRights('department_manager', ['approve-leaves' => '0']);

        $this->assertSame('head_approved', $leave->fresh()->status);

        $response = $this->actingAs($this->hrUser)
            ->post(route('leaves.final-approve', $leave), ['decision_note' => 'Final OK.']);

        $response->assertRedirect(route('leaves.index'));
        $this->assertSame('approved', $leave->fresh()->status);
        $this->assertSame(2.0, $this->casualUsed($this->staffEmployee));
    }

    /** (e) HR keeps direct approval where no manager step applies (department with no Head). */
    public function test_hr_approves_directly_where_no_manager_applies(): void
    {
        $leave = $this->pendingLeave($this->noManagerEmployee);

        $response = $this->actingAs($this->hrUser)
            ->post(route('leaves.approve', $leave), ['decision_note' => 'Approved by HR.']);

        $response->assertRedirect(route('leaves.index'));
        $this->assertSame('approved', $leave->fresh()->status);
        $this->assertSame(2.0, $this->casualUsed($this->noManagerEmployee));
    }
}
