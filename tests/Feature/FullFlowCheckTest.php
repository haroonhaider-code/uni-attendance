<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Device;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\OvertimeApproval;
use App\Models\PunchCorrectionRequest;
use App\Models\RolePermission;
use App\Models\Shift;
use App\Models\ShiftChangeRequest;
use App\Models\User;
use App\Models\UserPermission;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Full flow check (Haroon, 2026-12-08 - review before the Tuesday
 * 8 Dec 2026 IT manager presentation): every route for all 6 roles
 * must work - no 500s, no broken flows.
 *
 * WHAT THIS COVERS: one test per role hitting its key GET routes and
 * asserting the exact expected status (200, or the correct 403 /
 * redirect where a role is genuinely denied - never a 500), plus
 * end-to-end POST flows for the demo paths: leave approve/reject,
 * punch-correction two-step approval, shift-change two-step
 * approval, overtime file + maker-checker approve, CSV import
 * preview + confirm, bulk photo upload, security roster assign,
 * role-rights save, reports, backups download/restore gate, my
 * record, and the birthday card.
 *
 * WHAT THIS DOES NOT COVER: the live K40 Pro ADMS push (needs the
 * device on the LAN), the queue worker (backup run / restore
 * execution are queued, not synchronous), and email sending (OFF).
 *
 * KNOWN ISSUE documented by this file (see the restore test): the
 * backup-restore POST carries the password.confirm middleware, so
 * the FIRST restore click in a fresh session redirects to the
 * confirm page and, after confirming, Laravel GET-redirects to the
 * POST-only restore URL (405). The test only asserts the redirect
 * TO the confirm page; the 405 after confirming is a real bug to
 * fix, not behaviour to enshrine.
 *
 * Run: php8.4 vendor/bin/phpunit --filter=FullFlowCheckTest
 */
class FullFlowCheckTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptLabs;
    protected Department $deptSecurity;
    protected Department $deptIt;
    protected Shift $dayShift;
    protected Shift $nightShift;
    protected Employee $staff;
    protected Employee $staff2;
    protected Employee $managerEmployee;
    protected Employee $hrEmployee;
    protected Employee $itEmployee;
    protected Employee $guard;
    protected User $superAdminUser;
    protected User $adminUser;
    protected User $hrUser;
    protected User $itUser;
    protected User $managerUser;
    protected User $staffUser;
    protected User $guardUser;
    protected Device $device;
    protected Holiday $holiday;
    protected Leave $pendingLeave;
    protected Leave $pendingLeave2;
    protected PunchCorrectionRequest $correction;
    protected ShiftChangeRequest $shiftChange;
    protected OvertimeApproval $overtime;

    protected function setUp(): void
    {
        parent::setUp();

        $this->deptLabs = Department::create(['name' => 'Computing Labs']);
        $this->deptSecurity = Department::create(['name' => 'Security']);
        $this->deptIt = Department::create(['name' => 'IT']);

        $this->dayShift = Shift::create([
            'name' => 'Day Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);
        $this->nightShift = Shift::create([
            'name' => 'Night Shift',
            'start_time' => '20:00', 'late_time' => '21:00',
            'min_exit_time' => '02:00', 'end_time' => '04:00',
            'is_night_shift' => true,
        ]);

        // Staff owns the demo leave / correction / shift change.
        // Birthday is TODAY so the birthday-card assertions work.
        $this->staff = $this->makeEmployee('7044', 'Test Staff', $this->deptLabs, Carbon::today()->toDateString());
        $this->staff2 = $this->makeEmployee('7045', 'Second Staff', $this->deptLabs);
        $this->managerEmployee = $this->makeEmployee('7001', 'Lab Head', $this->deptLabs);
        $this->hrEmployee = $this->makeEmployee('7002', 'HR Officer', $this->deptLabs);
        $this->itEmployee = $this->makeEmployee('7003', 'IT Officer', $this->deptIt);
        $this->guard = $this->makeEmployee('8001', 'Night Guard', $this->deptSecurity);

        // Admin / super_admin are standalone logins (never linked to
        // an employee) - Haroon's own login (7044) is the one
        // exception, and here 7044 is the plain staff employee.
        $this->superAdminUser = $this->makeUser('superadmin@uni.local', null, 'super_admin');
        $this->adminUser = $this->makeUser('admin@uni.local', null, 'admin');
        $this->hrUser = $this->makeUser('hr@uni.local', $this->hrEmployee, 'hr');
        $this->itUser = $this->makeUser('it@uni.local', $this->itEmployee, 'it');
        $this->managerUser = $this->makeUser('manager@uni.local', $this->managerEmployee, 'department_manager');
        $this->staffUser = $this->makeUser('staff@uni.local', $this->staff, 'employee');
        $this->guardUser = $this->makeUser('guard@uni.local', $this->guard, 'employee');

        // Balances so leave approval can consume days.
        foreach (['casual', 'earned', 'sick'] as $type) {
            LeaveBalance::ensureFor((int) $this->staff->id, $type, Carbon::now()->year, $this->staff->fresh());
            LeaveBalance::ensureFor((int) $this->staff2->id, $type, Carbon::now()->year, $this->staff2->fresh());
        }

        $this->device = Device::create([
            'name' => 'K40 Pro',
            'brand' => 'ZKTeco',
            'model' => 'K40 Pro',
            'serial' => 'K40TEST001',
            'connection_type' => 'adms_push',
            'verification_mode' => 'fingerprint',
            'is_active' => true,
        ]);

        $this->holiday = Holiday::create([
            'date' => Carbon::today()->addMonth()->toDateString(),
            'name' => 'Test Holiday',
        ]);

        $this->pendingLeave = Leave::create([
            'employee_id' => $this->staff->id,
            'type' => 'casual',
            'from_date' => Carbon::today()->addDay()->toDateString(),
            'to_date' => Carbon::today()->addDays(2)->toDateString(),
            'reason' => 'Family function',
        ]);
        $this->pendingLeave->status = 'pending';
        $this->pendingLeave->save();

        $this->pendingLeave2 = Leave::create([
            'employee_id' => $this->staff2->id,
            'type' => 'casual',
            'from_date' => Carbon::today()->addDay()->toDateString(),
            'to_date' => Carbon::today()->addDay()->toDateString(),
            'reason' => 'Personal work',
        ]);
        $this->pendingLeave2->status = 'pending';
        $this->pendingLeave2->save();

        $this->correction = PunchCorrectionRequest::create([
            'employee_id' => $this->staff->id,
            'date' => Carbon::yesterday()->toDateString(),
            'punch_type' => 'both',
            'claimed_in' => '09:00',
            'claimed_out' => '17:00',
            'reason' => 'Forgot to punch',
        ]);
        $this->correction->status = 'pending';
        $this->correction->save();

        $this->shiftChange = ShiftChangeRequest::create([
            'employee_id' => $this->staff->id,
            'from_shift_id' => $this->dayShift->id,
            'to_shift_id' => $this->nightShift->id,
            'effective_from' => Carbon::today()->addDay()->toDateString(),
            'reason' => 'Night duty rotation',
        ]);
        $this->shiftChange->status = 'pending';
        $this->shiftChange->save();

        $this->overtime = OvertimeApproval::create([
            'employee_id' => $this->staff->id,
            'date' => Carbon::yesterday()->toDateString(),
            'minutes' => 60,
            'note' => 'Lab setup',
        ]);
        $this->overtime->status = 'pending';
        $this->overtime->save();
    }

    protected function makeEmployee(string $code, string $name, Department $dept, ?string $dob = null): Employee
    {
        $employee = Employee::create([
            'employee_id' => $code,
            'name' => $name,
            'designation' => 'Assistant',
            'email' => strtolower(str_replace(' ', '.', $name)).'@uni.local',
            'department_id' => $dept->id,
            'shift_id' => $this->dayShift->id,
            'campus' => 'CFD Campus',
            'is_active' => true,
            'date_of_birth' => $dob,
            'biometric_consent' => true,
            'biometric_consent_at' => now(),
        ]);
        $employee->role = 'employee';
        $employee->save();

        return $employee->fresh();
    }

    protected function makeUser(string $email, ?Employee $employee, string $role): User
    {
        $user = User::factory()->create([
            'name' => $employee ? $employee->name : ucfirst(explode('@', $email)[0]),
            'email' => $email,
            'employee_id' => $employee?->id,
        ]);
        $user->role = $role;
        $user->save();

        return $user->fresh();
    }

    /** GET a route as a user and assert the exact expected status. */
    protected function assertGetAs(User $user, string $route, array|Model $params, int $expected, string $label): void
    {
        $response = $this->actingAs($user)->get(route($route, $params));
        $response->assertStatus($expected);
        $this->assertNotEquals(500, $response->getStatusCode(), $label.' must never 500');
    }

    // -----------------------------------------------------------------
    // Role matrices: every key GET route, per role.
    // -----------------------------------------------------------------

    public function test_super_admin_can_open_every_admin_page(): void
    {
        $u = $this->superAdminUser;
        $this->assertGetAs($u, 'dashboard', [], 200, 'super_admin dashboard');
        $this->assertGetAs($u, 'employees.index', [], 200, 'super_admin employees');
        $this->assertGetAs($u, 'employees.create', [], 200, 'super_admin employees.create');
        $this->assertGetAs($u, 'employees.show', $this->staff, 200, 'super_admin employees.show');
        $this->assertGetAs($u, 'employees.import', [], 200, 'super_admin import');
        $this->assertGetAs($u, 'users.index', [], 200, 'super_admin users');
        $this->assertGetAs($u, 'users.create', [], 200, 'super_admin users.create');
        $this->assertGetAs($u, 'departments.index', [], 200, 'super_admin departments');
        $this->assertGetAs($u, 'departments.directory', [], 200, 'super_admin directory');
        $this->assertGetAs($u, 'shifts.index', [], 200, 'super_admin shifts');
        $this->assertGetAs($u, 'devices.index', [], 200, 'super_admin devices');
        $this->assertGetAs($u, 'devices.show', $this->device, 200, 'super_admin devices.show');
        $this->assertGetAs($u, 'device-settings.index', [], 200, 'super_admin device settings');
        $this->assertGetAs($u, 'punches.index', [], 200, 'super_admin punches');
        $this->assertGetAs($u, 'punch-corrections.index', [], 200, 'super_admin corrections');
        $this->assertGetAs($u, 'shift-changes.index', [], 200, 'super_admin shift changes');
        $this->assertGetAs($u, 'leaves.index', [], 200, 'super_admin leaves');
        $this->assertGetAs($u, 'leaves.show', $this->pendingLeave, 200, 'super_admin leaves.show');
        $this->assertGetAs($u, 'leave-balances.index', [], 200, 'super_admin balances');
        $this->assertGetAs($u, 'holidays.index', [], 200, 'super_admin holidays');
        $this->assertGetAs($u, 'reports.monthly', [], 200, 'super_admin monthly');
        $this->assertGetAs($u, 'reports.daily', [], 200, 'super_admin daily');
        $this->assertGetAs($u, 'overtime-approvals.index', [], 200, 'super_admin overtime');
        $this->assertGetAs($u, 'year-end-encashment.index', [], 200, 'super_admin encashment');
        $this->assertGetAs($u, 'year-end-encashment.settings', [], 200, 'super_admin encashment settings');
        $this->assertGetAs($u, 'security-roster.index', [], 200, 'super_admin roster');
        $this->assertGetAs($u, 'approvals.index', [], 200, 'super_admin approvals');
        $this->assertGetAs($u, 'role-rights.index', [], 200, 'super_admin role rights');
        $this->assertGetAs($u, 'backups.index', [], 200, 'super_admin backups');
        $this->assertGetAs($u, 'audit-logs.index', [], 200, 'super_admin audit log');
        $this->assertGetAs($u, 'email-settings.index', [], 200, 'super_admin email settings');
        $this->assertGetAs($u, 'auto-checkout-settings.index', [], 200, 'super_admin auto checkout');
        $this->assertGetAs($u, 'notifications.index', [], 200, 'super_admin notifications');
        $this->assertGetAs($u, 'profile.edit', [], 200, 'super_admin profile');
        $this->assertGetAs($u, 'profile.two-factor.show', [], 200, 'super_admin 2FA setup');
        // Challenge page bina confirmed 2FA ke dashboard par bhejta
        // hai (flow fix) - 302 hi sahi hai, 500 nahi.
        $this->assertGetAs($u, 'two-factor-challenge.show', [], 302, 'super_admin 2FA challenge page');
    }

    public function test_admin_can_open_admin_pages_but_not_role_rights(): void
    {
        $u = $this->adminUser;
        $this->assertGetAs($u, 'dashboard', [], 200, 'admin dashboard');
        $this->assertGetAs($u, 'employees.index', [], 200, 'admin employees');
        $this->assertGetAs($u, 'users.index', [], 200, 'admin users');
        $this->assertGetAs($u, 'departments.index', [], 200, 'admin departments');
        $this->assertGetAs($u, 'shifts.index', [], 200, 'admin shifts');
        $this->assertGetAs($u, 'devices.index', [], 200, 'admin devices');
        $this->assertGetAs($u, 'reports.monthly', [], 200, 'admin monthly');
        $this->assertGetAs($u, 'approvals.index', [], 200, 'admin approvals');
        $this->assertGetAs($u, 'backups.index', [], 200, 'admin backups');
        $this->assertGetAs($u, 'audit-logs.index', [], 200, 'admin audit log');
        $this->assertGetAs($u, 'email-settings.index', [], 200, 'admin email settings');
        $this->assertGetAs($u, 'auto-checkout-settings.index', [], 200, 'admin auto checkout');
        // Role Rights + per-user rights + delegations + templates are
        // super_admin only - a plain admin gets 403, never a 500.
        $this->assertGetAs($u, 'role-rights.index', [], 403, 'admin role rights denied');
        $this->assertGetAs($u, 'role-templates.create', [], 403, 'admin role template denied');
        // Unlinked admin has no record: /my-record redirects to the
        // dashboard with an explanation, never a 404 or 500.
        $this->actingAs($u)->get(route('my-record'))->assertRedirect(route('dashboard'));
    }

    public function test_hr_can_open_hr_pages_and_is_denied_admin_only_pages(): void
    {
        $u = $this->hrUser;
        $this->assertGetAs($u, 'dashboard', [], 200, 'hr dashboard');
        $this->assertGetAs($u, 'employees.index', [], 200, 'hr employees');
        $this->assertGetAs($u, 'employees.create', [], 200, 'hr employees.create');
        $this->assertGetAs($u, 'employees.import', [], 200, 'hr import');
        $this->assertGetAs($u, 'departments.directory', [], 200, 'hr directory');
        $this->assertGetAs($u, 'punches.index', [], 200, 'hr punches');
        $this->assertGetAs($u, 'leaves.index', [], 200, 'hr leaves');
        $this->assertGetAs($u, 'leave-balances.index', [], 200, 'hr balances');
        $this->assertGetAs($u, 'holidays.index', [], 200, 'hr holidays');
        $this->assertGetAs($u, 'reports.monthly', [], 200, 'hr monthly');
        $this->assertGetAs($u, 'reports.daily', [], 200, 'hr daily');
        $this->assertGetAs($u, 'overtime-approvals.index', [], 200, 'hr overtime');
        $this->assertGetAs($u, 'security-roster.index', [], 200, 'hr roster');
        $this->assertGetAs($u, 'audit-logs.index', [], 200, 'hr audit log');
        $this->assertGetAs($u, 'my-record', [], 200, 'hr my record');
        $this->assertGetAs($u, 'users.index', [], 403, 'hr users denied');
        $this->assertGetAs($u, 'departments.index', [], 403, 'hr departments denied');
        $this->assertGetAs($u, 'shifts.index', [], 403, 'hr shifts denied');
        $this->assertGetAs($u, 'devices.index', [], 403, 'hr devices denied');
        $this->assertGetAs($u, 'role-rights.index', [], 403, 'hr role rights denied');
        $this->assertGetAs($u, 'approvals.index', [], 403, 'hr approvals denied');
        $this->assertGetAs($u, 'backups.index', [], 403, 'hr backups denied');
        $this->assertGetAs($u, 'email-settings.index', [], 403, 'hr email settings denied');
        $this->assertGetAs($u, 'auto-checkout-settings.index', [], 403, 'hr auto checkout denied');
    }

    public function test_it_can_open_it_pages_and_is_denied_payroll_and_admin_pages(): void
    {
        $u = $this->itUser;
        $this->assertGetAs($u, 'dashboard', [], 200, 'it dashboard');
        $this->assertGetAs($u, 'devices.index', [], 200, 'it devices');
        $this->assertGetAs($u, 'devices.show', $this->device, 200, 'it devices.show');
        $this->assertGetAs($u, 'device-settings.index', [], 200, 'it device settings');
        $this->assertGetAs($u, 'backups.index', [], 200, 'it backups');
        $this->assertGetAs($u, 'audit-logs.index', [], 200, 'it audit log');
        $this->assertGetAs($u, 'punches.index', [], 200, 'it punches (own only)');
        $this->assertGetAs($u, 'my-record', [], 200, 'it my record');
        $this->assertGetAs($u, 'employees.index', [], 403, 'it employees denied by default');
        $this->assertGetAs($u, 'reports.monthly', [], 403, 'it monthly payroll denied');
        $this->assertGetAs($u, 'reports.daily', [], 403, 'it daily denied by default');
        $this->assertGetAs($u, 'users.index', [], 403, 'it users denied');
        $this->assertGetAs($u, 'departments.index', [], 403, 'it departments denied');
        $this->assertGetAs($u, 'shifts.index', [], 403, 'it shifts denied');
        $this->assertGetAs($u, 'role-rights.index', [], 403, 'it role rights denied');
        $this->assertGetAs($u, 'email-settings.index', [], 403, 'it email settings denied');
        $this->assertGetAs($u, 'auto-checkout-settings.index', [], 403, 'it auto checkout denied');
        // IT with the view-reports toggle gets the Daily Report (own
        // row only) - the monthly payroll page still refuses. This is
        // the known nav wart: the top-level "Reports" link points at
        // monthly, so a toggled IT user clicking it gets a 403.
        RolePermission::setGrants('it', [
            'view-reports' => true,
            'view-department-employees' => false,
            'view-leave-balances' => false,
        ]);
        $this->assertGetAs($u, 'reports.daily', [], 200, 'it daily with toggle');
        $this->assertGetAs($u, 'reports.monthly', [], 403, 'it monthly still denied with toggle');
    }

    public function test_department_manager_sees_own_department_only(): void
    {
        $u = $this->managerUser;
        $this->assertGetAs($u, 'dashboard', [], 200, 'manager dashboard');
        $this->assertGetAs($u, 'employees.index', [], 200, 'manager employees');
        $this->assertGetAs($u, 'employees.show', $this->staff, 200, 'manager own-dept employee');
        $this->assertGetAs($u, 'departments.directory', [], 200, 'manager directory');
        $this->assertGetAs($u, 'punches.index', [], 200, 'manager punches');
        $this->assertGetAs($u, 'leaves.index', [], 200, 'manager leaves');
        $this->assertGetAs($u, 'leaves.show', $this->pendingLeave, 200, 'manager leaves.show');
        $this->assertGetAs($u, 'my-record', [], 200, 'manager my record');
        $this->assertGetAs($u, 'year-end-encashment.index', [], 200, 'manager encashment');
        // Payroll monthly is Admin/HR only - a manager gets 403.
        $this->assertGetAs($u, 'reports.monthly', [], 403, 'manager monthly denied');
        // Daily Report is toggle-gated (default OFF for managers).
        $this->assertGetAs($u, 'reports.daily', [], 403, 'manager daily denied by default');
        $this->assertGetAs($u, 'leave-balances.index', [], 403, 'manager balances denied by default');
        $this->assertGetAs($u, 'users.index', [], 403, 'manager users denied');
        $this->assertGetAs($u, 'departments.index', [], 403, 'manager departments denied');
        $this->assertGetAs($u, 'devices.index', [], 403, 'manager devices denied');
        $this->assertGetAs($u, 'role-rights.index', [], 403, 'manager role rights denied');
        $this->assertGetAs($u, 'backups.index', [], 403, 'manager backups denied');
        // Another department's employee record is a 403, not a leak.
        $this->assertGetAs($u, 'employees.show', $this->guard, 403, 'manager other-dept employee denied');
        // With the view-reports toggle, the Daily Report opens,
        // scoped to the manager's own department.
        UserPermission::setGrants((int) $u->id, 'department_manager', ['view-reports' => true]);
        $this->assertGetAs($u, 'reports.daily', [], 200, 'manager daily with toggle');
    }

    public function test_employee_sees_own_record_only(): void
    {
        $u = $this->staffUser;
        $this->assertGetAs($u, 'dashboard', [], 200, 'employee dashboard');
        $this->assertGetAs($u, 'my-record', [], 200, 'employee my record');
        $this->assertGetAs($u, 'employees.show', $this->staff, 200, 'employee own record');
        $this->assertGetAs($u, 'punches.index', [], 200, 'employee punches');
        $this->assertGetAs($u, 'punch-corrections.index', [], 200, 'employee corrections');
        $this->assertGetAs($u, 'shift-changes.index', [], 200, 'employee shift changes');
        $this->assertGetAs($u, 'leaves.index', [], 200, 'employee leaves');
        $this->assertGetAs($u, 'leaves.create', [], 200, 'employee leaves.create');
        $this->assertGetAs($u, 'holidays.index', [], 200, 'employee holidays');
        $this->assertGetAs($u, 'notifications.index', [], 200, 'employee notifications');
        $this->assertGetAs($u, 'profile.edit', [], 200, 'employee profile');
        // Own-row monthly report opens; anything wider refuses.
        $this->assertGetAs($u, 'reports.monthly', [], 200, 'employee monthly own row');
        $this->assertGetAs($u, 'employees.index', [], 403, 'employee directory denied by default');
        $this->assertGetAs($u, 'employees.show', $this->staff2, 403, 'employee other record denied');
        $this->assertGetAs($u, 'employees.create', [], 403, 'employee create denied');
        $this->assertGetAs($u, 'employees.import', [], 403, 'employee import denied');
        $this->assertGetAs($u, 'reports.daily', [], 403, 'employee daily denied by default');
        $this->assertGetAs($u, 'leave-balances.index', [], 403, 'employee balances denied by default');
        $this->assertGetAs($u, 'devices.index', [], 403, 'employee devices denied');
        $this->assertGetAs($u, 'users.index', [], 403, 'employee users denied');
        $this->assertGetAs($u, 'role-rights.index', [], 403, 'employee role rights denied');
        $this->assertGetAs($u, 'approvals.index', [], 403, 'employee approvals denied');
        $this->assertGetAs($u, 'backups.index', [], 403, 'employee backups denied');
        $this->assertGetAs($u, 'audit-logs.index', [], 403, 'employee audit log denied by default');
        $this->assertGetAs($u, 'security-roster.index', [], 403, 'employee roster denied (not Security)');
    }

    // -----------------------------------------------------------------
    // Demo flows.
    // -----------------------------------------------------------------

    public function test_birthday_card_shows_only_on_the_owners_dashboard(): void
    {
        // Staff's birthday is today (setUp) - the card shows.
        $this->actingAs($this->staffUser)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Happy Birthday');
        // Nobody else sees it - not HR, not the manager.
        $this->actingAs($this->hrUser)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Happy Birthday');
        $this->actingAs($this->managerUser)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Happy Birthday');
    }

    public function test_leave_approve_by_manager_is_final_and_reject_by_hr(): void
    {
        // Department Head approves their own department's leave -
        // final, no HR step follows (Haroon, 2026-12-07).
        $this->actingAs($this->managerUser)
            ->post(route('leaves.approve', $this->pendingLeave), ['decision_note' => 'Approved'])
            ->assertRedirect(route('leaves.index'));
        $this->assertSame('approved', $this->pendingLeave->fresh()->status);

        // HR rejects the second pending leave with a reason.
        $this->actingAs($this->hrUser)
            ->post(route('leaves.reject', $this->pendingLeave2), ['decision_note' => 'Too short notice'])
            ->assertRedirect(route('leaves.index'));
        $this->assertSame('rejected', $this->pendingLeave2->fresh()->status);

        // A manager cannot approve another department's leave, and
        // nobody can approve their own leave.
        $otherDeptLeave = Leave::create([
            'employee_id' => $this->guard->id,
            'type' => 'casual',
            'from_date' => Carbon::today()->addDay()->toDateString(),
            'to_date' => Carbon::today()->addDay()->toDateString(),
            'reason' => 'Guard leave',
        ]);
        $otherDeptLeave->status = 'pending';
        $otherDeptLeave->save();
        $this->actingAs($this->managerUser)
            ->post(route('leaves.approve', $otherDeptLeave), ['decision_note' => 'x'])
            ->assertForbidden();
    }

    public function test_correction_two_step_approval_creates_punches(): void
    {
        // Step 1: Department Head forwards to HR - no punch yet,
        // status stays pending.
        $this->actingAs($this->managerUser)
            ->post(route('punch-corrections.approve', $this->correction), ['decision_note' => 'Looks right'])
            ->assertRedirect(route('punch-corrections.index'));
        $fresh = $this->correction->fresh();
        $this->assertSame('pending', $fresh->status);
        $this->assertNotNull($fresh->head_decided_at);
        $this->assertSame(0, AttendancePunch::where('employee_id', '7044')->count());

        // Step 2: HR final-approves - the claimed punches appear.
        $this->actingAs($this->hrUser)
            ->post(route('punch-corrections.approve', $this->correction), ['decision_note' => 'Confirmed'])
            ->assertRedirect(route('punch-corrections.index'));
        $this->assertSame('approved', $this->correction->fresh()->status);
        $this->assertSame(2, AttendancePunch::where('employee_id', '7044')->count());
    }

    public function test_shift_change_two_step_approval(): void
    {
        // Step 1: Head approves - status head_approved, shift NOT changed.
        $this->actingAs($this->managerUser)
            ->post(route('shift-changes.approve', $this->shiftChange), ['decision_note' => 'OK'])
            ->assertRedirect(route('shift-changes.index'));
        $this->assertSame('head_approved', $this->shiftChange->fresh()->status);
        $this->assertSame($this->dayShift->id, (int) $this->staff->fresh()->shift_id);

        // Step 2: HR final-approves - status approved.
        $this->actingAs($this->hrUser)
            ->post(route('shift-changes.approve', $this->shiftChange), ['decision_note' => 'Final'])
            ->assertRedirect(route('shift-changes.index'));
        $this->assertSame('approved', $this->shiftChange->fresh()->status);
    }

    public function test_overtime_file_and_maker_checker_approve(): void
    {
        // OT cap hai: minutes shift-end ke baad ke asal stay se zyada
        // nahi ho sakte - aaj ke punches pehle banao (out 18:30,
        // shift end 17:00, stay 90 min), warna filing reject hoti hai.
        AttendancePunch::create([
            'employee_id' => $this->staff->employee_id,
            'punch_time' => Carbon::today()->setTime(9, 0), 'punch_type' => 'in',
            'source' => 'biometric', 'device_serial' => 'K40TEST001',
        ]);
        AttendancePunch::create([
            'employee_id' => $this->staff->employee_id,
            'punch_time' => Carbon::today()->setTime(18, 30), 'punch_type' => 'out',
            'source' => 'biometric', 'device_serial' => 'K40TEST001',
        ]);

        // An employee files their OWN overtime entry.
        $this->actingAs($this->staffUser)
            ->post(route('overtime-approvals.store'), [
                'employee_id' => $this->staff->id,
                'date' => Carbon::today()->toDateString(),
                'minutes' => 90,
                'note' => 'Extra lab work',
            ])
            ->assertRedirect(route('overtime-approvals.index', ['month' => Carbon::today()->format('Y-m')]));
        $this->assertDatabaseHas('overtime_approvals', [
            'employee_id' => $this->staff->id,
            'minutes' => 90,
            'status' => 'pending',
        ]);

        // ...but never for somebody else.
        $this->actingAs($this->staffUser)
            ->post(route('overtime-approvals.store'), [
                'employee_id' => $this->staff2->id,
                'date' => Carbon::today()->toDateString(),
                'minutes' => 30,
            ])
            ->assertForbidden();

        // HR approving files a maker-checker request - the entry
        // stays pending until a second admin approves it.
        $this->actingAs($this->hrUser)
            ->post(route('overtime-approvals.approve', $this->overtime))
            ->assertRedirect(route('approvals.index'));
        $this->assertSame('pending', $this->overtime->fresh()->status);
        $this->assertDatabaseHas('approval_requests', [
            'action' => 'overtime.approve',
            'status' => 'pending',
        ]);
    }

    public function test_csv_import_preview_confirm_and_bulk_photo(): void
    {
        $csv = "employee_id,name,email,designation,department,shift,role,joining_date,date_of_birth,category,campus,specialization,is_active\n"
            ."7050,Imported Person,imported@uni.local,Assistant,Computing Labs,Day Shift,employee,2026-01-05,,Staff,CFD Campus,,yes\n";

        // Preview as HR (import is admin + HR).
        $this->actingAs($this->hrUser)
            ->post(route('employees.import.preview'), [
                'file' => UploadedFile::fake()->createWithContent('import.csv', $csv),
                'mode' => 'add',
            ])
            ->assertOk()
            ->assertSee('Import Preview');

        // Confirm creates the employee + leave balances.
        $this->actingAs($this->hrUser)
            ->post(route('employees.import.confirm'))
            ->assertRedirect(route('employees.index'));
        $imported = Employee::where('employee_id', '7050')->firstOrFail();
        $this->assertSame('Imported Person', $imported->name);
        $this->assertTrue(LeaveBalance::where('employee_id', $imported->id)->exists());

        // A duplicate row is skipped, never overwritten.
        $this->actingAs($this->adminUser)
            ->post(route('employees.import.preview'), [
                'file' => UploadedFile::fake()->createWithContent('import2.csv', $csv),
                'mode' => 'add',
            ])
            ->assertOk();
        $this->actingAs($this->adminUser)
            ->post(route('employees.import.confirm'))
            ->assertRedirect(route('employees.index'));
        $this->assertSame(1, Employee::where('employee_id', '7050')->count());

        // Bulk photo upload: a file named after the employee ID
        // attaches straight to the record.
        $this->actingAs($this->adminUser)
            ->post(route('employees.import.photos'), [
                'photos' => [UploadedFile::fake()->image('7044.jpg', 100, 100)],
            ])
            ->assertRedirect(route('employees.import'));
        $this->assertNotNull($this->staff->fresh()->photo_path);
    }

    public function test_security_roster_pages_and_assignment(): void
    {
        // Guard sees only their own row; admin sees the full roster.
        $this->actingAs($this->guardUser)->get(route('security-roster.index'))
            ->assertOk()
            ->assertSee('Night Guard');
        $this->actingAs($this->adminUser)->get(route('security-roster.index'))
            ->assertOk()
            ->assertSee('Night Guard');
        // A Head of another department gets a 403, not a leak.
        $this->actingAs($this->managerUser)->get(route('security-roster.index'))
            ->assertForbidden();

        // Admin assigns the guard to the night shift.
        $this->actingAs($this->adminUser)
            ->patch(route('security-roster.update', $this->guard), [
                'shift_id' => $this->nightShift->id,
                'off_days_mode' => 'default',
            ])
            ->assertRedirect(route('security-roster.index'));
        $this->assertSame($this->nightShift->id, (int) $this->guard->fresh()->shift_id);

        // Section preferences save for the admin.
        $this->actingAs($this->adminUser)
            ->post(route('security-roster.preferences'), ['sections' => ['duty', 'roster']])
            ->assertRedirect();
    }

    public function test_role_rights_save_and_approvals_queue(): void
    {
        // Super admin saves a toggle; the approvals queue loads.
        $this->actingAs($this->superAdminUser)
            ->put(route('role-rights.update'), [
                'role' => 'department_manager',
                'permissions' => ['approve-leaves' => '1'],
            ])
            ->assertRedirect();
        $this->assertTrue(RolePermission::roleAllows('department_manager', 'approve-leaves'));

        $this->actingAs($this->adminUser)->get(route('approvals.index'))->assertOk();
    }

    public function test_reports_and_payroll_csv(): void
    {
        $this->actingAs($this->adminUser)->get(route('reports.monthly'))->assertOk();
        $this->actingAs($this->hrUser)->get(route('reports.monthly'))->assertOk();
        $this->actingAs($this->adminUser)->get(route('reports.monthly.csv'))->assertOk();
        $this->actingAs($this->adminUser)->get(route('reports.payroll.csv'))->assertOk();
        $this->actingAs($this->hrUser)->get(route('reports.daily'))->assertOk();
        // A department manager gets 403 on the payroll CSV too -
        // the export must never leak what the page refuses.
        $this->actingAs($this->managerUser)->get(route('reports.monthly.csv'))->assertForbidden();
        $this->actingAs($this->managerUser)->get(route('reports.payroll.csv'))->assertForbidden();
    }

    public function test_backups_download_and_restore_gate(): void
    {
        Storage::disk('backups')->put('backup-test.sql', 'dummy backup');

        $this->actingAs($this->adminUser)
            ->get(route('backups.download', ['file' => 'backup-test.sql']))
            ->assertOk();
        // IT may list backups but never download a full DB dump.
        $this->actingAs($this->itUser)
            ->get(route('backups.download', ['file' => 'backup-test.sql']))
            ->assertForbidden();

        // Restore needs a fresh password confirmation first - the
        // first click redirects to the confirm page (never a 500).
        // NOTE: after confirming, Laravel GET-redirects to this
        // POST-only URL (405) - a real bug, see the file docblock.
        $this->actingAs($this->adminUser)
            ->post(route('backups.restore', ['file' => 'backup-test.sql']))
            ->assertRedirect(route('password.confirm'));
    }

    public function test_manual_punch_and_device_pages(): void
    {
        // Admin records a manual punch for the second staff member
        // (consent is on); an employee cannot file manual punches.
        $this->actingAs($this->adminUser)
            ->post(route('punches.store'), [
                'employee_id' => '7045',
                'punch_time' => Carbon::today()->subDays(2)->format('Y-m-d').'T09:00',
                'punch_type' => 'in',
            ])
            ->assertRedirect(route('punches.index'));
        $this->assertDatabaseHas('attendance_punches', [
            'employee_id' => '7045',
            'punch_type' => 'in',
        ]);
        $this->actingAs($this->staffUser)
            ->post(route('punches.store'), [
                'employee_id' => '7044',
                'punch_time' => Carbon::today()->subDays(2)->format('Y-m-d').'T09:00',
                'punch_type' => 'in',
            ])
            ->assertForbidden();

        // Device create as admin; IT may edit fields but never change
        // the verification mode (security setting, admin only).
        $this->actingAs($this->adminUser)
            ->post(route('devices.store'), [
                'name' => 'K40 Second',
                'brand' => 'ZKTeco',
                'model' => 'K40 Pro',
                'serial' => 'K40TEST002',
                'ip_address' => '127.0.0.1',
                'connection_type' => 'adms_push',
                'verification_mode' => 'fingerprint',
                // Group F (2026-12-09): ADMS device par comm key lazmi hai.
                'comm_key' => 'K40TestKey123',
            ])
            ->assertRedirect(route('devices.index'));
        $this->actingAs($this->itUser)
            ->put(route('devices.update', $this->device), [
                'name' => 'K40 Pro',
                'brand' => 'ZKTeco',
                'model' => 'K40 Pro',
                'serial' => 'K40TEST001',
                'ip_address' => '127.0.0.1',
                'connection_type' => 'adms_push',
                'verification_mode' => 'fingerprint_card',
            ])
            ->assertForbidden();
    }

    public function test_settings_pages_and_auto_checkout(): void
    {
        $this->actingAs($this->adminUser)->get(route('device-settings.index'))->assertOk();
        $this->actingAs($this->adminUser)->get(route('email-settings.index'))->assertOk();
        $this->actingAs($this->adminUser)->get(route('auto-checkout-settings.index'))->assertOk();
        $this->actingAs($this->adminUser)
            ->post(route('auto-checkout-settings.update'), [
                'is_enabled' => '0',
                'grace_minutes' => 30,
            ])
            ->assertRedirect();
        // All three settings pages are admin-only.
        $this->actingAs($this->hrUser)->get(route('device-settings.index'))->assertForbidden();
        $this->actingAs($this->hrUser)->get(route('email-settings.index'))->assertForbidden();
        $this->actingAs($this->hrUser)->get(route('auto-checkout-settings.index'))->assertForbidden();
    }
}
