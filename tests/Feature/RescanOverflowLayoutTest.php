<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\AttendancePunch;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Device;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveEncashmentSetting;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Rescan 2026-12-08 (Haroon: full review, fix everything): the
 * 2026-12-07 scan called several pages clean, but Haroon's live
 * screenshots proved that list is NOT proof - markup aur content
 * width khud check ki gayi. Is file mein har page jo is round mein
 * fix hua, us ka restructured layout check hota hai: merged
 * columns, chhota text, aur koi stray visible text nahi.
 *
 * Scope: Devices, Monthly Report, Punches, Audit Log, Users,
 * Leave Balances, Encashment, Employee Record (Weekly + My Month),
 * Approvals, Notifications, Shift Change form, Device Edit,
 * Ingestion Status, Reset Password. Dashboards, 5 long-text
 * settings pages aur Leaves/Corrections/Shift Changes/Overtime
 * index views is round mein nahi hain - woh doosre agents ke
 * paas hain.
 *
 * Run: php artisan test --filter=RescanOverflowLayoutTest
 * (Uses the phpunit.xml SQLite in-memory database; never run against
 * the live database.)
 */
class RescanOverflowLayoutTest extends TestCase
{
    use RefreshDatabase;

    protected Department $dept;
    protected Shift $shift;
    protected Employee $staffEmployee;
    protected User $adminUser;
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
        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User');

        $this->adminUser = $this->makeUser('admin@uni.local', $adminEmployee, 'super_admin');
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

    protected function makeDevice(): Device
    {
        return Device::create([
            'name' => 'Main Gate K40', 'brand' => 'ZKTeco', 'model' => 'K40 Pro',
            'serial' => 'K40-001', 'ip_address' => '192.168.1.20', 'port' => 4370,
            'connection_type' => 'adms_push', 'is_active' => true,
        ]);
    }

    /** Devices: 7 columns the, ab 6 hain - Connection Network cell mein merge. */
    public function test_devices_connection_merged_into_network(): void
    {
        // Khaali page par empty-state colspan 6 hona chahiye.
        $empty = $this->actingAs($this->adminUser)->get(route('devices.index'));
        $empty->assertOk();
        $empty->assertSee('colspan="6"', false);
        $empty->assertDontSee('colspan="7"', false);

        $this->makeDevice();

        $response = $this->actingAs($this->adminUser)->get(route('devices.index'));

        $response->assertOk();
        $response->assertDontSee('>Connection</th>', false);
        $response->assertSee('>Network</th>', false);
        $response->assertSeeText('ADMS push');
        $response->assertSeeText('192.168.1.20 : 4370');
    }

    /** Devices: duplicate explainer aur lamba Never text khatam. */
    public function test_devices_no_duplicate_explainer_or_long_never_text(): void
    {
        $this->makeDevice();

        $response = $this->actingAs($this->adminUser)->get(route('devices.index'));

        $response->assertOk();
        $response->assertDontSee('How status works');
        $response->assertDontSee('Never - no punch has ever been received from this device');
        $response->assertSeeText('Config check only');
    }

    /** Monthly Report: lamba calculation paragraph chhota. UX review 2026-12-12: cells standard px-4, phone par cards. */
    public function test_monthly_report_short_calculation_text_and_tight_cells(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('reports.monthly'));

        $response->assertOk();
        $response->assertDontSee('baseline working days');
        $response->assertDontSee('shown for transparency and NOT counted');
        $response->assertSee('OT (Approved) = Admin/HR-approved overtime only');
        $response->assertSee('px-4 py-3', false);
    }

    /** Punches: UX review 2026-12-12: cells standard px-4, phone par secondary columns chhupte hain. */
    public function test_punches_table_uses_tight_padding(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('punches.index'));

        $response->assertOk();
        $response->assertSee('px-4 py-3', false);
        $response->assertSee('>Punch</th>', false);
    }

    /** Audit Log: 6 columns the, ab 5 hain - IP When cell mein merge. */
    public function test_audit_log_ip_merged_into_when_cell(): void
    {
        // Khaali page par empty-state colspan 5 hona chahiye.
        $empty = $this->actingAs($this->adminUser)->get(route('audit-logs.index'));
        $empty->assertOk();
        $empty->assertSee('colspan="5"', false);
        $empty->assertDontSee('colspan="6"', false);

        // user_id is NOT mass-assignable (model rule) - explicit assignment.
        $log = new AuditLog();
        $log->fill([
            'action' => 'employee.created',
            'auditable_type' => Employee::class,
            'auditable_id' => $this->staffEmployee->id,
            'old_values' => [],
            'new_values' => ['name' => 'Staff User'],
            'ip_address' => '192.168.1.5',
        ]);
        $log->user_id = $this->adminUser->id;
        $log->save();

        $response = $this->actingAs($this->adminUser)->get(route('audit-logs.index'));

        $response->assertOk();
        $response->assertDontSee('>IP</th>', false);
        $response->assertSeeText('IP 192.168.1.5');
    }

    /** Audit Log: date helper ek chhoti line hai. */
    public function test_audit_log_date_helper_is_short(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('audit-logs.index'));

        $response->assertOk();
        $response->assertDontSee('Date filters combine');
        $response->assertSeeText('Date must fall inside the From-To range');
    }

    /** Users: lamba "Login only..." cell chhota, cells px-4. */
    public function test_users_unlinked_label_is_short(): void
    {
        User::factory()->create([
            'name' => 'Login Only', 'email' => 'login-only@uni.local', 'employee_id' => null,
        ]);

        $response = $this->actingAs($this->adminUser)->get(route('users.index'));

        $response->assertOk();
        $response->assertDontSee('Login only (not linked to an employee)');
        $response->assertSeeText('Not linked');
        $response->assertSee('px-4 py-3', false);
    }

    /** Leave Balances: toota hua comment visible text nahi banta, helper duplicate nahi. */
    public function test_leave_balances_no_stray_comment_text_or_duplicate_helper(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('leave-balances.index'));

        $response->assertOk();
        $response->assertDontSee('clearly labelled, READ-ONLY');
        $response->assertDontSee('no Create /');
        $this->assertSame(
            1,
            substr_count($response->getContent(), 'Only entitled days can be changed here')
        );
    }

    /** Leave Balances: "Create with X days" button chhota - "Create". */
    public function test_leave_balances_create_button_is_short(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('leave-balances.index'));

        $response->assertOk();
        $response->assertDontSee('Create with 15 days');
        $response->assertDontSee('Create with 10 days');
        $response->assertSeeText('Not saved yet');
    }

    /** Encashment ON: lamba explainer chhota, table px-3. */
    public function test_encashment_on_state_short_text_and_tight_cells(): void
    {
        $year = Carbon::now()->year;
        LeaveEncashmentSetting::create([
            'year' => $year, 'is_enabled' => true,
            'encashable_types' => ['earned'], 'max_encashable_days' => 5,
            'rate_per_day' => 1000,
        ]);
        LeaveBalance::create([
            'employee_id' => $this->staffEmployee->id, 'year' => $year,
            'type' => 'earned', 'entitled' => 10, 'used' => 0,
        ]);

        $response = $this->actingAs($this->adminUser)->get(route('year-end-encashment.index', ['year' => $year]));

        $response->assertOk();
        $response->assertDontSee('never guessed from salary');
        $response->assertDontSee('The earned carry is still granted in full');
        $response->assertSee('Encashment report - '.$year.' (ON)');
        $response->assertSee('px-4 py-3', false);
    }

    /** Employee Record Weekly: 7 columns the, ab 5 hain - status time cell mein. */
    public function test_employee_weekly_report_status_merged_into_time_cells(): void
    {
        // Punch ka device_serial FK hai - device pehle banao.
        $this->makeDevice();

        AttendancePunch::create([
            'employee_id' => $this->staffEmployee->employee_id,
            'punch_time' => Carbon::today()->setTime(9, 0), 'punch_type' => 'in',
            'source' => 'biometric', 'device_serial' => 'K40-001',
        ]);
        AttendancePunch::create([
            'employee_id' => $this->staffEmployee->employee_id,
            'punch_time' => Carbon::today()->setTime(17, 0), 'punch_type' => 'out',
            'source' => 'biometric', 'device_serial' => 'K40-001',
        ]);

        $response = $this->actingAs($this->staffUser)->get(route('employees.show', $this->staffEmployee));

        $response->assertOk();
        $response->assertDontSee('>Check-in Time</th>', false);
        $response->assertDontSee('>Check-in Status</th>', false);
        $response->assertDontSee('>Check-out Time</th>', false);
        $response->assertDontSee('>Check-out Status</th>', false);
        $response->assertSee('>Check-in</th>', false);
        $response->assertSee('>Check-out</th>', false);
    }

    /** Employee Record My Month: 7 columns the, ab 6 hain - OT Working Hours mein. */
    public function test_employee_my_month_ot_merged_into_working_hours(): void
    {
        // Punch ka device_serial FK hai - device pehle banao.
        $this->makeDevice();

        AttendancePunch::create([
            'employee_id' => $this->staffEmployee->employee_id,
            'punch_time' => Carbon::today()->setTime(9, 0), 'punch_type' => 'in',
            'source' => 'biometric', 'device_serial' => 'K40-001',
        ]);
        AttendancePunch::create([
            'employee_id' => $this->staffEmployee->employee_id,
            'punch_time' => Carbon::today()->setTime(17, 0), 'punch_type' => 'out',
            'source' => 'biometric', 'device_serial' => 'K40-001',
        ]);

        $response = $this->actingAs($this->staffUser)->get(route('employees.show', $this->staffEmployee));

        $response->assertOk();
        $response->assertDontSee('>OT Hours</th>', false);
        $response->assertSee('>Working Hours</th>', false);
        $response->assertSeeText('OT 0 h');
    }

    /** Approvals: "Recently decided" line ab do chhoti lines hain - note alag. */
    public function test_approvals_decided_note_is_on_its_own_line(): void
    {
        // requester_id / status fillable NAHI hain (M-11) - new +
        // explicit assignment + save, warna insert NOT NULL par girta hai.
        $request = new ApprovalRequest([
            'action' => 'employee.delete',
            'description' => 'Delete employee Staff User.',
            'decision_note' => 'Checked, no pending leaves.',
        ]);
        $request->requester_id = $this->hrUserId();
        $request->approver_id = $this->adminUser->id;
        $request->status = 'approved';
        $request->decided_at = Carbon::now();
        $request->save();

        $response = $this->actingAs($this->adminUser)->get(route('approvals.index'));

        $response->assertOk();
        $response->assertSeeText('Note: Checked, no pending leaves.');
        $response->assertDontSee('on '.Carbon::now()->format('d M Y, h:i A').' · Checked, no pending leaves.');
    }

    /** Notifications: header subtitle ka duplicate card mein nahi. */
    public function test_notifications_no_duplicate_subtitle(): void
    {
        $response = $this->actingAs($this->staffUser)->get(route('notifications.index'));

        $response->assertOk();
        // Header subtitle ek dafa - empty-state wali line alag jumla hai.
        $this->assertSame(
            1,
            substr_count($response->getContent(), 'Leave decisions and device alerts, in one place.')
        );
        $response->assertSeeText('No email is sent while SMTP is off.');
    }

    /** Shift Change form: approval wali line sirf ek dafa - header mein. */
    public function test_shift_change_create_no_duplicate_approval_line(): void
    {
        $response = $this->actingAs($this->staffUser)->get(route('shift-changes.create'));

        $response->assertOk();
        $this->assertSame(
            1,
            substr_count($response->getContent(), 'final approval changes your shift')
        );
    }

    /** Device Edit: lambi paragraphs chhoti, "(stub)" label khatam. */
    public function test_device_edit_short_text_and_no_stub_label(): void
    {
        $device = $this->makeDevice();

        $response = $this->actingAs($this->adminUser)->get(route('devices.edit', $device));

        $response->assertOk();
        $response->assertDontSee('Ingestion status (stub)');
        $response->assertSeeText('Ingestion status');
        $response->assertDontSee('Admin + IT are alerted once per episode');
        $response->assertDontSee('the key itself is never saved or shown again');
        $response->assertDontSee('If you tested the device by hand on site');
    }

    /** Ingestion Status: ADMS paragraph chhota, firmware wali line khatam. */
    public function test_ingestion_status_short_adms_text(): void
    {
        $device = $this->makeDevice();

        $response = $this->actingAs($this->adminUser)->get(route('devices.ingestion-status', $device));

        $response->assertOk();
        $response->assertDontSee('fixed in the firmware');
        $response->assertDontSee('a punch is accepted only within that many minutes');
        $response->assertSeeText('ADMS ingestion is live');
    }

    /** Reset Password: 3-jumla header ab 2 chhoti lines. */
    public function test_reset_password_header_is_short(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('users.reset-password', $this->staffUser));

        $response->assertOk();
        $response->assertDontSee('They must set their own password on next login');
        $response->assertSeeText('it is never shown again.');
    }

    protected function hrUserId(): int
    {
        $hrEmployee = $this->makeEmployee('7005', 'HR User');
        $hr = $this->makeUser('hr@uni.local', $hrEmployee, 'hr');

        return $hr->id;
    }
}
