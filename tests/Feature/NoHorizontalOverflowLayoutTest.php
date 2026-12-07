<?php

namespace Tests\Feature;

use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Device;
use App\Models\Employee;
use App\Models\OvertimeApproval;
use App\Models\Shift;
use App\Models\ShiftChangeRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * No horizontal scrollbar anywhere (Haroon, 2026-12-07): tables that
 * were wider than the card - Monthly Report (17 columns), Devices (12),
 * Shifts (11), Punches (10), Employees (8), Daily Report (8) - plus
 * Shift Changes and Overtime Approvals, whose Approve/Reject forms were
 * crammed into the last table cell. Naya layout: columns merged (pehle
 * wale leaves/corrections pattern), px-4 padding, aur decision forms
 * Decide panel row mein. Ye tests merged columns aur Decide buttons
 * check karte hain.
 *
 * Run: php artisan test --filter=NoHorizontalOverflowLayoutTest
 * (Uses the phpunit.xml SQLite in-memory database; never run against
 * the live database.)
 */
class NoHorizontalOverflowLayoutTest extends TestCase
{
    use RefreshDatabase;

    protected Department $dept;
    protected Shift $shift;
    protected Shift $altShift;
    protected Employee $staffEmployee;
    protected User $adminUser;
    protected User $hrUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dept = Department::create(['name' => 'Computing Labs']);
        $this->shift = Shift::create([
            'name' => 'Day Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);
        $this->altShift = Shift::create([
            'name' => 'Night Shift',
            'start_time' => '20:00', 'late_time' => '21:00',
            'min_exit_time' => '02:00', 'end_time' => '04:00',
            'is_night_shift' => true,
        ]);

        $adminEmployee = $this->makeEmployee('7001', 'Admin User');
        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User');

        $this->adminUser = $this->makeUser('admin@uni.local', $adminEmployee, 'super_admin');
        $this->hrUser = $this->makeUser('hr@uni.local', $this->makeEmployee('7005', 'HR User'), 'hr');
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

    /** Monthly Report: 17 columns the, ab 11 hain - Department, Leave aur OT merge. */
    public function test_monthly_report_has_merged_columns(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('reports.monthly'));

        $response->assertOk();
        $response->assertDontSee('>Department</th>', false);
        $response->assertDontSee('Working Days (days)');
        $response->assertDontSee('OT Approved (h)');
        $response->assertDontSee('>Total Hours</th>', false);
        $response->assertSee('Leave (days)');
        $response->assertSee('OT (h)');
        $response->assertSee('>Hours</th>', false);
    }

    /** Devices: 12 columns the, ab 7 hain - Brand/Model aur Serial/IP/Port merge. */
    public function test_devices_has_merged_columns(): void
    {
        Device::create([
            'name' => 'Main Gate K40', 'brand' => 'ZKTeco', 'model' => 'K40 Pro',
            'serial' => 'K40-001', 'ip_address' => '192.168.1.20', 'port' => 4370,
            'connection_type' => 'adms_push', 'is_active' => true,
        ]);

        $response = $this->actingAs($this->adminUser)->get(route('devices.index'));

        $response->assertOk();
        $response->assertDontSee('>Brand</th>', false);
        $response->assertDontSee('>Serial</th>', false);
        $response->assertDontSee('>IP Address</th>', false);
        $response->assertSee('>Device</th>', false);
        $response->assertSee('>Network</th>', false);
        $response->assertSeeText('K40 Pro');
        $response->assertSeeText('192.168.1.20 : 4370');
    }

    /** Shifts: 11 columns the, ab 8 hain - Start/Late/Exit/End ek Hours column mein. */
    public function test_shifts_has_merged_columns(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('shifts.index'));

        $response->assertOk();
        $response->assertDontSee('>Start</th>', false);
        $response->assertDontSee('>Late after</th>', false);
        $response->assertDontSee('>End</th>', false);
        $response->assertSee('>Hours</th>', false);
        $response->assertSeeText('09:00 - 17:00');
        $response->assertSeeText('Late after 10:00');
    }

    /** Punches: 10 columns the, ab 7 hain - Department, Type/Late, Serial aur Verification merge. */
    public function test_punches_has_merged_columns(): void
    {
        Device::create([
            'name' => 'Main Gate K40', 'brand' => 'ZKTeco', 'model' => 'K40 Pro',
            'serial' => 'K40-001', 'ip_address' => '192.168.1.20', 'port' => 4370,
            'connection_type' => 'adms_push', 'is_active' => true,
        ]);
        AttendancePunch::create([
            'employee_id' => $this->staffEmployee->employee_id,
            'punch_time' => '2026-12-07 09:00:00', 'punch_type' => 'in',
            'source' => 'biometric', 'device_serial' => 'K40-001',
        ]);

        $response = $this->actingAs($this->hrUser)->get(route('punches.index'));

        $response->assertOk();
        $response->assertDontSee('>Department</th>', false);
        $response->assertDontSee('>Device Serial</th>', false);
        $response->assertDontSee('>Late / Early</th>', false);
        $response->assertSee('>Punch</th>', false);
        $response->assertSeeText('K40-001');
        $response->assertSeeText('On time');
    }

    /** Employees: 8 columns the, ab 6 hain - Department aur Campus merge. */
    public function test_employees_has_merged_columns(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('employees.index'));

        $response->assertOk();
        $response->assertDontSee('>Department</th>', false);
        $response->assertDontSee('>Campus</th>', false);
        $response->assertSeeText('Computing Labs');
        $response->assertSeeText('CFD Campus');
        $response->assertSeeText('ID 7002');
    }

    /** Daily Report: 8 columns the, ab 7 hain - Department employee line mein. */
    public function test_daily_report_has_merged_columns(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('reports.daily', ['date' => '2026-12-07']));

        $response->assertOk();
        $response->assertDontSee('>Department</th>', false);
        $response->assertSeeText('Computing Labs');
    }

    /** Shift Changes: 7 columns the, ab 5 hain - Decide panel row mein faisla hota hai. */
    public function test_shift_changes_has_decide_panel(): void
    {
        $change = ShiftChangeRequest::create([
            'employee_id' => $this->staffEmployee->id,
            'from_shift_id' => $this->shift->id,
            'to_shift_id' => $this->altShift->id,
            'effective_from' => '2026-12-08',
            'reason' => 'Need evening shift.',
        ]);
        $change->status = 'pending';
        $change->save();

        $response = $this->actingAs($this->hrUser)->get(route('shift-changes.index'));

        $response->assertOk();
        $response->assertDontSee('>Effective From</th>', false);
        $response->assertDontSee('>Status</th>', false);
        $response->assertSeeText('Decide');
        $response->assertSeeText('Awaiting head approval');
        $response->assertSeeText('Day Shift');
        $response->assertSeeText('Night Shift');
        $response->assertSeeText('From 08 Dec 2026');
    }

    /** Overtime: 7 columns the, ab 5 hain - Decide panel row mein faisla hota hai. */
    public function test_overtime_has_decide_panel(): void
    {
        $ot = OvertimeApproval::create([
            'employee_id' => $this->staffEmployee->id,
            'date' => '2026-12-07',
            'minutes' => 90,
            'note' => 'Month-end closing.',
        ]);
        $ot->status = 'pending';
        $ot->save();

        $response = $this->actingAs($this->adminUser)->get(route('overtime-approvals.index'));

        $response->assertOk();
        $response->assertDontSee('>Decided By</th>', false);
        $response->assertDontSee('>Hours</th>', false);
        $response->assertSeeText('Decide');
        $response->assertSeeText('Awaiting decision');
        $response->assertSeeText('07 Dec 2026');
    }
}
