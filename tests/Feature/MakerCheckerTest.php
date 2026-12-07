<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\OvertimeApproval;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Maker-checker (Haroon, 2026-12-06, Phase 3): employee delete,
 * backup restore and overtime approve need a SECOND admin - the
 * action does NOT apply until the second admin approves it in the
 * queue, and the requester can never approve their own request.
 *
 * Covered actions: employee.delete, backup.restore,
 * overtime.approve. NOT covered (no clean hook): encashment
 * mark-paid/mark-unpaid and encashment settings; payroll export
 * is read-only, so there is nothing to approve.
 *
 * Conventions copied from RoleRightsTest: RefreshDatabase (phpunit.xml
 * SQLite in-memory), actingAs() per role, makeEmployee() / makeUser()
 * helpers (role is NOT mass-assignable - explicit assignment only).
 */
class MakerCheckerTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptLabs;
    protected Shift $shift;
    protected Employee $adminEmployee;
    protected Employee $superAdminEmployee;
    protected Employee $staffEmployee;
    protected User $adminUser;
    protected User $superAdminUser;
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

        $this->adminEmployee = $this->makeEmployee('7001', 'Admin User');
        $this->superAdminEmployee = $this->makeEmployee('7007', 'Super Admin User');
        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User');

        $this->adminUser = $this->makeUser('admin@uni.local', $this->adminEmployee, 'admin');
        $this->superAdminUser = $this->makeUser('superadmin@uni.local', $this->superAdminEmployee, 'super_admin');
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

    /** A disposable employee with no history and no login - deletable. */
    protected function makeDisposableEmployee(): Employee
    {
        return $this->makeEmployee('7099', 'Disposable Employee');
    }

    /** A pending OT entry the service CAN approve: 60 min actually stayed after shift end. */
    protected function makeApprovableOvertime(): OvertimeApproval
    {
        AttendancePunch::create([
            'employee_id' => '7002',
            'punch_time' => '2026-12-07 09:00:00',
            'punch_type' => 'in',
            'source' => 'biometric',
        ]);
        AttendancePunch::create([
            'employee_id' => '7002',
            'punch_time' => '2026-12-07 18:00:00',
            'punch_type' => 'out',
            'source' => 'biometric',
        ]);

        $entry = new OvertimeApproval([
            'employee_id' => $this->staffEmployee->id,
            'date' => '2026-12-07',
            'minutes' => 60,
            'note' => 'Test overtime',
        ]);
        $entry->status = 'pending';
        $entry->save();

        return $entry->fresh();
    }

    public function test_delete_request_leaves_the_employee_in_place(): void
    {
        $employee = $this->makeDisposableEmployee();

        $this->actingAs($this->adminUser)
            ->delete(route('employees.destroy', $employee))
            ->assertRedirect(route('approvals.index'));

        $this->assertDatabaseHas('employees', ['id' => $employee->id]);
        $this->assertDatabaseHas('approval_requests', [
            'action' => 'employee.delete',
            'requester_id' => $this->adminUser->id,
            'status' => 'pending',
            'target_id' => $employee->id,
        ]);
    }

    public function test_self_approval_is_blocked(): void
    {
        $employee = $this->makeDisposableEmployee();

        $this->actingAs($this->adminUser)->delete(route('employees.destroy', $employee));

        $request = ApprovalRequest::query()->where('action', 'employee.delete')->firstOrFail();

        $this->actingAs($this->adminUser)
            ->post(route('approvals.approve', $request))
            ->assertSessionHasErrors('approval');

        $this->assertSame('pending', $request->fresh()->status);
        $this->assertDatabaseHas('employees', ['id' => $employee->id]);
    }

    public function test_second_admin_approving_deletes_the_employee_and_audits(): void
    {
        $employee = $this->makeDisposableEmployee();

        $this->actingAs($this->adminUser)->delete(route('employees.destroy', $employee));
        $request = ApprovalRequest::query()->where('action', 'employee.delete')->firstOrFail();

        $this->actingAs($this->superAdminUser)
            ->post(route('approvals.approve', $request))
            ->assertRedirect(route('approvals.index'));

        $this->assertSame('approved', $request->fresh()->status);
        $this->assertDatabaseMissing('employees', ['id' => $employee->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'approval.approved']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'employee.deleted']);
    }

    public function test_rejecting_a_delete_request_leaves_the_employee_in_place(): void
    {
        $employee = $this->makeDisposableEmployee();

        $this->actingAs($this->adminUser)->delete(route('employees.destroy', $employee));
        $request = ApprovalRequest::query()->where('action', 'employee.delete')->firstOrFail();

        $this->actingAs($this->superAdminUser)
            ->post(route('approvals.reject', $request), ['decision_note' => 'Not now.'])
            ->assertRedirect(route('approvals.index'));

        $this->assertSame('rejected', $request->fresh()->status);
        $this->assertDatabaseHas('employees', ['id' => $employee->id]);
    }

    public function test_restore_request_runs_nothing_until_approved(): void
    {
        Storage::disk('backups')->put('test-backup.sql', '-- test backup, never a real restore target');

        $this->actingAs($this->adminUser)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('backups.restore', 'test-backup.sql'))
            ->assertRedirect(route('approvals.index'));

        $this->assertDatabaseHas('approval_requests', [
            'action' => 'backup.restore',
            'requester_id' => $this->adminUser->id,
            'status' => 'pending',
        ]);
        // Nothing was restored: the file is still there, the
        // database still has its employees.
        $this->assertTrue(Storage::disk('backups')->exists('test-backup.sql'));
        $this->assertDatabaseHas('employees', ['employee_id' => '7002']);
    }

    public function test_restore_of_a_missing_file_still_404s_before_any_request(): void
    {
        $this->actingAs($this->adminUser)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('backups.restore', 'missing-backup.sql'))
            ->assertNotFound();

        $this->assertDatabaseMissing('approval_requests', ['action' => 'backup.restore']);
    }

    public function test_overtime_approve_request_keeps_entry_pending_until_second_admin_approves(): void
    {
        $entry = $this->makeApprovableOvertime();

        $this->actingAs($this->adminUser)
            ->post(route('overtime-approvals.approve', $entry))
            ->assertRedirect(route('approvals.index'));

        $this->assertSame('pending', $entry->fresh()->status);
        $request = ApprovalRequest::query()->where('action', 'overtime.approve')->firstOrFail();
        $this->assertSame('pending', $request->status);

        $this->actingAs($this->superAdminUser)
            ->post(route('approvals.approve', $request))
            ->assertRedirect(route('approvals.index'));

        $this->assertSame('approved', $request->fresh()->status);
        $this->assertSame('approved', $entry->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'overtime.approved']);
    }

    public function test_overtime_self_approval_is_blocked(): void
    {
        $entry = $this->makeApprovableOvertime();

        $this->actingAs($this->adminUser)
            ->post(route('overtime-approvals.approve', $entry));

        $request = ApprovalRequest::query()->where('action', 'overtime.approve')->firstOrFail();

        $this->actingAs($this->adminUser)
            ->post(route('approvals.approve', $request))
            ->assertSessionHasErrors('approval');

        $this->assertSame('pending', $request->fresh()->status);
        $this->assertSame('pending', $entry->fresh()->status);
    }

    public function test_non_admin_cannot_open_the_approvals_queue(): void
    {
        $this->actingAs($this->staffUser)
            ->get(route('approvals.index'))
            ->assertForbidden();

        $employee = $this->makeDisposableEmployee();
        $this->actingAs($this->adminUser)->delete(route('employees.destroy', $employee));
        $request = ApprovalRequest::query()->where('action', 'employee.delete')->firstOrFail();

        $this->actingAs($this->staffUser)
            ->post(route('approvals.approve', $request))
            ->assertForbidden();
    }

    // Regression (final test 2026-12-07): approvals index 500 karti
    // thi jab queue mein pending request hoti - view actionLabel()
    // pukarta hai jo model mein tha hi nahi. Khali queue par page
    // 200 deta tha, is liye ye sirf pending request ke saath dikhta
    // hai. Ye test pending request ke saath page kholta hai.
    public function test_approvals_index_renders_with_a_pending_request(): void
    {
        $employee = $this->makeDisposableEmployee();
        $this->actingAs($this->adminUser)->delete(route('employees.destroy', $employee));
        $request = ApprovalRequest::query()->where('action', 'employee.delete')->firstOrFail();

        $this->actingAs($this->superAdminUser)
            ->get(route('approvals.index'))
            ->assertOk()
            ->assertSee('Delete employee')
            ->assertSee($request->description);
    }
}
