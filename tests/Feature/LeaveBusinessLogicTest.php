<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\LeaveEncashmentSetting;
use App\Services\LeaveEncashmentCalculator;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Feature tests for the core leave / admin / report business logic
 * (Technical P1-9 fix, 2026-12-03). These are the first automated tests
 * for app logic — tests/ previously held only the stock Breeze tests.
 *
 * Run: php artisan test --filter=LeaveBusinessLogicTest
 * (Uses the phpunit.xml SQLite in-memory database; never run against
 * the live database.)
 */
class LeaveBusinessLogicTest extends TestCase
{
    use RefreshDatabase;

    protected Department $dept;
    protected Shift $shift;
    protected Employee $adminEmployee;
    protected Employee $staffEmployee;
    protected User $adminUser;
    protected User $staffUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dept = Department::create(['name' => 'Computing Labs']);
        $this->shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $this->adminEmployee = $this->makeEmployee('7001', 'Admin User');
        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User');

        $this->adminUser = $this->makeUser('admin@uni.local', $this->adminEmployee, 'super_admin');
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
        // Role is not mass-assignable — explicit assignment only.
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

    /** Approving a pending leave consumes the balance (once) and sets the decision. */
    public function test_approve_consumes_balance_once(): void
    {
        $leave = $this->pendingLeave($this->staffEmployee);

        $response = $this->actingAs($this->adminUser)
            ->post(route('leaves.approve', $leave), ['decision_note' => 'Approved for test.']);

        $response->assertRedirect(route('leaves.index'));
        $this->assertSame('approved', $leave->fresh()->status);
        // 2026-12-07 (Mon) + 2026-12-08 (Tue) = 2 working days.
        $this->assertSame(2.0, (float) LeaveBalance::where('employee_id', $this->staffEmployee->id)
            ->where('year', 2026)->where('type', 'casual')->first()->used);
        // The owner got an in-app notification (database channel, no email).
        $this->assertSame(1, $this->staffUser->fresh()->notifications()->count());
        $this->assertSame('approved', $this->staffUser->fresh()->notifications()->first()->data['action']);
    }

    /** Nobody approves their own leave — not even a super_admin. */
    public function test_self_approval_is_forbidden(): void
    {
        $ownLeave = $this->pendingLeave($this->adminEmployee);

        $response = $this->actingAs($this->adminUser)
            ->post(route('leaves.approve', $ownLeave), ['decision_note' => 'Self approve.']);

        $response->assertForbidden();
        $this->assertSame('pending', $ownLeave->fresh()->status);
    }

    /** The last super_admin login cannot be deleted. */
    public function test_last_super_admin_cannot_be_deleted(): void
    {
        $secondAdmin = $this->makeUser('second@uni.local', $this->makeEmployee('7003', 'Second Admin'), 'admin');

        $response = $this->actingAs($secondAdmin)
            ->delete(route('users.destroy', $this->adminUser));

        $response->assertRedirect();
        $response->assertSessionHasErrors('user');
        $this->assertDatabaseHas('users', ['id' => $this->adminUser->id]);
    }

    /** A bad ?month= on the monthly report redirects with an error, never a 500. */
    public function test_monthly_report_rejects_bad_month(): void
    {
        $response = $this->actingAs($this->adminUser)
            ->get(route('reports.monthly', ['month' => 'not-a-month']));

        $response->assertRedirect();
        $response->assertSessionHasErrors('month');
    }

    /** HR cannot delete another employee's pending leave (only owner or admin can). */
    public function test_hr_cannot_delete_another_employees_pending_leave(): void
    {
        $hrEmployee = $this->makeEmployee('7004', 'HR User');
        $hrUser = $this->makeUser('hr@uni.local', $hrEmployee, 'hr');
        $leave = $this->pendingLeave($this->staffEmployee);

        $response = $this->actingAs($hrUser)->delete(route('leaves.destroy', $leave));

        $response->assertForbidden();
        $this->assertDatabaseHas('leaves', ['id' => $leave->id]);
    }

    /** The owner CAN delete their own pending leave; an admin can delete any pending leave. */
    public function test_owner_can_delete_own_pending_leave(): void
    {
        $leave = $this->pendingLeave($this->staffEmployee);

        $response = $this->actingAs($this->staffUser)->delete(route('leaves.destroy', $leave));

        $response->assertRedirect(route('leaves.index'));
        $this->assertDatabaseMissing('leaves', ['id' => $leave->id]);
    }

    /** Entitled days cannot be lowered below days already used. */
    public function test_entitled_cannot_drop_below_used(): void
    {
        $balance = LeaveBalance::ensureFor($this->staffEmployee->id, 'casual', 2026);
        $balance->update(['used' => 10]);

        $response = $this->actingAs($this->adminUser)
            ->patch(route('leave-balances.update', $balance), ['entitled' => 5]);

        $response->assertSessionHasErrors('entitled');
        $this->assertSame(15.0, (float) $balance->fresh()->entitled);
    }

    /** A manual punch in the future is refused. */
    public function test_manual_punch_in_future_is_refused(): void
    {
        $response = $this->actingAs($this->adminUser)->post(route('punches.store'), [
            'employee_id' => $this->staffEmployee->employee_id,
            'punch_time' => now()->addDay()->format('Y-m-d H:i:s'),
            'punch_type' => 'in',
        ]);

        $response->assertSessionHasErrors('punch_time');
        $this->assertDatabaseCount('attendance_punches', 0);
    }

    /** Year-end rule: earned carries max 5, casual lapses (LeaveBalance::rolloverYear). */
    public function test_year_end_rollover_carries_earned_up_to_five_only(): void
    {
        $casual = LeaveBalance::ensureFor($this->staffEmployee->id, 'casual', 2026);
        $casual->update(['entitled' => 15, 'used' => 5]); // 10 unused -> lapses
        $earned = LeaveBalance::ensureFor($this->staffEmployee->id, 'earned', 2026);
        $earned->update(['entitled' => 10, 'used' => 2]); // 8 unused -> carry 5

        $summary = LeaveBalance::rolloverYear(2026, 2027);

        $this->assertSame(5.0, (float) $summary['earned_carried']);
        // Live-test correction (2026-12-04): the old expectation said
        // 2027 casual entitled = 10.0 — that was the TEST's own error,
        // not the code's. The locked year-end rule (LeaveBalance
        // YEAR-END LEAVE RULE, DEFAULT_ENTITLEMENT casual = 15) is:
        // unused casual LAPSES, so 2027 casual is the fresh default
        // 15 — not the 10 unused days (those are gone) and not 15
        // minus the 5 used days (using leave must never shrink next
        // year's entitlement). Earned is 10 (default) + 5 (carry) = 15.
        $this->assertSame(15.0, (float) LeaveBalance::where('employee_id', $this->staffEmployee->id)
            ->where('year', 2027)->where('type', 'casual')->first()->entitled);
        $this->assertSame(15.0, (float) LeaveBalance::where('employee_id', $this->staffEmployee->id)
            ->where('year', 2027)->where('type', 'earned')->first()->entitled);
    }

    // -----------------------------------------------------------------
    // Round 4 fix tests (written only — NOT executed here, static work).
    // Run: php artisan test --filter=LeaveBusinessLogicTest
    // -----------------------------------------------------------------

    /** P1-A: a mid-month leave counts exactly its working days in the December report, not through month-end. */
    public function test_monthly_report_clips_mid_month_leave_to_its_own_days(): void
    {
        $leave = $this->pendingLeave($this->staffEmployee, '2026-12-07', '2026-12-09'); // Mon-Wed = 3 working days
        $this->actingAs($this->adminUser)->post(route('leaves.approve', $leave), ['decision_note' => 'Approved.']);
        $this->assertSame('approved', $leave->fresh()->status);

        $response = $this->actingAs($this->adminUser)->get(route('reports.monthly', ['month' => '2026-12']));
        $response->assertOk();
        $rows = $response->original->getData()['rows'];
        $row = collect($rows)->firstWhere('employee_id', $this->staffEmployee->employee_id);
        $this->assertNotNull($row);
        $this->assertSame(3.0, (float) $row['leave_casual']);
    }

    /** P1-A: a leave crossing into December counts only its December working days in the December report. */
    public function test_monthly_report_clips_cross_month_leave_to_december_only(): void
    {
        $leave = $this->pendingLeave($this->staffEmployee, '2026-11-30', '2026-12-02'); // Nov 30 (Mon) + Dec 1-2 (Tue-Wed)
        $this->actingAs($this->adminUser)->post(route('leaves.approve', $leave), ['decision_note' => 'Approved.']);
        $this->assertSame('approved', $leave->fresh()->status);

        $response = $this->actingAs($this->adminUser)->get(route('reports.monthly', ['month' => '2026-12']));
        $response->assertOk();
        $rows = $response->original->getData()['rows'];
        $row = collect($rows)->firstWhere('employee_id', $this->staffEmployee->employee_id);
        $this->assertNotNull($row);
        $this->assertSame(2.0, (float) $row['leave_casual']);
    }

    /** Item 1: a Dec 30 -> Jan 2 approved leave charges only its December days to the current year on the apply form. */
    public function test_taken_by_type_splits_cross_year_leave(): void
    {
        $leave = $this->pendingLeave($this->staffEmployee, '2026-12-30', '2027-01-02'); // Dec 30-31 = 2 days in 2026, Jan 1 = 1 in 2027
        $this->actingAs($this->adminUser)->post(route('leaves.approve', $leave), ['decision_note' => 'Approved.']);
        $this->assertSame('approved', $leave->fresh()->status);

        $response = $this->actingAs($this->adminUser)->get(route('leaves.create', ['employee_id' => $this->staffEmployee->id]));
        $response->assertOk();
        $taken = $response->original->getData()['takenByType'];
        $this->assertSame(2.0, (float) $taken['casual']);
    }

    /** P1-B (concurrency-shaped): approving the same leave twice consumes its days only once. */
    public function test_double_approve_consumes_balance_only_once(): void
    {
        $leave = $this->pendingLeave($this->staffEmployee);
        $this->actingAs($this->adminUser)->post(route('leaves.approve', $leave), ['decision_note' => 'Approved.']);
        $this->assertSame(2.0, (float) LeaveBalance::where('employee_id', $this->staffEmployee->id)->where('year', 2026)->where('type', 'casual')->first()->used);

        $response = $this->actingAs($this->adminUser)->post(route('leaves.approve', $leave), ['decision_note' => 'Again.']);
        $response->assertSessionHasErrors('leave');
        $this->assertSame('approved', $leave->fresh()->status);
        $this->assertSame(2.0, (float) LeaveBalance::where('employee_id', $this->staffEmployee->id)->where('year', 2026)->where('type', 'casual')->first()->used);
    }

    /** P1-B (concurrency-shaped): cancelling the same approved leave twice releases its days only once. */
    public function test_double_cancel_releases_balance_only_once(): void
    {
        $leave = $this->pendingLeave($this->staffEmployee);
        $this->actingAs($this->adminUser)->post(route('leaves.approve', $leave), ['decision_note' => 'Approved.']);
        $this->assertSame(2.0, (float) LeaveBalance::where('employee_id', $this->staffEmployee->id)->where('year', 2026)->where('type', 'casual')->first()->used);

        $response = $this->actingAs($this->adminUser)->post(route('leaves.cancel', $leave), ['decision_note' => 'Cancelled.']);
        $response->assertRedirect(route('leaves.index'));
        $this->assertSame(0.0, (float) LeaveBalance::where('employee_id', $this->staffEmployee->id)->where('year', 2026)->where('type', 'casual')->first()->used);

        $response = $this->actingAs($this->adminUser)->post(route('leaves.cancel', $leave), ['decision_note' => 'Again.']);
        $response->assertSessionHasErrors('leave');
        $this->assertSame(0.0, (float) LeaveBalance::where('employee_id', $this->staffEmployee->id)->where('year', 2026)->where('type', 'casual')->first()->used);
    }

    /** Item 5: HR can file a leave on behalf of another employee, and the filing is audit-logged with the filer. */
    public function test_hr_can_file_leave_on_behalf_of_another_employee(): void
    {
        $hrEmployee = $this->makeEmployee('7004', 'HR User');
        $hrUser = $this->makeUser('hr@uni.local', $hrEmployee, 'hr');

        $response = $this->actingAs($hrUser)->post(route('leaves.store'), [
            'employee_id' => $this->staffEmployee->id,
            'type' => 'casual',
            'from_date' => '2026-12-07',
            'to_date' => '2026-12-08',
            'reason' => 'Filed by HR for staff.',
        ]);

        $response->assertRedirect(route('leaves.index'));
        $leave = Leave::where('employee_id', $this->staffEmployee->id)->where('status', 'pending')->first();
        $this->assertNotNull($leave);
        $this->assertDatabaseHas('audit_logs', ['action' => 'leave.created', 'auditable_id' => $leave->id]);
        $log = \App\Models\AuditLog::where('action', 'leave.created')->where('auditable_id', $leave->id)->first();
        $this->assertSame($hrUser->id, (int) ($log->new_values['filed_on_behalf_by_user_id'] ?? 0));
    }

    /** RBAC: a department manager sees only their own department's leaves, and cannot open the payroll report. */
    public function test_department_manager_scoping(): void
    {
        $otherDept = Department::create(['name' => 'Other Dept']);
        $managerEmployee = $this->makeEmployee('7005', 'Manager User');
        $managerEmployee->department_id = $otherDept->id;
        $managerEmployee->save();
        $managerUser = $this->makeUser('manager@uni.local', $managerEmployee, 'department_manager');
        $leave = $this->pendingLeave($this->staffEmployee); // staff is in Computing Labs, not Other Dept

        $response = $this->actingAs($managerUser)->get(route('leaves.index'));
        $response->assertOk();
        $leaves = $response->original->getData()['leaves'];
        $this->assertFalse($leaves->contains('id', $leave->id));

        $response = $this->actingAs($managerUser)->get(route('reports.monthly', ['month' => '2026-12']));
        $response->assertForbidden();
    }

    /** Item 8 / P2-23: one backup run leaves exactly ONE backup.completed audit entry (audit-once). */
    public function test_backup_run_logs_audit_exactly_once(): void
    {
        $exitCode = \Illuminate\Support\Facades\Artisan::call('backup:database');
        $this->assertSame(0, $exitCode);
        $this->assertSame(1, \App\Models\AuditLog::where('action', 'backup.completed')->count());
        // Clean up the backup file this test run created (is test ka
        // apna backup folder - glob 'backup-*' hai, taake .enc file
        // bhi saaf ho; purana glob sirf .sqlite pakadta tha aur .enc
        // peeche reh jati thi, jo agle runs mein accumulate hoti thi).
        foreach (glob($this->backupDir().DIRECTORY_SEPARATOR.'backup-*') as $file) {
            @unlink($file);
        }
    }

    // -----------------------------------------------------------------
    // Round 7 fix tests (written only — NOT executed here, static work).
    // Run: php artisan test --filter=LeaveBusinessLogicTest
    // -----------------------------------------------------------------

    /** Round 7 F-1 (concurrency-shaped): approving a second overlapping pending leave fails once the first is approved. */
    public function test_second_overlapping_leave_cannot_be_approved_after_first(): void
    {
        $first = $this->pendingLeave($this->staffEmployee, '2026-12-07', '2026-12-08');
        $second = $this->pendingLeave($this->staffEmployee, '2026-12-08', '2026-12-09'); // overlaps on 2026-12-08
        $this->actingAs($this->adminUser)->post(route('leaves.approve', $first), ['decision_note' => 'Approved.']);
        $this->assertSame('approved', $first->fresh()->status);

        $response = $this->actingAs($this->adminUser)->post(route('leaves.approve', $second), ['decision_note' => 'Approved.']);
        $response->assertSessionHasErrors('leave');
        $this->assertSame('pending', $second->fresh()->status);
    }

    /** Round 7 F-2: re-filing a correction is still blocked after an APPROVED correction covers that date. */
    public function test_correction_refile_blocked_after_approved_correction(): void
    {
        $approved = \App\Models\PunchCorrectionRequest::create([
            'employee_id' => $this->staffEmployee->id,
            'date' => '2026-12-03',
            'claimed_in' => '09:00',
            'claimed_out' => null,
            'reason' => 'Missed punch.',
        ]);
        $approved->status = 'approved';
        $approved->save();

        $response = $this->actingAs($this->staffUser)->post(route('punch-corrections.store'), [
            'employee_id' => $this->staffEmployee->id,
            'date' => '2026-12-03',
            'claimed_in' => '09:05',
            'reason' => 'Re-file attempt.',
        ]);
        $response->assertSessionHasErrors('date');
        $this->assertSame(1, \App\Models\PunchCorrectionRequest::where('employee_id', $this->staffEmployee->id)->where('date', '2026-12-03')->count());
    }

    /** Round 7 R-1: a department manager gets 403 for ?employee_id= of another department's employee, but may load their own department's. */
    public function test_department_manager_cannot_load_other_department_employee_on_apply_form(): void
    {
        $otherDept = Department::create(['name' => 'Other Dept']);
        $managerEmployee = $this->makeEmployee('7005', 'Manager User');
        $managerEmployee->department_id = $otherDept->id;
        $managerEmployee->save();
        $managerUser = $this->makeUser('manager@uni.local', $managerEmployee, 'department_manager');

        $response = $this->actingAs($managerUser)->get(route('leaves.create', ['employee_id' => $this->staffEmployee->id]));
        $response->assertForbidden();

        $response = $this->actingAs($managerUser)->get(route('leaves.create', ['employee_id' => $managerEmployee->id]));
        $response->assertOk();
    }

    /** Round 7 R-2: a login linked to an employee record cannot delete itself; the refusal is audit-logged. */
    public function test_linked_employee_cannot_delete_own_login(): void
    {
        $this->staffUser->forceFill(['password' => \Illuminate\Support\Facades\Hash::make('password')])->save();

        $response = $this->actingAs($this->staffUser)
            ->delete(route('profile.destroy'), ['password' => 'password']);
        $response->assertSessionHasErrors('password', null, 'userDeletion');
        $this->assertDatabaseHas('users', ['id' => $this->staffUser->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'profile.delete_refused']);
    }

    /** Round 7 R-2: a login with NO linked employee record can still delete its own login. */
    public function test_unlinked_user_can_still_delete_own_login(): void
    {
        $plainUser = User::factory()->create([
            'employee_id' => null,
            'password' => \Illuminate\Support\Facades\Hash::make('password'),
        ]);

        $response = $this->actingAs($plainUser)
            ->delete(route('profile.destroy'), ['password' => 'password']);
        $response->assertRedirect('/');
        $this->assertDatabaseMissing('users', ['id' => $plainUser->id]);
    }

    /** Master Report 7 (Team 2 P0-1 / Technical P0-1): approve() via HTTP
     * actually persists the decision — the old update() silently dropped
     * status/decided_* (not mass-assignable), so the row stayed pending
     * while the UI flashed "approved", and the live re-file count was 0. */
    public function test_correction_approve_persists_decision_and_creates_punch(): void
    {
        $this->actingAs($this->staffUser)->post(route('punch-corrections.store'), [
            'employee_id' => $this->staffEmployee->id,
            'date' => '2026-12-03',
            'claimed_in' => '09:00',
            'reason' => 'Missed punch.',
        ]);
        $correction = \App\Models\PunchCorrectionRequest::where('employee_id', $this->staffEmployee->id)->where('date', '2026-12-03')->firstOrFail();

        $response = $this->actingAs($this->adminUser)->post(route('punch-corrections.approve', $correction), ['decision_note' => 'OK.']);

        $response->assertRedirect();
        $fresh = $correction->fresh();
        $this->assertSame('approved', $fresh->status);
        $this->assertSame($this->adminUser->id, $fresh->decided_by);
        $this->assertNotNull($fresh->decided_at);
        $this->assertSame('OK.', $fresh->decision_note);
        $this->assertDatabaseHas('attendance_punches', [
            'employee_id' => $this->staffEmployee->employee_id,
            'punch_time' => '2026-12-03 09:00:00',
            'punch_type' => 'in',
        ]);
    }

    /** Master Report 7 (Team 2 P0-1): reject() via HTTP persists the
     * decision too — and a rejected correction frees the date for
     * re-filing (the live index + live() scope only cover
     * pending/approved). */
    public function test_correction_reject_persists_decision_and_allows_refile(): void
    {
        $this->actingAs($this->staffUser)->post(route('punch-corrections.store'), [
            'employee_id' => $this->staffEmployee->id,
            'date' => '2026-12-03',
            'claimed_in' => '09:00',
            'reason' => 'Missed punch.',
        ]);
        $correction = \App\Models\PunchCorrectionRequest::where('employee_id', $this->staffEmployee->id)->where('date', '2026-12-03')->firstOrFail();

        $response = $this->actingAs($this->adminUser)->post(route('punch-corrections.reject', $correction), ['decision_note' => 'Not accepted.']);

        $response->assertRedirect();
        $fresh = $correction->fresh();
        $this->assertSame('rejected', $fresh->status);
        $this->assertSame($this->adminUser->id, $fresh->decided_by);
        $this->assertNotNull($fresh->decided_at);
        $this->assertSame('Not accepted.', $fresh->decision_note);

        $refile = $this->actingAs($this->staffUser)->post(route('punch-corrections.store'), [
            'employee_id' => $this->staffEmployee->id,
            'date' => '2026-12-03',
            'claimed_in' => '09:05',
            'reason' => 'Re-file after rejection.',
        ]);
        $refile->assertSessionHasNoErrors();
        $this->assertSame(2, \App\Models\PunchCorrectionRequest::where('employee_id', $this->staffEmployee->id)->where('date', '2026-12-03')->count());
    }

    /** Master Report 7 (Technical P1-1): an UNLINKED owner (login with
     * users.employee_id NULL, but whose email matches the employee
     * record) can still delete their own pending leave — ownership
     * resolves via the email fallback in actorEmployeeId(). */
    public function test_unlinked_owner_can_delete_own_pending_leave(): void
    {
        $employee = $this->makeEmployee('7006', 'Unlinked User');
        $employee->email = 'unlinked@uni.local';
        $employee->save();
        $user = User::factory()->create([
            'name' => 'Unlinked User',
            'email' => 'unlinked@uni.local',
            'employee_id' => null,
        ]);
        $leave = $this->pendingLeave($employee);

        $response = $this->actingAs($user)->delete(route('leaves.destroy', $leave));

        $response->assertRedirect(route('leaves.index'));
        $this->assertDatabaseMissing('leaves', ['id' => $leave->id]);
    }

    /** Owner-delete regression (5th): the owner can delete their own
     * pending leave when the acting login is resolved FRESH from the
     * database — ownership must never depend on the hydrated setUp
     * user instance (a stale in-memory employee_id or a cached
     * employee relation on that instance must not 403 the owner). */
    public function test_owner_can_delete_own_pending_leave_as_freshly_resolved_login(): void
    {
        $leave = $this->pendingLeave($this->staffEmployee);
        $freshStaff = User::findOrFail($this->staffUser->id);

        $response = $this->actingAs($freshStaff)->delete(route('leaves.destroy', $leave));

        $response->assertRedirect(route('leaves.index'));
        $this->assertDatabaseMissing('leaves', ['id' => $leave->id]);
    }

    /** Owner-delete regression (5th): a DIVERGENT users.employee_id
     * (the login linked to the WRONG employee record) must never
     * veto the owner when the leave's employee record carries the
     * login's email — ownership resolves from the leave's own
     * employee row, not from the link column alone. (The old
     * actorEmployeeId() email fallback only ran when the link was
     * NULL, never when it held a wrong non-zero value.) */
    public function test_owner_can_delete_own_pending_leave_when_link_is_stale_but_email_matches(): void
    {
        $this->staffEmployee->email = 'staff@uni.local';
        $this->staffEmployee->save();
        // Corrupt the link: point the login at a DIFFERENT employee's
        // record (a free one — the admin's record is already linked to
        // the admin login, so reusing it violates the unique
        // users.employee_id constraint). The link is still WRONG for
        // this leave; only the matching email rescues ownership.
        $wrongEmployee = $this->makeEmployee('7008', 'Stale Link User');
        $this->staffUser->employee_id = $wrongEmployee->id;
        $this->staffUser->save();
        $leave = $this->pendingLeave($this->staffEmployee);

        $response = $this->actingAs($this->staffUser->fresh())->delete(route('leaves.destroy', $leave));

        $response->assertRedirect(route('leaves.index'));
        $this->assertDatabaseMissing('leaves', ['id' => $leave->id]);
    }

    protected function makeManager(): User
    {
        $managerEmployee = $this->makeEmployee('7004', 'Dept Manager');

        return $this->makeUser('manager@uni.local', $managerEmployee, 'department_manager');
    }

    protected function makeHr(): User
    {
        $hrEmployee = $this->makeEmployee('7005', 'HR User');

        return $this->makeUser('hr@uni.local', $hrEmployee, 'hr');
    }

    protected function fileCorrection(): \App\Models\PunchCorrectionRequest
    {
        $this->actingAs($this->staffUser)->post(route('punch-corrections.store'), [
            'employee_id' => $this->staffEmployee->id,
            'date' => '2026-12-03',
            'claimed_in' => '09:00',
            'reason' => 'Missed punch.',
        ]);

        return \App\Models\PunchCorrectionRequest::where('employee_id', $this->staffEmployee->id)->where('date', '2026-12-03')->firstOrFail();
    }

    /** Regularisation Flow (2026-12-04, two-step): a department
     * manager's approval is STEP 1 only — it forwards the request
     * to HR. Status stays 'pending', the head decision is recorded,
     * and NO punch is created yet. */
    public function test_department_head_approval_forwards_to_hr_without_creating_punch(): void
    {
        $manager = $this->makeManager();
        $correction = $this->fileCorrection();

        $response = $this->actingAs($manager)->post(route('punch-corrections.approve', $correction), ['decision_note' => 'Checked — forward to HR.']);

        $response->assertRedirect();
        $fresh = $correction->fresh();
        $this->assertSame('pending', $fresh->status);
        $this->assertSame($manager->id, $fresh->head_decided_by);
        $this->assertNotNull($fresh->head_decided_at);
        $this->assertSame('Checked — forward to HR.', $fresh->head_decision_note);
        $this->assertNull($fresh->decided_by);
        $this->assertDatabaseMissing('attendance_punches', [
            'employee_id' => $this->staffEmployee->employee_id,
            'punch_time' => '2026-12-03 09:00:00',
        ]);
    }

    /** Regularisation Flow: HR's final approval after the head
     * forwarded it creates the punch and marks the request approved. */
    public function test_hr_final_approval_after_head_forward_creates_punch(): void
    {
        $manager = $this->makeManager();
        $hr = $this->makeHr();
        $correction = $this->fileCorrection();

        $this->actingAs($manager)->post(route('punch-corrections.approve', $correction), ['decision_note' => 'Forward.']);
        $this->assertSame('pending', $correction->fresh()->status);
        $this->assertNotNull($correction->fresh()->head_decided_at);

        $response = $this->actingAs($hr)->post(route('punch-corrections.approve', $correction), ['decision_note' => 'Final OK.']);

        $response->assertRedirect();
        $fresh = $correction->fresh();
        $this->assertSame('approved', $fresh->status);
        $this->assertSame($hr->id, $fresh->decided_by);
        $this->assertSame($manager->id, $fresh->head_decided_by);
        $this->assertSame('Final OK.', $fresh->decision_note);
        $this->assertDatabaseHas('attendance_punches', [
            'employee_id' => $this->staffEmployee->employee_id,
            'punch_time' => '2026-12-03 09:00:00',
            'punch_type' => 'in',
        ]);
    }

    /** Regularisation Flow: the head cannot approve twice — the
     * second approve is refused and the request stays forwarded
     * with no punch created. */
    public function test_department_head_cannot_approve_twice_after_forwarding(): void
    {
        $manager = $this->makeManager();
        $correction = $this->fileCorrection();

        $this->actingAs($manager)->post(route('punch-corrections.approve', $correction), ['decision_note' => 'Forward.']);

        $response = $this->actingAs($manager)->post(route('punch-corrections.approve', $correction), ['decision_note' => 'Again.']);
        $response->assertSessionHasErrors('correction');

        $fresh = $correction->fresh();
        $this->assertSame('pending', $fresh->status);
        $this->assertNotNull($fresh->head_decided_at);
        $this->assertNull($fresh->decided_by);
        $this->assertDatabaseMissing('attendance_punches', [
            'employee_id' => $this->staffEmployee->employee_id,
            'punch_time' => '2026-12-03 09:00:00',
        ]);
    }

    // -----------------------------------------------------------------
    // Two-step leave approval tests (2026-12-04, P0-1..P0-4, P1-3).
    // Run: php artisan test --filter=LeaveBusinessLogicTest
    // -----------------------------------------------------------------

    /**
     * A Department Head (Computing Labs, same department as the staff
     * employee) + an HR user. Codes/emails avoid every other test's
     * local fixtures (7001-7006, hr@uni.local, manager@uni.local, and
     * the regularisation-flow helpers' 7004/7005).
     */
    protected function managerAndHr(): array
    {
        $managerEmployee = $this->makeEmployee('7010', 'Manager User');
        $managerUser = $this->makeUser('dept-head@uni.local', $managerEmployee, 'department_manager');
        $hrEmployee = $this->makeEmployee('7011', 'HR User');
        $hrUser = $this->makeUser('hr-main@uni.local', $hrEmployee, 'hr');

        return [$managerUser, $hrUser];
    }

    /**
     * A head_approved leave as the old two-step design left it: set
     * directly in the database, never through approve() (manager
     * approval is final now, Haroon 2026-12-07, so no new leave
     * reaches head_approved through the controller).
     */
    protected function makeLegacyHeadApproved(Leave $leave, User $managerUser): void
    {
        // 'status' / head_decided_* are NOT mass-assignable - explicit
        // assignment, like the old controller did.
        $leave->status = 'head_approved';
        $leave->head_decided_by = $managerUser->id;
        $leave->head_decided_at = now();
        $leave->save();
    }

    protected function casualUsed(Employee $employee): float
    {
        return (float) (LeaveBalance::where('employee_id', $employee->id)
            ->where('year', 2026)->where('type', 'casual')->first()?->used ?? 0);
    }

    /** Manager approval is FINAL (Haroon, 2026-12-07): a Department Head's approval approves the leave outright - status approved, balance consumed, owner told "approved", and HR is NOT notified (no step follows). */
    public function test_department_manager_approve_is_final_and_consumes_balance(): void
    {
        [$managerUser, $hrUser] = $this->managerAndHr();
        $leave = $this->pendingLeave($this->staffEmployee);

        $response = $this->actingAs($managerUser)
            ->post(route('leaves.approve', $leave), ['decision_note' => 'OK from Head.']);

        $response->assertRedirect(route('leaves.index'));
        $this->assertSame('approved', $leave->fresh()->status);
        // 2026-12-07 (Mon) + 2026-12-08 (Tue) = 2 working days.
        $this->assertSame(2.0, $this->casualUsed($this->staffEmployee));
        // Owner wording: final "approved" - never "sent to HR".
        $ownerNotes = $this->staffUser->fresh()->notifications()->get();
        $this->assertSame(1, $ownerNotes->count());
        $this->assertSame('approved', $ownerNotes->first()->data['action']);
        // HR is NOT notified - no step follows a manager approval.
        $this->assertSame(0, $hrUser->fresh()->notifications()->count());
    }

    /** LEGACY: HR final-approves a head-approved leave left over from the old two-step design - status approved, balance consumed ONLY now. New leaves never reach head_approved through the controller. */
    public function test_hr_final_approve_of_legacy_head_approved_leave_consumes_balance(): void
    {
        [$managerUser, $hrUser] = $this->managerAndHr();
        $leave = $this->pendingLeave($this->staffEmployee);
        $this->makeLegacyHeadApproved($leave, $managerUser);
        $this->assertSame(0.0, $this->casualUsed($this->staffEmployee));

        $response = $this->actingAs($hrUser)
            ->post(route('leaves.final-approve', $leave), ['decision_note' => 'Final OK.']);

        $response->assertRedirect(route('leaves.index'));
        $this->assertSame('approved', $leave->fresh()->status);
        // 2026-12-07 (Mon) + 2026-12-08 (Tue) = 2 working days.
        $this->assertSame(2.0, $this->casualUsed($this->staffEmployee));
        // Owner got only the final step (the head step never ran
        // through the controller for this legacy leave).
        $actions = $this->staffUser->fresh()->notifications()->get()->map(fn ($n) => $n->data['action'])->all();
        $this->assertNotContains('head_approved', $actions);
        $this->assertContains('approved', $actions);
    }

    /** P0-2: a Department Head gets 403 on the final step, even for their own department - their approval is already final. */
    public function test_department_manager_final_approve_is_forbidden(): void
    {
        [$managerUser] = $this->managerAndHr();
        $leave = $this->pendingLeave($this->staffEmployee);
        $this->actingAs($managerUser)->post(route('leaves.approve', $leave), ['decision_note' => 'OK from Head.']);
        $this->assertSame('approved', $leave->fresh()->status);
        $this->assertSame(2.0, $this->casualUsed($this->staffEmployee));

        $response = $this->actingAs($managerUser)
            ->post(route('leaves.final-approve', $leave), ['decision_note' => 'Final too.']);

        $response->assertForbidden();
        $this->assertSame('approved', $leave->fresh()->status);
        $this->assertSame(2.0, $this->casualUsed($this->staffEmployee));
    }

    /** P0-1: HR rejecting a LEGACY head-approved leave is final - rejected, nothing consumed. */
    public function test_hr_reject_of_head_approved_rejects_without_consuming(): void
    {
        [$managerUser, $hrUser] = $this->managerAndHr();
        $leave = $this->pendingLeave($this->staffEmployee);
        $this->makeLegacyHeadApproved($leave, $managerUser);

        $response = $this->actingAs($hrUser)
            ->post(route('leaves.reject', $leave), ['decision_note' => 'Not accepted by HR.']);

        $response->assertRedirect(route('leaves.index'));
        $this->assertSame('rejected', $leave->fresh()->status);
        $this->assertSame(0.0, $this->casualUsed($this->staffEmployee));
    }

    /** P0-1 guard: HR approving a PENDING leave directly still goes straight to approved (no forced two-step). */
    public function test_hr_direct_approve_of_pending_still_approves_directly(): void
    {
        [, $hrUser] = $this->managerAndHr();
        $leave = $this->pendingLeave($this->staffEmployee);

        $response = $this->actingAs($hrUser)
            ->post(route('leaves.approve', $leave), ['decision_note' => 'Approved by HR.']);

        $response->assertRedirect(route('leaves.index'));
        $this->assertSame('approved', $leave->fresh()->status);
        $this->assertSame(2.0, $this->casualUsed($this->staffEmployee));
    }

    /** P0-1 guard: a Department Head may NOT reject a LEGACY head-approved leave - only HR/admin may. */
    public function test_department_manager_reject_of_head_approved_is_forbidden(): void
    {
        [$managerUser] = $this->managerAndHr();
        $leave = $this->pendingLeave($this->staffEmployee);
        $this->makeLegacyHeadApproved($leave, $managerUser);

        $response = $this->actingAs($managerUser)
            ->post(route('leaves.reject', $leave), ['decision_note' => 'Changed my mind.']);

        $response->assertForbidden();
        $this->assertSame('head_approved', $leave->fresh()->status);
    }

    /** P1-3: filing a leave notifies the Department Head and HR. */
    public function test_filing_a_leave_notifies_department_manager_and_hr(): void
    {
        [$managerUser, $hrUser] = $this->managerAndHr();

        $response = $this->actingAs($this->staffUser)->post(route('leaves.store'), [
            'employee_id' => $this->staffEmployee->id,
            'type' => 'casual',
            'from_date' => '2026-12-07',
            'to_date' => '2026-12-08',
            'reason' => 'Test leave.',
        ]);

        $response->assertRedirect(route('leaves.index'));
        $managerNotes = $managerUser->fresh()->notifications()->get();
        $this->assertSame(1, $managerNotes->count());
        $this->assertSame('filed', $managerNotes->first()->data['action']);
        $hrNotes = $hrUser->fresh()->notifications()->get();
        $this->assertSame(1, $hrNotes->count());
        $this->assertSame('filed', $hrNotes->first()->data['action']);
    }

    /** Encashment (Haroon, 2026-12-04): OFF by default — no setting row, empty report, rollover unchanged. */
    public function test_encashment_is_off_by_default_and_rollover_unchanged(): void
    {
        $earned = LeaveBalance::ensureFor($this->staffEmployee->id, 'earned', 2026);
        $earned->update(['entitled' => 10, 'used' => 2]); // 8 unused -> carry 5, nothing encashable by default

        $this->assertNull(LeaveEncashmentSetting::forYear(2026));
        $this->assertFalse(LeaveEncashmentSetting::isEnabledFor(2026));
        $report = LeaveEncashmentCalculator::report(2026);
        $this->assertFalse($report['enabled']);
        $this->assertSame([], $report['rows']);

        $summary = LeaveBalance::rolloverYear(2026, 2027);
        $this->assertSame(5.0, (float) $summary['earned_carried']);
        $this->assertSame(15.0, (float) LeaveBalance::where('employee_id', $this->staffEmployee->id)
            ->where('year', 2027)->where('type', 'earned')->first()->entitled);
        $this->assertDatabaseCount('leave_encashments', 0);
    }

    /** Encashment ON: earned days ABOVE the 5-day carry are encashable, capped, at the typed-in rate. */
    public function test_encashment_on_reports_earned_above_carry_at_typed_rate(): void
    {
        $earned = LeaveBalance::ensureFor($this->staffEmployee->id, 'earned', 2026);
        $earned->update(['entitled' => 10, 'used' => 2]); // unused 8 -> carried 5, encashable 3
        $casual = LeaveBalance::ensureFor($this->staffEmployee->id, 'casual', 2026);
        $casual->update(['entitled' => 15, 'used' => 5]); // unused 10 -> lapses, NOT encashable (earned only)

        LeaveEncashmentSetting::create([
            'year' => 2026, 'is_enabled' => true,
            'encashable_types' => ['earned'],
            'max_encashable_days' => 5, 'rate_per_day' => 1000,
        ]);

        $report = LeaveEncashmentCalculator::report(2026);
        $this->assertTrue($report['enabled']);
        $this->assertCount(1, $report['rows']);
        $row = $report['rows'][0];
        $this->assertSame(8.0, (float) $row['unused']);
        $this->assertSame(5.0, (float) $row['carried']);
        $this->assertSame(3.0, (float) $row['encashable_days']);
        $this->assertSame(3000.0, (float) $row['amount']);
        $this->assertSame('unpaid', $row['status']);

        // Turning it back OFF empties the report again — default rule stands.
        LeaveEncashmentSetting::where('year', 2026)->update(['is_enabled' => false]);
        $this->assertSame([], LeaveEncashmentCalculator::report(2026)['rows']);
    }

    /** Mark Paid is manual, Admin/HR only — and it never changes any balance. */
    public function test_encashment_mark_paid_is_manual_admin_hr_only_and_never_changes_balances(): void
    {
        $earned = LeaveBalance::ensureFor($this->staffEmployee->id, 'earned', 2026);
        $earned->update(['entitled' => 10, 'used' => 2]);
        LeaveBalance::rolloverYear(2026, 2027); // carry 5 -> 2027 earned entitled 15
        LeaveEncashmentSetting::create([
            'year' => 2026, 'is_enabled' => true,
            'encashable_types' => ['earned'],
            'max_encashable_days' => 5, 'rate_per_day' => 1000,
        ]);

        // Plain employee and IT cannot mark Paid (403).
        $this->actingAs($this->staffUser)
            ->post(route('year-end-encashment.mark-paid'), ['employee_id' => $this->staffEmployee->id, 'year' => 2026, 'type' => 'earned'])
            ->assertForbidden();
        $itEmployee = $this->makeEmployee('7003', 'IT User');
        $itUser = $this->makeUser('it@uni.local', $itEmployee, 'it');
        $this->actingAs($itUser)
            ->post(route('year-end-encashment.mark-paid'), ['employee_id' => $this->staffEmployee->id, 'year' => 2026, 'type' => 'earned'])
            ->assertForbidden();
        $this->assertDatabaseCount('leave_encashments', 0);

        // Admin marks Paid by hand: row created, amount snapshotted, balances untouched.
        $this->actingAs($this->adminUser)
            ->post(route('year-end-encashment.mark-paid'), ['employee_id' => $this->staffEmployee->id, 'year' => 2026, 'type' => 'earned'])
            ->assertRedirect();
        $this->assertDatabaseHas('leave_encashments', [
            'employee_id' => $this->staffEmployee->id, 'year' => 2026, 'type' => 'earned',
            'encashable_days' => 3, 'rate_per_day' => 1000, 'amount' => 3000, 'status' => 'paid',
        ]);
        $this->assertSame(15.0, (float) LeaveBalance::where('employee_id', $this->staffEmployee->id)
            ->where('year', 2027)->where('type', 'earned')->first()->entitled);
        $this->assertSame(10.0, (float) LeaveBalance::where('employee_id', $this->staffEmployee->id)
            ->where('year', 2026)->where('type', 'earned')->first()->entitled);
    }

    /** Settings are Admin/HR only; a Department Head sees their team read-only and cannot mark Paid. */
    public function test_encashment_settings_admin_hr_only_and_manager_read_only(): void
    {
        $this->actingAs($this->staffUser)
            ->post(route('year-end-encashment.settings.update'), ['year' => 2026, 'is_enabled' => true, 'encashable_types' => ['earned'], 'max_encashable_days' => 5, 'rate_per_day' => 1000])
            ->assertForbidden();
        $this->assertDatabaseCount('leave_encashment_settings', 0);

        $managerEmployee = $this->makeEmployee('7004', 'Manager User');
        $managerUser = $this->makeUser('manager@uni.local', $managerEmployee, 'department_manager');
        LeaveEncashmentSetting::create([
            'year' => 2026, 'is_enabled' => true,
            'encashable_types' => ['earned'],
            'max_encashable_days' => 5, 'rate_per_day' => 1000,
        ]);
        $earned = LeaveBalance::ensureFor($this->staffEmployee->id, 'earned', 2026);
        $earned->update(['entitled' => 10, 'used' => 2]);

        // Manager (same department) can VIEW the report, read-only.
        $this->actingAs($managerUser)
            ->get(route('year-end-encashment.index', ['year' => 2026]))
            ->assertOk()
            ->assertSee('Staff User');
        // ... but cannot mark Paid.
        $this->actingAs($managerUser)
            ->post(route('year-end-encashment.mark-paid'), ['employee_id' => $this->staffEmployee->id, 'year' => 2026, 'type' => 'earned'])
            ->assertForbidden();
        $this->assertDatabaseCount('leave_encashments', 0);
    }

    /** Encashment preview (Haroon, 2026-12-07): har employee ek dafa, pehle har type ki alag row thi, is liye ek employee 3 dafa dikhta tha. */
    public function test_encashment_preview_shows_each_employee_once(): void
    {
        $casual = LeaveBalance::ensureFor($this->staffEmployee->id, 'casual', 2026);
        $casual->update(['entitled' => 15, 'used' => 0]); // unused 15 -> encashable 15
        $earned = LeaveBalance::ensureFor($this->staffEmployee->id, 'earned', 2026);
        $earned->update(['entitled' => 10, 'used' => 2]); // unused 8 -> carried 5, encashable 3
        $sick = LeaveBalance::ensureFor($this->staffEmployee->id, 'sick', 2026);
        $sick->update(['entitled' => 10, 'used' => 0]); // unused 10 -> encashable 10

        $second = $this->makeEmployee('7003', 'Second User');
        $secondEarned = LeaveBalance::ensureFor($second->id, 'earned', 2026);
        $secondEarned->update(['entitled' => 10, 'used' => 0]); // unused 10 -> carried 5, encashable 5

        // No setting row: encashment OFF, so the page shows the preview.
        $preview = LeaveEncashmentCalculator::preview(2026);
        $this->assertSame(33.0, (float) $preview['total_days']);
        $this->assertSame(2, $preview['employee_count']);
        $this->assertCount(2, $preview['groups']);

        $staffGroup = collect($preview['groups'])->firstWhere('employee.id', $this->staffEmployee->id);
        $this->assertNotNull($staffGroup);
        $this->assertSame(28.0, (float) $staffGroup['total']);
        $this->assertSame(15.0, (float) $staffGroup['types']['casual']['encashable_days']);
        $this->assertSame(3.0, (float) $staffGroup['types']['earned']['encashable_days']);
        $this->assertSame(10.0, (float) $staffGroup['types']['sick']['encashable_days']);

        $secondGroup = collect($preview['groups'])->firstWhere('employee.id', $second->id);
        $this->assertNotNull($secondGroup);
        $this->assertSame(5.0, (float) $secondGroup['total']);
        $this->assertSame(5.0, (float) $secondGroup['types']['earned']['encashable_days']);
        $this->assertNull($secondGroup['types']['casual'] ?? null);

        // Rendered page: preview table mein har employee ka naam ek hi dafa.
        $response = $this->actingAs($this->adminUser)->get(route('year-end-encashment.index', ['year' => 2026]));
        $response->assertOk();
        $html = $response->getContent();
        $start = strpos($html, 'Preview');
        $this->assertNotFalse($start);
        $section = substr($html, $start, strpos($html, '</section>', $start) - $start);
        $this->assertSame(1, substr_count($section, 'Staff User'));
        $this->assertSame(1, substr_count($section, 'Second User'));
        $this->assertStringContainsString('Total: 33 would-be encashable day(s) across 2 employee(s).', $html);
    }

    /** Self-approval block for an EMAIL-LINKED approver (dashboards
     * fix, 2026-12-05): a login with users.employee_id NULL whose
     * email matches the employee record is still the leave owner —
     * LeaveController::blockSelfDecision() resolves ownership via
     * actorEmployeeId(), so approving their own pending leave 403s.
     * The dashboards used to show them Approve buttons too (raw
     * users.employee_id is 0 for an unlinked login). HR passes the
     * approve-leaves gate, so only the self-decision block can 403
     * this request — if the email fallback were missing, this leave
     * would approve (see test_hr_direct_approve_of_pending_still_
     * approves_directly). */
    public function test_email_linked_approver_cannot_self_approve_own_leave(): void
    {
        $employee = $this->makeEmployee('7007', 'Unlinked HR');
        $employee->email = 'unlinked-hr@uni.local';
        $employee->save();
        $user = User::factory()->create([
            'name' => 'Unlinked HR',
            'email' => 'unlinked-hr@uni.local',
            'employee_id' => null,
        ]);
        // Role is not mass-assignable — explicit assignment only
        // (same as makeUser()).
        $user->role = 'hr';
        $user->save();

        $leave = $this->pendingLeave($employee);

        $response = $this->actingAs($user)
            ->post(route('leaves.approve', $leave), ['decision_note' => 'Self approve.']);

        $response->assertForbidden();
        $this->assertSame('pending', $leave->fresh()->status);
    }

    /** Same email-linked self-block on the second step: the approver
     * cannot final-approve their own head-approved leave. */
    public function test_email_linked_approver_cannot_final_approve_own_head_approved_leave(): void
    {
        $employee = $this->makeEmployee('7008', 'Unlinked HR Two');
        $employee->email = 'unlinked-hr2@uni.local';
        $employee->save();
        $user = User::factory()->create([
            'name' => 'Unlinked HR Two',
            'email' => 'unlinked-hr2@uni.local',
            'employee_id' => null,
        ]);
        $user->role = 'hr';
        $user->save();

        // 'status' is NOT mass-assignable (Leave::$fillable) — set it
        // explicitly after create(), like LeaveController::store().
        $leave = $this->pendingLeave($employee);
        $leave->status = 'head_approved';
        $leave->save();

        $response = $this->actingAs($user)
            ->post(route('leaves.final-approve', $leave), ['decision_note' => 'Self final-approve.']);

        $response->assertForbidden();
        $this->assertSame('head_approved', $leave->fresh()->status);
    }

    /** Direct ownership-decision test (no HTTP): pins isLeaveOwner()
     * to the exact fixture data, so a live HTTP 403 can be traced to
     * either this method or the request path around it. */
    public function test_is_leave_owner_resolves_for_linked_owner(): void
    {
        $leave = $this->pendingLeave($this->staffEmployee);
        $this->actingAs($this->staffUser);
        $controller = new \App\Http\Controllers\LeaveController();
        $method = new \ReflectionMethod($controller, 'isLeaveOwner');
        $method->setAccessible(true);
        $this->assertTrue($method->invoke($controller, $leave));
    }

    /** Email-match ownership (unlinked login) resolves without HTTP. */
    public function test_is_leave_owner_resolves_via_matching_email(): void
    {
        $employee = $this->makeEmployee('7006', 'Unlinked User');
        $employee->email = 'unlinked@uni.local';
        $employee->save();
        $user = User::factory()->create([
            'name' => 'Unlinked User',
            'email' => 'unlinked@uni.local',
            'employee_id' => null,
        ]);
        $leave = $this->pendingLeave($employee);
        $this->actingAs($user);
        $controller = new \App\Http\Controllers\LeaveController();
        $method = new \ReflectionMethod($controller, 'isLeaveOwner');
        $method->setAccessible(true);
        $this->assertTrue($method->invoke($controller, $leave));
    }

    /** HR deciding another employee's leave is never the owner. */
    public function test_is_leave_owner_is_false_for_another_employees_leave(): void
    {
        $hrEmployee = $this->makeEmployee('7004', 'HR User');
        $hrUser = $this->makeUser('hr@uni.local', $hrEmployee, 'hr');
        $leave = $this->pendingLeave($this->staffEmployee);
        $this->actingAs($hrUser);
        $controller = new \App\Http\Controllers\LeaveController();
        $method = new \ReflectionMethod($controller, 'isLeaveOwner');
        $method->setAccessible(true);
        $this->assertFalse($method->invoke($controller, $leave));
    }

    /** Leaves index balance cards (Haroon, 2026-12-07): har figure sirf ek dafa, ek chhoti line mein. Yeh sirf card ka text check karta hai, balance ka hisaab nahi. */
    public function test_leave_balance_cards_show_each_figure_once(): void
    {
        foreach (['casual', 'earned', 'sick'] as $type) {
            LeaveBalance::ensureFor($this->staffEmployee->id, $type, 2026);
        }
        $this->pendingLeave($this->staffEmployee, '2026-12-07', '2026-12-08');

        $response = $this->actingAs($this->staffUser)->get(route('leaves.index'));

        $response->assertOk();
        $html = $response->getContent();
        $this->assertStringContainsString('Remaining = entitled minus approved. Pending requests hold their days until decided.', $html);
        $this->assertStringContainsString('of 15 entitled', $html);
        $this->assertStringContainsString('2 reserved', $html);
        $this->assertStringNotContainsString('days held by pending requests', $html);
        $this->assertStringNotContainsString('they come back if the request is rejected', $html);
        $this->assertStringNotContainsString('% remaining', $html);
    }
}
