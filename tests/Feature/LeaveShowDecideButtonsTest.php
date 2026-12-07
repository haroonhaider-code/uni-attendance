<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Leave;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Leave request page (Haroon, 2026-12-07): faisla yahin hota hai -
 * leaves/show par Approve / Reject asal buttons hain, wahi routes
 * aur validation jo leaves/index ke Decide panel mein hain. Apni
 * leave par button kabhi nahi dikhte, decided leave par Decide
 * card banta hi nahi. Ye tests teeno gates check karte hain.
 *
 * Run: php artisan test --filter=LeaveShowDecideButtonsTest
 * (Uses the phpunit.xml SQLite in-memory database; never run against
 * the live database.)
 */
class LeaveShowDecideButtonsTest extends TestCase
{
    use RefreshDatabase;

    protected Department $dept;
    protected Shift $shift;
    protected Employee $staffEmployee;
    protected User $adminUser;
    protected User $hrUser;
    protected User $managerUser;
    protected User $staffUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dept = Department::create(['name' => 'Computing Labs']);
        $this->shift = Shift::create([
            'name' => 'Day Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $adminEmployee = $this->makeEmployee('7001', 'Admin User');
        $managerEmployee = $this->makeEmployee('7010', 'Manager User');
        $hrEmployee = $this->makeEmployee('7011', 'HR User');
        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User');

        $this->adminUser = $this->makeUser('admin@uni.local', $adminEmployee, 'super_admin');
        $this->managerUser = $this->makeUser('head@uni.local', $managerEmployee, 'department_manager');
        $this->hrUser = $this->makeUser('hr@uni.local', $hrEmployee, 'hr');
        $this->staffUser = $this->makeUser('staff@uni.local', $this->staffEmployee, 'employee');
    }

    protected function makeEmployee(string $code, string $name): Employee
    {
        $employee = Employee::create([
            'employee_id' => $code,
            'name' => $name,
            'designation' => 'Assistant',
            'department_id' => $this->dept->id,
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

    protected function makeLeave(string $status = 'pending'): Leave
    {
        // 'status' is NOT mass-assignable (Leave model) - create pending,
        // then set any other status by explicit assignment, same as
        // ManagerFinalLeaveApprovalTest::legacyHeadApproved().
        $leave = Leave::create([
            'employee_id' => $this->staffEmployee->id,
            'type' => 'casual',
            'from_date' => '2026-12-07',
            'to_date' => '2026-12-08',
            'reason' => 'Family function.',
            'half_day' => false,
        ]);
        if ($status !== 'pending') {
            $leave->status = $status;
            $leave->save();
        }

        return $leave->fresh();
    }

    /** Admin ko pending leave par Approve aur Reject buttons dikhte hain. */
    public function test_admin_sees_approve_and_reject_buttons_on_pending_leave(): void
    {
        $leave = $this->makeLeave();

        $response = $this->actingAs($this->adminUser)->get(route('leaves.show', $leave));

        $response->assertOk();
        $response->assertSee('Decide this leave');
        $response->assertSee('>Approve</button>', false);
        $response->assertSee('>Reject</button>', false);
        $response->assertSee(route('leaves.approve', $leave), false);
        $response->assertSee(route('leaves.reject', $leave), false);
    }

    /** Department manager ko apne department ki pending leave par Approve dikhta hai. */
    public function test_manager_sees_approve_button_on_own_department_pending_leave(): void
    {
        $leave = $this->makeLeave();

        $response = $this->actingAs($this->managerUser)->get(route('leaves.show', $leave));

        $response->assertOk();
        $response->assertSee('Decide this leave');
        $response->assertSee('>Approve</button>', false);
        $response->assertSee('>Reject</button>', false);
    }

    /** HR ko head-approved leave par Final Approve aur Reject dikhte hain, Approve nahi. */
    public function test_hr_sees_final_approve_on_head_approved_leave(): void
    {
        $leave = $this->makeLeave('head_approved');
        $leave->head_decided_by = $this->managerUser->id;
        $leave->save();

        $response = $this->actingAs($this->hrUser)->get(route('leaves.show', $leave));

        $response->assertOk();
        $response->assertSee('Decide this leave');
        $response->assertSee('>Final Approve</button>', false);
        $response->assertSee('>Reject</button>', false);
        $response->assertDontSee('>Approve</button>', false);
        $response->assertSee(route('leaves.final-approve', $leave), false);
    }

    /** Owner ko apni pending leave par koi button nahi - sirf note dikhta hai. */
    public function test_owner_sees_no_decide_buttons_on_own_pending_leave(): void
    {
        $leave = $this->makeLeave();

        $response = $this->actingAs($this->staffUser)->get(route('leaves.show', $leave));

        $response->assertOk();
        $response->assertDontSee('>Approve</button>', false);
        $response->assertDontSee('>Reject</button>', false);
        $response->assertDontSee('>Final Approve</button>', false);
        $response->assertSee('Your own request - another approver decides it.');
    }

    /** Decided leave par Decide card banta hi nahi. */
    public function test_decided_leave_shows_no_decide_card(): void
    {
        $leave = $this->makeLeave('approved');

        $response = $this->actingAs($this->adminUser)->get(route('leaves.show', $leave));

        $response->assertOk();
        $response->assertDontSee('Decide this leave');
        $response->assertDontSee('>Approve</button>', false);
        $response->assertDontSee('>Reject</button>', false);
        $response->assertSee('Decided. It can no longer be edited.');
    }

    /** Show page ka Approve button asal mein approve karta hai. */
    public function test_approve_button_from_show_page_approves_leave(): void
    {
        $leave = $this->makeLeave();

        $response = $this->actingAs($this->adminUser)
            ->post(route('leaves.approve', $leave), ['decision_note' => 'OK.']);

        $response->assertRedirect(route('leaves.index'));
        $this->assertSame('approved', $leave->fresh()->status);
    }
}
