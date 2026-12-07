<?php

namespace Tests\Feature;

use App\Models\AttendancePunch;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Leave;
use App\Models\OvertimeApproval;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Payroll Export tests (Haroon, 2026-12-04): the monthly report IS
 * the payroll export - days/hours only, no salary. Only APPROVED
 * overtime counts; raw after-shift hours are shown as unapproved
 * (not counted). Access: Admin/HR everything, department manager
 * own department only, employee own row only, IT nothing (403).
 *
 * Run: php artisan test --filter=PayrollExportTest
 * (Uses the phpunit.xml SQLite in-memory database; never run against
 * the live database.)
 */
class PayrollExportTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptLabs;
    protected Department $deptIt;
    protected Shift $shift;
    protected Employee $adminEmployee;
    protected Employee $staffEmployee;
    protected Employee $itDeptEmployee;
    protected Employee $managerEmployee;
    protected Employee $itRoleEmployee;
    protected User $adminUser;
    protected User $staffUser;
    protected User $managerUser;
    protected User $itUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->deptLabs = Department::create(['name' => 'Computing Labs']);
        $this->deptIt = Department::create(['name' => 'IT Services']);
        $this->shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $this->adminEmployee = $this->makeEmployee('7001', 'Admin User', $this->deptLabs);
        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User', $this->deptLabs);
        $this->itDeptEmployee = $this->makeEmployee('7003', 'IT Dept User', $this->deptIt);
        $this->managerEmployee = $this->makeEmployee('7004', 'Manager User', $this->deptIt);
        $this->itRoleEmployee = $this->makeEmployee('7005', 'IT Role User', $this->deptLabs);

        $this->adminUser = $this->makeUser('admin@uni.local', $this->adminEmployee, 'super_admin');
        $this->staffUser = $this->makeUser('staff@uni.local', $this->staffEmployee, 'employee');
        $this->managerUser = $this->makeUser('manager@uni.local', $this->managerEmployee, 'department_manager');
        $this->itUser = $this->makeUser('it@uni.local', $this->itRoleEmployee, 'it');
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

    /**
     * A weekday (Mon–Fri) on or before today, in the current month if
     * one exists, else the last weekday of the previous month.
     * Returns [$monthString, Carbon $date].
     */
    protected function payrollWeekday(int $skip = 0): array
    {
        $date = Carbon::today();
        $found = 0;
        while ($date->dayOfWeekIso > 5) {
            $date->subDay();
        }
        while ($found < $skip) {
            $date->subDay();
            while ($date->dayOfWeekIso > 5) {
                $date->subDay();
            }
            $found++;
        }

        return [$date->format('Y-m'), $date->copy()];
    }

    protected function payrollCsv(User $user, string $month): array
    {
        $response = $this->actingAs($user)->get(route('reports.payroll.csv', ['month' => $month]));
        $response->assertOk();
        $lines = array_values(array_filter(array_map('trim', explode("\n", trim($response->streamedContent())))));
        $header = str_getcsv(array_shift($lines));
        $rows = [];
        foreach ($lines as $line) {
            $rows[] = array_combine($header, str_getcsv($line));
        }

        return [$header, $rows];
    }

    protected function rowFor(array $rows, string $code): ?array
    {
        foreach ($rows as $row) {
            if (($row['Employee ID'] ?? null) === $code) {
                return $row;
            }
        }

        return null;
    }

    public function test_admin_payroll_csv_has_payroll_columns_and_all_rows(): void
    {
        [$month] = $this->payrollWeekday();

        [$header, $rows] = $this->payrollCsv($this->adminUser, $month);

        $this->assertContains('Half Days', $header);
        $this->assertContains('OT Hours (Approved)', $header);
        $this->assertContains('OT Hours (Unapproved - Not Counted)', $header);
        $this->assertContains('Total Hours (Gross)', $header);
        $this->assertContains('Effective Hours', $header);
        $this->assertNotNull($this->rowFor($rows, '7001'));
        $this->assertNotNull($this->rowFor($rows, '7002'));
        $this->assertNotNull($this->rowFor($rows, '7003'));

        // Master Report 10: every payroll export is audit-logged
        // BEFORE streaming (ReportController::exportCsv) - who
        // exported which month/scope - so a leaked CSV is traceable.
        $exported = AuditLog::where('action', 'payroll.exported')->get();
        $this->assertCount(1, $exported);
        $this->assertSame($month, $exported->first()->new_values['month'] ?? null);
    }

    /**
     * L-1 (2026-12-07): monthly HTML page aur payroll CSV export EK
     * hi rule rakhte hain - department manager dono par 403 pata
     * hai. Pehle ye test CSV par 200 + own-department rows expect
     * karta tha, jabke monthly page 403 deta tha - wahi payroll
     * data export se nikal jata tha jo screen par nahi dikhta tha.
     * Stricter rule rakha hai (403), access widen nahi kiya.
     */
    public function test_department_manager_forbidden_on_payroll_page_and_csv(): void
    {
        [$month] = $this->payrollWeekday();

        $this->actingAs($this->managerUser)->get(route('reports.monthly', ['month' => $month]))->assertForbidden();
        $this->actingAs($this->managerUser)->get(route('reports.payroll.csv', ['month' => $month]))->assertForbidden();
    }

    public function test_employee_sees_only_own_row(): void
    {
        [$month] = $this->payrollWeekday();

        [$header, $rows] = $this->payrollCsv($this->staffUser, $month);

        $this->assertCount(1, $rows);
        $this->assertSame('7002', $rows[0]['Employee ID']);
    }

    public function test_it_cannot_view_payroll(): void
    {
        [$month] = $this->payrollWeekday();

        $this->actingAs($this->itUser)->get(route('reports.monthly', ['month' => $month]))->assertForbidden();
        $this->actingAs($this->itUser)->get(route('reports.payroll.csv', ['month' => $month]))->assertForbidden();
    }

    public function test_approved_ot_counts_and_unapproved_does_not(): void
    {
        [$month, $date] = $this->payrollWeekday();
        $day = $date->toDateString();

        // Staff works 09:00 → 19:00: 2h raw after-shift OT (end 17:00).
        AttendancePunch::create(['employee_id' => '7002', 'punch_time' => $day.' 09:00:00', 'punch_type' => 'in', 'source' => 'biometric']);
        AttendancePunch::create(['employee_id' => '7002', 'punch_time' => $day.' 19:00:00', 'punch_type' => 'out', 'source' => 'biometric']);

        // Only 60 of those 120 minutes are APPROVED.
        $approvedOt = OvertimeApproval::create([
            'employee_id' => $this->staffEmployee->id,
            'date' => $day,
            'minutes' => 60,
        ]);
        // 'status' / decided_* are NOT mass-assignable (OvertimeApproval::
        // $fillable) - explicit assignment only. Passing them in
        // create() SILENTLY drops them (commit 1ee70997's failure):
        // the row would stay 'pending' (DB default) and
        // ReportController::compute() would find no approved OT.
        $approvedOt->status = 'approved';
        $approvedOt->decided_by = $this->adminUser->id;
        $approvedOt->decided_at = now();
        $approvedOt->save();

        [$header, $rows] = $this->payrollCsv($this->adminUser, $month);
        $row = $this->rowFor($rows, '7002');

        $this->assertNotNull($row);
        $this->assertSame('1', $row['OT Hours (Approved)']);
        $this->assertSame('1', $row['OT Hours (Unapproved - Not Counted)']);
        $this->assertSame('10', $row['Total Hours (Gross)']);
        $this->assertSame('10', $row['Effective Hours']);
    }

    public function test_pending_ot_counts_as_unapproved_only(): void
    {
        [$month, $date] = $this->payrollWeekday();
        $day = $date->toDateString();

        AttendancePunch::create(['employee_id' => '7002', 'punch_time' => $day.' 09:00:00', 'punch_type' => 'in', 'source' => 'biometric']);
        AttendancePunch::create(['employee_id' => '7002', 'punch_time' => $day.' 18:00:00', 'punch_type' => 'out', 'source' => 'biometric']);

        // 60 min recorded but still PENDING - must not count.
        $pendingOt = OvertimeApproval::create([
            'employee_id' => $this->staffEmployee->id,
            'date' => $day,
            'minutes' => 60,
        ]);
        // 'status' is NOT mass-assignable (OvertimeApproval::
        // $fillable) - explicit assignment only ('pending' is also
        // the DB default; the assignment is the auditable intent,
        // same pattern as OvertimeApprovalController::store()).
        $pendingOt->status = 'pending';
        $pendingOt->save();

        [$header, $rows] = $this->payrollCsv($this->adminUser, $month);
        $row = $this->rowFor($rows, '7002');

        $this->assertNotNull($row);
        $this->assertSame('0', $row['OT Hours (Approved)']);
        $this->assertSame('1', $row['OT Hours (Unapproved - Not Counted)']);
    }

    public function test_half_day_leave_counts_in_half_days_column(): void
    {
        [$month, $date] = $this->payrollWeekday();
        $day = $date->toDateString();

        $leave = Leave::create([
            'employee_id' => $this->staffEmployee->id,
            'type' => 'casual',
            'from_date' => $day,
            'to_date' => $day,
            'reason' => 'Half day test',
            'half_day' => true,
        ]);
        // Status is not mass-assignable - explicit assignment only.
        $leave->status = 'approved';
        $leave->save();

        [$header, $rows] = $this->payrollCsv($this->adminUser, $month);
        $row = $this->rowFor($rows, '7002');

        $this->assertNotNull($row);
        $this->assertSame('1', $row['Half Days']);
        $this->assertSame('0.5', $row['Casual Leave']);
    }

    public function test_payroll_csv_has_no_salary_columns(): void
    {
        [$month] = $this->payrollWeekday();

        [$header, $rows] = $this->payrollCsv($this->adminUser, $month);

        $joined = strtolower(implode(',', $header));
        $this->assertStringNotContainsString('salary', $joined);
        $this->assertStringNotContainsString('rate', $joined);
        $this->assertStringNotContainsString('amount', $joined);
        $this->assertStringNotContainsString('pay ', $joined);
    }
}
