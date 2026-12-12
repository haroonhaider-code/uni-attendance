<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Leave;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * UI live test (2026-12-12): action fail ho to wajah page par
 * dikhni chahiye. Approvals aur leaves/show par controller
 * withErrors bhejta tha lekin page par error summary hi NAHI
 * thi, is liye user ko khamoshi milti thi - na success, na
 * wajah. Ye tests dono jagah wajah ka dikhna check karte hain.
 * Success message ka ek dafa dikhna yahan NAHI check hota,
 * woh layout ka kaam hai.
 *
 * Run: php artisan test --filter=UiActionErrorVisibilityTest
 * (Uses the phpunit.xml SQLite in-memory database; never run
 * against the live database.)
 */
class UiActionErrorVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected Department $dept;

    protected Shift $shift;

    protected User $adminUser;

    protected User $hrUser;

    protected Employee $staffEmployee;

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
        $hrEmployee = $this->makeEmployee('7011', 'HR User');
        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User');
        $this->adminUser = $this->makeUser('admin@uni.local', $adminEmployee, 'super_admin');
        $this->hrUser = $this->makeUser('hr@uni.local', $hrEmployee, 'hr');
    }

    protected function makeEmployee(string $code, string $name): Employee
    {
        $employee = Employee::create([
            'employee_id' => $code,
            'name' => $name,
            'designation' => 'Assistant',
            'department_id' => $this->dept->id,
            'shift_id' => $this->shift->id,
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

    public function test_failed_approval_shows_the_reason_on_the_approvals_page(): void
    {
        // Aisi request jis ka action system pehchanta NAHI - approve
        // fail hoga aur wajah page par dikhni chahiye, khamoshi NAHI.
        $approval = new ApprovalRequest;
        $approval->forceFill([
            'action' => 'unknown_demo_action',
            'target_type' => 'employee',
            'target_id' => $this->staffEmployee->id,
            'description' => 'Demo approval request',
            'status' => 'pending',
            'requester_id' => $this->hrUser->id,
        ])->save();

        $this->actingAs($this->adminUser)
            ->from(route('approvals.index'))
            ->followingRedirects()
            ->post(route('approvals.approve', $approval))
            ->assertOk()
            ->assertSee('Unknown action', false)
            ->assertSee('role="alert"', false);

        $this->assertSame('pending', $approval->fresh()->status);
    }

    public function test_failed_leave_decision_shows_the_reason_on_the_leave_page(): void
    {
        // Pehle se approved leave ko dobara approve karna fail hota
        // hai - wajah leaves/show par dikhni chahiye.
        $leave = new Leave;
        $leave->forceFill([
            'employee_id' => $this->staffEmployee->id,
            'type' => 'casual',
            'from_date' => now()->addDays(2)->toDateString(),
            'to_date' => now()->addDays(3)->toDateString(),
            'reason' => 'Demo family work',
            'status' => 'approved',
        ])->save();

        $this->actingAs($this->adminUser)
            ->from(route('leaves.show', $leave))
            ->followingRedirects()
            ->post(route('leaves.approve', $leave), ['decision_note' => ''])
            ->assertOk()
            ->assertSee('Only a pending leave can be approved.', false)
            ->assertSee('role="alert"', false);

        $this->assertSame('approved', $leave->fresh()->status);
    }
}
