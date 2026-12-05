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
 * Leave / admin / report ki bunyadi business logic ke feature tests
 * (Technical P1-9 fix, 2026-12-03). App logic ke pehle automated tests hain —
 * is se pehle tests/ mein sirf Breeze ke stock tests the.
 *
 * Run: php artisan test --filter=LeaveBusinessLogicTest
 * (phpunit.xml wali SQLite in-memory database use hoti hai;
 * live database par kabhi nahi chalana.)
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
    // Helper: ek employee record banata hai (Computing Labs, Faculty Shift, active) — role 'employee' alag se set karta hai.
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
        // Role mass-assignable nahi hai — alag se (explicitly) set karna parta hai.
        $user->role = $role;
        $user->save();

        return $user->fresh();
    }
    // Helper: ek pending leave banata hai (default 2026-12-07 se 2026-12-08, casual, 2 din).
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

    /** Pending leave approve karne par balance ek dafa kat-ta hai aur faisla (decision) set hota hai. */
    public function test_approve_consumes_balance_once(): void
    {
        $leave = $this->pendingLeave($this->staffEmployee);

        $response = $this->actingAs($this->adminUser)
            ->post(route('leaves.approve', $leave), ['decision_note' => 'Approved for test.']);

        $response->assertRedirect(route('leaves.index'));
        $this->assertSame('approved', $leave->fresh()->status);
        // 2026-12-07 (Mon) + 2026-12-08 (Tue) = 2 working din.
        $this->assertSame(2.0, (float) LeaveBalance::where('employee_id', $this->staffEmployee->id)
            ->where('year', 2026)->where('type', 'casual')->first()->used);
        // Leave wale ko in-app notification mili (database channel, email nahi).
        $this->assertSame(1, $this->staffUser->fresh()->notifications()->count());
        $this->assertSame('approved', $this->staffUser->fresh()->notifications()->first()->data['action']);
    }

    /** Koi apni leave khud approve nahi kar sakta — super_admin bhi nahi. */
    public function test_self_approval_is_forbidden(): void
    {
        $ownLeave = $this->pendingLeave($this->adminEmployee);

        $response = $this->actingAs($this->adminUser)
            ->post(route('leaves.approve', $ownLeave), ['decision_note' => 'Self approve.']);

        $response->assertForbidden();
        $this->assertSame('pending', $ownLeave->fresh()->status);
    }

    /** Aakhri super_admin login delete nahi ho sakta — system mein hamesha ek super_admin rehna chahiye. */
    public function test_last_super_admin_cannot_be_deleted(): void
    {
        $secondAdmin = $this->makeUser('second@uni.local', $this->makeEmployee('7003', 'Second Admin'), 'admin');

        $response = $this->actingAs($secondAdmin)
            ->delete(route('users.destroy', $this->adminUser));

        $response->assertRedirect();
        $response->assertSessionHasErrors('user');
        $this->assertDatabaseHas('users', ['id' => $this->adminUser->id]);
    }

    /** Monthly report par ghalat ?month= ho to error ke saath redirect ho — kabhi 500 error na aaye. */
    public function test_monthly_report_rejects_bad_month(): void
    {
        $response = $this->actingAs($this->adminUser)
            ->get(route('reports.monthly', ['month' => 'not-a-month']));

        $response->assertRedirect();
        $response->assertSessionHasErrors('month');
    }

    /** HR doosre employee ki pending leave delete nahi kar sakta — sirf leave ka malik (owner) ya admin kar sakta hai. */
    public function test_hr_cannot_delete_another_employees_pending_leave(): void
    {
        $hrEmployee = $this->makeEmployee('7004', 'HR User');
        $hrUser = $this->makeUser('hr@uni.local', $hrEmployee, 'hr');
        $leave = $this->pendingLeave($this->staffEmployee);

        $response = $this->actingAs($hrUser)->delete(route('leaves.destroy', $leave));

        $response->assertForbidden();
        $this->assertDatabaseHas('leaves', ['id' => $leave->id]);
    }

    /** Leave ka malik (owner) apni pending leave delete kar SAKTA hai; admin kisi ki bhi pending leave delete kar sakta hai. */
    public function test_owner_can_delete_own_pending_leave(): void
    {
        $leave = $this->pendingLeave($this->staffEmployee);

        $response = $this->actingAs($this->staffUser)->delete(route('leaves.destroy', $leave));

        $response->assertRedirect(route('leaves.index'));
        $this->assertDatabaseMissing('leaves', ['id' => $leave->id]);
    }

    /** Entitled din pehle se use hue dinon se neeche nahi kiye ja sakte — warna hisaab ghalat ho jayega. */
    public function test_entitled_cannot_drop_below_used(): void
    {
        $balance = LeaveBalance::ensureFor($this->staffEmployee->id, 'casual', 2026);
        $balance->update(['used' => 10]);

        $response = $this->actingAs($this->adminUser)
            ->patch(route('leave-balances.update', $balance), ['entitled' => 5]);

        $response->assertSessionHasErrors('entitled');
        $this->assertSame(15.0, (float) $balance->fresh()->entitled);
    }

    /** Mustaqbil (future) ki tareekh ka manual punch mana kar diya jata hai — aane wale waqt ki hazri nahi lag sakti. */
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

    /** Saal ke aakhir ka rule: earned zyada se zyada 5 din aage jate hain, casual khatam (lapse) ho jati hai (LeaveBalance::rolloverYear). */
    public function test_year_end_rollover_carries_earned_up_to_five_only(): void
    {
        $casual = LeaveBalance::ensureFor($this->staffEmployee->id, 'casual', 2026);
        $casual->update(['entitled' => 15, 'used' => 5]); // 10 din bache -> lapse
        $earned = LeaveBalance::ensureFor($this->staffEmployee->id, 'earned', 2026);
        $earned->update(['entitled' => 10, 'used' => 2]); // 8 din bache -> 5 carry

        $summary = LeaveBalance::rolloverYear(2026, 2027);

        $this->assertSame(5.0, (float) $summary['earned_carried']);
        // Live-test correction (2026-12-04): purani umeed kehti thi
        // 2027 casual entitled = 10.0 — woh ghalti TEST ki thi, code ki nahi.
        // Locked year-end rule (LeaveBalance YEAR-END LEAVE RULE,
        // DEFAULT_ENTITLEMENT casual = 15) yeh hai: istemal na hone wali
        // casual LAPSE ho jati hai, is liye 2027 casual fresh default 15 hai —
        // na 10 bache hue din (woh khatam), na 15 minus 5 used din (leave lene se
        // agle saal ki entitlement kabhi kam nahi honi chahiye).
        // Earned = 10 (default) + 5 (carry) = 15.
        $this->assertSame(15.0, (float) LeaveBalance::where('employee_id', $this->staffEmployee->id)
            ->where('year', 2027)->where('type', 'casual')->first()->entitled);
        $this->assertSame(15.0, (float) LeaveBalance::where('employee_id', $this->staffEmployee->id)
            ->where('year', 2027)->where('type', 'earned')->first()->entitled);
    }

    // -----------------------------------------------------------------
    // Round 4 fix tests (sirf likhe gaye — yahan run NAHI hue, static kaam).
    // Run: php artisan test --filter=LeaveBusinessLogicTest
    // -----------------------------------------------------------------

    /** P1-A: mahine ke beech wali leave December report mein sirf apne working din gini jaye — mahine ke aakhir tak nahi. */
    public function test_monthly_report_clips_mid_month_leave_to_its_own_days(): void
    {
        $leave = $this->pendingLeave($this->staffEmployee, '2026-12-07', '2026-12-09'); // Mon-Wed = 3 working din
        $this->actingAs($this->adminUser)->post(route('leaves.approve', $leave), ['decision_note' => 'Approved.']);
        $this->assertSame('approved', $leave->fresh()->status);

        $response = $this->actingAs($this->adminUser)->get(route('reports.monthly', ['month' => '2026-12']));
        $response->assertOk();
        $rows = $response->original->getData()['rows'];
        $row = collect($rows)->firstWhere('employee_id', $this->staffEmployee->employee_id);
        $this->assertNotNull($row);
        $this->assertSame(3.0, (float) $row['leave_casual']);
    }

    /** P1-A: December mein dakhil hone wali leave December report mein sirf apne December wale working din gini jaye. */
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

    /** Item 1: Dec 30 se Jan 2 wali approved leave apply form par is saal mein sirf apne December wale din charge kare. */
    public function test_taken_by_type_splits_cross_year_leave(): void
    {
        $leave = $this->pendingLeave($this->staffEmployee, '2026-12-30', '2027-01-02'); // Dec 30-31 = 2026 mein 2 din, Jan 1 = 2027 mein 1 din
        $this->actingAs($this->adminUser)->post(route('leaves.approve', $leave), ['decision_note' => 'Approved.']);
        $this->assertSame('approved', $leave->fresh()->status);

        $response = $this->actingAs($this->adminUser)->get(route('leaves.create', ['employee_id' => $this->staffEmployee->id]));
        $response->assertOk();
        $taken = $response->original->getData()['takenByType'];
        $this->assertSame(2.0, (float) $taken['casual']);
    }

    /** P1-B (concurrency jaisa case): ek hi leave do dafa approve karne par bhi us ke din sirf ek dafa katen. */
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

    /** P1-B (concurrency jaisa case): ek hi approved leave do dafa cancel karne par bhi us ke din sirf ek dafa wapas milen. */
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

    /** Item 5: HR doosre employee ki taraf se leave file kar sakta hai, aur filing audit log mein filer ke saath darj ho. */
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

    /** RBAC: department manager sirf apne department ki leaves dekhe, aur payroll report khol hi na sake. */
    public function test_department_manager_scoping(): void
    {
        $otherDept = Department::create(['name' => 'Other Dept']);
        $managerEmployee = $this->makeEmployee('7005', 'Manager User');
        $managerEmployee->department_id = $otherDept->id;
        $managerEmployee->save();
        $managerUser = $this->makeUser('manager@uni.local', $managerEmployee, 'department_manager');
        $leave = $this->pendingLeave($this->staffEmployee); // staff Computing Labs mein hai, Other Dept mein nahi

        $response = $this->actingAs($managerUser)->get(route('leaves.index'));
        $response->assertOk();
        $leaves = $response->original->getData()['leaves'];
        $this->assertFalse($leaves->contains('id', $leave->id));

        $response = $this->actingAs($managerUser)->get(route('reports.monthly', ['month' => '2026-12']));
        $response->assertForbidden();
    }

    /** Item 8 / P2-23: ek backup run se audit mein sirf EK hi backup.completed entry bane (audit-once). */
    public function test_backup_run_logs_audit_exactly_once(): void
    {
        $exitCode = \Illuminate\Support\Facades\Artisan::call('backup:database');
        $this->assertSame(0, $exitCode);
        $this->assertSame(1, \App\Models\AuditLog::where('action', 'backup.completed')->count());
        // Is test run ne jo backup file banayi use saaf kar do (storage/app/backups gitignored hai).
        foreach (glob(storage_path('app/backups/backup-*.sqlite')) as $file) {
            @unlink($file);
        }
    }

    // -----------------------------------------------------------------
    // Round 7 fix tests (sirf likhe gaye — yahan run NAHI hue, static kaam).
    // Run: php artisan test --filter=LeaveBusinessLogicTest
    // -----------------------------------------------------------------

    /** Round 7 F-1 (concurrency jaisa case): pehli leave approve ho jaye to us se takrane (overlap) wali doosri pending leave approve na ho sake. */
    public function test_second_overlapping_leave_cannot_be_approved_after_first(): void
    {
        $first = $this->pendingLeave($this->staffEmployee, '2026-12-07', '2026-12-08');
        $second = $this->pendingLeave($this->staffEmployee, '2026-12-08', '2026-12-09'); // 2026-12-08 par overlap hai
        $this->actingAs($this->adminUser)->post(route('leaves.approve', $first), ['decision_note' => 'Approved.']);
        $this->assertSame('approved', $first->fresh()->status);

        $response = $this->actingAs($this->adminUser)->post(route('leaves.approve', $second), ['decision_note' => 'Approved.']);
        $response->assertSessionHasErrors('leave');
        $this->assertSame('pending', $second->fresh()->status);
    }

    /** Round 7 F-2: us tareekh par APPROVED correction ho to dobara correction file karna phir bhi rok diya jaye. */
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

    /** Round 7 R-1: department manager ko doosre department ke employee ka ?employee_id= par 403 mile, lekin apne department ka form khul jaye. */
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

    /** Round 7 R-2: employee record se jura login khud ko delete nahi kar sakta; inkar audit log mein darj ho. */
    public function test_linked_employee_cannot_delete_own_login(): void
    {
        $this->staffUser->forceFill(['password' => \Illuminate\Support\Facades\Hash::make('password')])->save(); // 'password' yahan sirf test fixture hai — Hash::make se seedha set hua hai, app ke password rule (min 12 + number) se nahi guzra.

        $response = $this->actingAs($this->staffUser)
            ->delete(route('profile.destroy'), ['password' => 'password']);
        $response->assertSessionHasErrors('password', null, 'userDeletion');
        $this->assertDatabaseHas('users', ['id' => $this->staffUser->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'profile.delete_refused']);
    }

    /** Round 7 R-2: jis login ka koi employee record jura hi nahi, woh apna login phir bhi delete kar sakta hai. */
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

    /** Master Report 7 (Team 2 P0-1 / Technical P0-1): HTTP se approve() karne par
     * faisla waqai save ho — purana update() chup chaap status/decided_*
     * gira deta tha (mass-assignable nahi), row pending rehti thi jabke UI par
     * "approved" dikh jata tha, aur live re-file count 0 tha. */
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

    /** Master Report 7 (Team 2 P0-1): HTTP se reject() karne par
     * faisla bhi save ho — aur rejected correction wali tareekh
     * dobara file karne ke liye khul jaye (live index + live() scope
     * sirf pending/approved ko cover karte hain). */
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

    /** Master Report 7 (Technical P1-1): UNLINKED malik (login ke
     * users.employee_id NULL hai, lekin email employee record se milti hai)
     * phir bhi apni pending leave delete kar sake — malkiyat
     * actorEmployeeId() mein email fallback se tay hoti hai. */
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
    protected function makeManager(): User // Helper: ek department_manager user banata hai (code 7004, Dept Manager).
    {
        $managerEmployee = $this->makeEmployee('7004', 'Dept Manager');

        return $this->makeUser('manager@uni.local', $managerEmployee, 'department_manager');
    }
    // Helper: ek HR user banata hai (code 7005, HR User).
    protected function makeHr(): User
    {
        $hrEmployee = $this->makeEmployee('7005', 'HR User');

        return $this->makeUser('hr@uni.local', $hrEmployee, 'hr');
    }
    // Helper: staff ki taraf se ek punch correction file karta hai (2026-12-03, claimed_in 09:00) aur woh request wapas deta hai.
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

    /** Regularisation Flow (2026-12-04, two-step): department head ki
     * approval sirf STEP 1 hai — request HR ko forward hoti hai.
     * Status 'pending' hi rehta hai, head ka faisla darj hota hai,
     * aur abhi KOI punch nahi banta. */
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

    /** Regularisation Flow: head ke forward karne ke baad HR ki final approval
     * se punch banta hai aur request approved mark hoti hai. */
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

    /** Regularisation Flow: head do dafa approve nahi kar sakta — doosri
     * approve mana kar di jati hai, request forwarded hi rehti hai
     * aur koi punch nahi banta. */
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
    // Two-step leave approval tests (2026-12-04, P0-1..P0-4, P1-3) — leave do marhalon mein approve hoti hai: pehle Department Head, phir HR.
    // Run: php artisan test --filter=LeaveBusinessLogicTest
    // -----------------------------------------------------------------

    /**
     * Ek Department Head (Computing Labs — staff employee ka hi department)
     * + ek HR user. Codes/emails doosre tests ke local fixtures se takrate nahi
     * (7001-7006, hr@uni.local, manager@uni.local, aur regularisation-flow
     * helpers ke 7004/7005 se alag hain).
     */
    protected function managerAndHr(): array
    {
        $managerEmployee = $this->makeEmployee('7010', 'Manager User');
        $managerUser = $this->makeUser('dept-head@uni.local', $managerEmployee, 'department_manager');
        $hrEmployee = $this->makeEmployee('7011', 'HR User');
        $hrUser = $this->makeUser('hr-main@uni.local', $hrEmployee, 'hr');

        return [$managerUser, $hrUser];
    }
    // Helper: employee ke 2026 casual balance mein se used din batata hai (row na ho to 0).
    protected function casualUsed(Employee $employee): float
    {
        return (float) (LeaveBalance::where('employee_id', $employee->id)
            ->where('year', 2026)->where('type', 'casual')->first()?->used ?? 0);
    }

    /** P0-1 + P0-4: Department Head ki approval sirf step 1 hai — status head_approved, balance UNCHANGED (sirf reserve, kata nahi). */
    public function test_department_manager_approve_sets_head_approved_and_reserves_balance(): void
    {
        [$managerUser, $hrUser] = $this->managerAndHr();
        $leave = $this->pendingLeave($this->staffEmployee);

        $response = $this->actingAs($managerUser)
            ->post(route('leaves.approve', $leave), ['decision_note' => 'OK from Head.']);

        $response->assertRedirect(route('leaves.index'));
        $this->assertSame('head_approved', $leave->fresh()->status);
        $this->assertSame(0.0, $this->casualUsed($this->staffEmployee));
        // Malik (owner) ko wording (P0-3): "sent to HR for final approval" — step 1 par sirf "approved" kabhi na likha ho.
        $ownerNotes = $this->staffUser->fresh()->notifications()->get();
        $this->assertSame(1, $ownerNotes->count());
        $this->assertSame('head_approved', $ownerNotes->first()->data['action']);
        $this->assertStringContainsString('sent to HR for final approval', $ownerNotes->first()->data['message']);
        // HR ko bataya gaya ke ek leave un ki final approval ka intezar kar rahi hai.
        $hrNotes = $hrUser->fresh()->notifications()->get();
        $this->assertSame(1, $hrNotes->count());
        $this->assertSame('head_approved', $hrNotes->first()->data['action']);
    }

    /** P0-1 + P0-4: HR head-approved leave ko final-approve kare — status approved, balance sirf AB kata jaye. */
    public function test_hr_final_approve_consumes_balance(): void
    {
        [$managerUser, $hrUser] = $this->managerAndHr();
        $leave = $this->pendingLeave($this->staffEmployee);
        $this->actingAs($managerUser)->post(route('leaves.approve', $leave), ['decision_note' => 'OK from Head.']);
        $this->assertSame('head_approved', $leave->fresh()->status);
        $this->assertSame(0.0, $this->casualUsed($this->staffEmployee));

        $response = $this->actingAs($hrUser)
            ->post(route('leaves.final-approve', $leave), ['decision_note' => 'Final OK.']);

        $response->assertRedirect(route('leaves.index'));
        $this->assertSame('approved', $leave->fresh()->status);
        // 2026-12-07 (Mon) + 2026-12-08 (Tue) = 2 working din.
        $this->assertSame(2.0, $this->casualUsed($this->staffEmployee));
        // Malik (owner) ko DONO steps ki khabar mili: pehle head_approved, phir approved.
        $actions = $this->staffUser->fresh()->notifications()->get()->map(fn ($n) => $n->data['action'])->all();
        $this->assertContains('head_approved', $actions);
        $this->assertContains('approved', $actions);
    }

    /** P0-2: Department Head ko final step par 403 mile — chahe apne hi department ki leave ho. */
    public function test_department_manager_final_approve_is_forbidden(): void
    {
        [$managerUser] = $this->managerAndHr();
        $leave = $this->pendingLeave($this->staffEmployee);
        $this->actingAs($managerUser)->post(route('leaves.approve', $leave), ['decision_note' => 'OK from Head.']);
        $this->assertSame('head_approved', $leave->fresh()->status);

        $response = $this->actingAs($managerUser)
            ->post(route('leaves.final-approve', $leave), ['decision_note' => 'Final too.']);

        $response->assertForbidden();
        $this->assertSame('head_approved', $leave->fresh()->status);
        $this->assertSame(0.0, $this->casualUsed($this->staffEmployee));
    }

    /** P0-1: HR head-approved leave reject kare to faisla final ho — rejected, balance kuch na kate. */
    public function test_hr_reject_of_head_approved_rejects_without_consuming(): void
    {
        [$managerUser, $hrUser] = $this->managerAndHr();
        $leave = $this->pendingLeave($this->staffEmployee);
        $this->actingAs($managerUser)->post(route('leaves.approve', $leave), ['decision_note' => 'OK from Head.']);
        $this->assertSame('head_approved', $leave->fresh()->status);

        $response = $this->actingAs($hrUser)
            ->post(route('leaves.reject', $leave), ['decision_note' => 'Not accepted by HR.']);

        $response->assertRedirect(route('leaves.index'));
        $this->assertSame('rejected', $leave->fresh()->status);
        $this->assertSame(0.0, $this->casualUsed($this->staffEmployee));
    }

    /** P0-1 guard: HR PENDING leave ko seedha approve kare to seedha approved ho jaye (two-step zabardasti nahi). */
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

    /** P0-1 guard: Department Head head-approved leave reject NA kar sake — sirf HR/admin kar sakte hain (final step). */
    public function test_department_manager_reject_of_head_approved_is_forbidden(): void
    {
        [$managerUser] = $this->managerAndHr();
        $leave = $this->pendingLeave($this->staffEmployee);
        $this->actingAs($managerUser)->post(route('leaves.approve', $leave), ['decision_note' => 'OK from Head.']);
        $this->assertSame('head_approved', $leave->fresh()->status);

        $response = $this->actingAs($managerUser)
            ->post(route('leaves.reject', $leave), ['decision_note' => 'Changed my mind.']);

        $response->assertForbidden();
        $this->assertSame('head_approved', $leave->fresh()->status);
    }

    /** P1-3: leave file karne par Department Head aur HR dono ko khabar mile. */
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

    /** Encashment (Haroon, 2026-12-04): default OFF hai — koi setting row nahi, report khali, rollover waisa ka waisa. */
    public function test_encashment_is_off_by_default_and_rollover_unchanged(): void
    {
        $earned = LeaveBalance::ensureFor($this->staffEmployee->id, 'earned', 2026);
        $earned->update(['entitled' => 10, 'used' => 2]); // 8 din bache -> 5 carry, default par kuch bhi encashable nahi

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

    /** Encashment ON: 5 din ke carry se UPAR wale earned din encashable hain, cap ke saath, likhi hui rate par. */
    public function test_encashment_on_reports_earned_above_carry_at_typed_rate(): void
    {
        $earned = LeaveBalance::ensureFor($this->staffEmployee->id, 'earned', 2026);
        $earned->update(['entitled' => 10, 'used' => 2]); // 8 bache -> 5 carry, 3 encashable
        $casual = LeaveBalance::ensureFor($this->staffEmployee->id, 'casual', 2026);
        $casual->update(['entitled' => 15, 'used' => 5]); // 10 bache -> lapse, encashable NAHI (sirf earned)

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

        // Wapas OFF karne par report phir khali — default rule barkarar.
        LeaveEncashmentSetting::where('year', 2026)->update(['is_enabled' => false]);
        $this->assertSame([], LeaveEncashmentCalculator::report(2026)['rows']);
    }

    /** Mark Paid haath se (manual) hota hai, sirf Admin/HR — aur is se koi balance kabhi nahi badalta. */
    public function test_encashment_mark_paid_is_manual_admin_hr_only_and_never_changes_balances(): void
    {
        $earned = LeaveBalance::ensureFor($this->staffEmployee->id, 'earned', 2026);
        $earned->update(['entitled' => 10, 'used' => 2]);
        LeaveBalance::rolloverYear(2026, 2027); // 5 carry -> 2027 earned entitled 15
        LeaveEncashmentSetting::create([
            'year' => 2026, 'is_enabled' => true,
            'encashable_types' => ['earned'],
            'max_encashable_days' => 5, 'rate_per_day' => 1000,
        ]);

        // Plain employee aur IT Mark Paid nahi kar sakte (403).
        $this->actingAs($this->staffUser)
            ->post(route('year-end-encashment.mark-paid'), ['employee_id' => $this->staffEmployee->id, 'year' => 2026, 'type' => 'earned'])
            ->assertForbidden();
        $itEmployee = $this->makeEmployee('7003', 'IT User');
        $itUser = $this->makeUser('it@uni.local', $itEmployee, 'it');
        $this->actingAs($itUser)
            ->post(route('year-end-encashment.mark-paid'), ['employee_id' => $this->staffEmployee->id, 'year' => 2026, 'type' => 'earned'])
            ->assertForbidden();
        $this->assertDatabaseCount('leave_encashments', 0);

        // Admin haath se Mark Paid kare: row bane, amount snapshot ho, balances ko haath na lage.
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

    /** Settings sirf Admin/HR ki hain; Department Head apni team ki report sirf dekh sakta hai (read-only) aur Mark Paid nahi kar sakta. */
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

        // Manager (usi department ka) report dekh SAKTA hai, read-only.
        $this->actingAs($managerUser)
            ->get(route('year-end-encashment.index', ['year' => 2026]))
            ->assertOk()
            ->assertSee('Staff User');
        // ... lekin Mark Paid nahi kar sakta.
        $this->actingAs($managerUser)
            ->post(route('year-end-encashment.mark-paid'), ['employee_id' => $this->staffEmployee->id, 'year' => 2026, 'type' => 'earned'])
            ->assertForbidden();
        $this->assertDatabaseCount('leave_encashments', 0);
    }
}
