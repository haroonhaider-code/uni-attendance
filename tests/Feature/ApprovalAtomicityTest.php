<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M-9 + M-11 + L-12 (2026-12-07, fix/ingestion-auth).
 *
 * WHAT THIS COVERS:
 * - M-9: approveBy() atomic hai (transaction + row lock) - pehle
 *   admin ke approve ke baad doosra admin 'already decided'
 *   pata hai, aur action do dafa execute nahi hota (employee
 *   ek dafa delete hota hai).
 * - M-11: status / approver_id / decided_at / requester_id
 *   mass-assignable NAHI hain - create() se 'approved' likhne
 *   ki koshish ignore hoti hai, row 'pending' rehti hai.
 * - L-12: usi action + target ki doosri pending request nahi
 *   banti - request() wahi pending request wapas deta hai.
 *
 * WHAT THIS DOES NOT COVER: do concurrent HTTP approves ka
 * waqai race (single-threaded SQLite test mein na mumkin) -
 * lock ka code path sequential double-approve se prove hota
 * hai, aur transaction rollback ka bahana executor error se
 * hai (MakerCheckerTest mein covered).
 *
 * Run: php8.4 vendor/bin/phpunit --filter=ApprovalAtomicityTest
 */
class ApprovalAtomicityTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptLabs;
    protected Shift $shift;
    protected User $adminUser;
    protected User $superAdminUser;
    protected User $secondAdminUser;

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
        $secondAdminEmployee = $this->makeEmployee('7008', 'Second Admin User');

        $this->adminUser = $this->makeUser('admin@uni.local', $adminEmployee, 'admin');
        $this->superAdminUser = $this->makeUser('superadmin@uni.local', $superAdminEmployee, 'super_admin');
        $this->secondAdminUser = $this->makeUser('admin2@uni.local', $secondAdminEmployee, 'admin');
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

    /** Disposable employee (koi history / login nahi - deletable). */
    protected function makeDisposableEmployee(): Employee
    {
        return $this->makeEmployee('7099', 'Disposable Employee');
    }

    /** M-9: doosra approve 'already decided' deta hai, action do dafa nahi chalta. */
    public function test_double_approve_is_refused_and_action_runs_once(): void
    {
        $employee = $this->makeDisposableEmployee();

        $request = ApprovalRequest::request(
            'employee.delete',
            $this->adminUser,
            'Delete employee '.$employee->name.' ('.$employee->employee_id.')',
            ['employee_id' => (int) $employee->id],
            Employee::class,
            (int) $employee->id
        );

        $this->assertNull($request->approveBy($this->superAdminUser));
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertDatabaseMissing('employees', ['id' => $employee->id]);
        // executionOutcome is in-memory only (not a DB column), so
        // read it off this instance, not fresh() - fresh() reloads
        // from the DB and the property is gone.
        $this->assertSame('applied', $request->executionOutcome);

        // Doosra admin, dobara approve - pehle wala faisla hi
        // final hai, action dobara nahi chalta.
        $error = $request->approveBy($this->secondAdminUser);
        $this->assertSame('This request was already decided.', $error);
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertSame((int) $this->superAdminUser->id, (int) $request->fresh()->approver_id);
        // Action ek dafa chala: ek hi approval.approved audit.
        $this->assertSame(1, \App\Models\AuditLog::query()->where('action', 'approval.approved')->count());
    }

    /** M-9: HTTP se doosra approve bhi session error deta hai, redirect nahi. */
    public function test_double_approve_over_http_is_rejected(): void
    {
        $employee = $this->makeDisposableEmployee();

        $this->actingAs($this->adminUser)->delete(route('employees.destroy', $employee));
        $request = ApprovalRequest::query()->where('action', 'employee.delete')->firstOrFail();

        $this->actingAs($this->superAdminUser)
            ->post(route('approvals.approve', $request))
            ->assertRedirect(route('approvals.index'));

        $this->actingAs($this->secondAdminUser)
            ->post(route('approvals.approve', $request))
            ->assertSessionHasErrors('approval');

        $this->assertSame('approved', $request->fresh()->status);
    }

    /** M-11: mass-assignment se status 'approved' nahi ban sakta. */
    public function test_status_cannot_be_mass_assigned_to_approved(): void
    {
        $employee = $this->makeDisposableEmployee();

        // fill() sirf $fillable likhta hai - status / approver /
        // decided_at / requester_id ignore hone chahiye.
        $request = new ApprovalRequest();
        $request->fill([
            'action' => 'employee.delete',
            'status' => 'approved',
            'approver_id' => $this->superAdminUser->id,
            'decided_at' => now(),
            'requester_id' => $this->adminUser->id,
            'target_type' => Employee::class,
            'target_id' => (int) $employee->id,
            'description' => 'Mass-assignment attempt',
            'payload' => ['employee_id' => (int) $employee->id],
        ]);

        $this->assertNull($request->getAttribute('status'));
        $this->assertNull($request->getAttribute('approver_id'));
        $this->assertNull($request->getAttribute('decided_at'));
        $this->assertNull($request->getAttribute('requester_id'));

        // Sahi raasta (explicit assignment) se save karo to row
        // DB default 'pending' par banti hai, 'approved' par nahi.
        $request->requester_id = $this->adminUser->id;
        $request->status = 'pending';
        $request->save();

        $this->assertSame('pending', $request->fresh()->status);
        $this->assertNull($request->fresh()->approver_id);
        $this->assertNull($request->fresh()->decided_at);
        $this->assertDatabaseHas('employees', ['id' => $employee->id]);
    }

    /** L-12: usi target ki doosri pending request nahi banti. */
    public function test_duplicate_pending_request_returns_the_existing_one(): void
    {
        $employee = $this->makeDisposableEmployee();

        $first = ApprovalRequest::request(
            'employee.delete',
            $this->adminUser,
            'Delete employee '.$employee->name,
            ['employee_id' => (int) $employee->id],
            Employee::class,
            (int) $employee->id
        );
        $second = ApprovalRequest::request(
            'employee.delete',
            $this->superAdminUser,
            'Delete employee '.$employee->name,
            ['employee_id' => (int) $employee->id],
            Employee::class,
            (int) $employee->id
        );

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, ApprovalRequest::query()->where('action', 'employee.delete')->count());
    }

    /** L-12: alag target ki request alag hai - guard sirf duplicate rokta hai. */
    public function test_different_target_gets_its_own_request(): void
    {
        $first = $this->makeDisposableEmployee();
        $second = $this->makeEmployee('7098', 'Another Disposable');

        ApprovalRequest::request('employee.delete', $this->adminUser, 'Delete '.$first->name, ['employee_id' => (int) $first->id], Employee::class, (int) $first->id);
        ApprovalRequest::request('employee.delete', $this->adminUser, 'Delete '.$second->name, ['employee_id' => (int) $second->id], Employee::class, (int) $second->id);

        $this->assertSame(2, ApprovalRequest::query()->where('action', 'employee.delete')->count());
    }
}
