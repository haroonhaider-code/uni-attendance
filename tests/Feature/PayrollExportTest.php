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
 * Payroll Export tests (Haroon, 2026-12-04): monthly report HI payroll export hai —
 * sirf din/ghante, salary nahi. Sirf APPROVED overtime gina jata hai;
 * shift ke baad ke kachche (raw) ghante unapproved dikhaye jate hain
 * (gine nahi jate). Access: Admin/HR sab kuch, department manager sirf
 * apna department, employee sirf apni row, IT kuch nahi (403).
 *
 * Run: php artisan test --filter=PayrollExportTest
 * (phpunit.xml wali SQLite in-memory database use hoti hai;
 * live database par kabhi nahi chalana.)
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
        // Role mass-assignable nahi hai — alag se (explicitly) set karna parta hai.
        $user->role = $role;
        $user->save();

        return $user->fresh();
    }

    /**
     * Aaj ya us se pehle ka ek weekday (Mon–Fri) — is mahine ka ho to wahi,
     * warna pichle mahine ka aakhri weekday.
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
    // Yeh test check karta hai ke Admin ki payroll CSV mein sahi columns hon (Half Days, OT Approved/Unapproved, Total/Effective Hours) aur saare employees ki rows hon; har export audit log mein likha jaye taake leak hone par pata chal sake kis ne kab export kiya.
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

        // Master Report 10: har payroll export streaming se PEHLE audit log mein likha jata hai
        // (ReportController::exportCsv) — kis ne kis mahine/scope ka export kiya —
        // taake leak hone wali CSV ka pata chal sake (audit export se pehle hota hai, baad mein nahi).
        $exported = AuditLog::where('action', 'payroll.exported')->get();
        $this->assertCount(1, $exported);
        $this->assertSame($month, $exported->first()->new_values['month'] ?? null);
    }
    // Yeh test check karta hai ke department manager payroll CSV mein sirf apne department (IT Services) ki rows dekhe — doosre department ki rows bilkul na dikhein.
    public function test_department_manager_sees_only_own_department(): void
    {
        [$month] = $this->payrollWeekday();

        [$header, $rows] = $this->payrollCsv($this->managerUser, $month);

        $this->assertNotNull($this->rowFor($rows, '7003')); // IT Services
        $this->assertNotNull($this->rowFor($rows, '7004')); // IT Services
        $this->assertNull($this->rowFor($rows, '7001')); // Computing Labs
        $this->assertNull($this->rowFor($rows, '7002')); // Computing Labs
    }
    // Yeh test check karta hai ke employee payroll CSV mein sirf apni ek row dekhe — apni hi Employee ID (7002).
    public function test_employee_sees_only_own_row(): void
    {
        [$month] = $this->payrollWeekday();

        [$header, $rows] = $this->payrollCsv($this->staffUser, $month);

        $this->assertCount(1, $rows);
        $this->assertSame('7002', $rows[0]['Employee ID']);
    }
    // Yeh test check karta hai ke IT role ko payroll bilkul na dikhe — monthly report bhi 403, CSV bhi 403.
    public function test_it_cannot_view_payroll(): void
    {
        [$month] = $this->payrollWeekday();

        $this->actingAs($this->itUser)->get(route('reports.monthly', ['month' => $month]))->assertForbidden();
        $this->actingAs($this->itUser)->get(route('reports.payroll.csv', ['month' => $month]))->assertForbidden();
    }
    // Yeh test check karta hai ke sirf APPROVED overtime gina jaye: 09:00–19:00 kaam (2 ghante raw OT), 60 minute approved = 1 ghanta approved OT, baqi 1 ghanta unapproved (gina nahi jata).
    public function test_approved_ot_counts_and_unapproved_does_not(): void
    {
        [$month, $date] = $this->payrollWeekday();
        $day = $date->toDateString();

        // Staff ne 09:00 se 19:00 kaam kiya: shift end (17:00) ke baad 2 ghante raw OT.
        AttendancePunch::create(['employee_id' => '7002', 'punch_time' => $day.' 09:00:00', 'punch_type' => 'in', 'source' => 'biometric']);
        AttendancePunch::create(['employee_id' => '7002', 'punch_time' => $day.' 19:00:00', 'punch_type' => 'out', 'source' => 'biometric']);

        // Un 120 minute mein se sirf 60 minute APPROVED hain.
        $approvedOt = OvertimeApproval::create([
            'employee_id' => $this->staffEmployee->id,
            'date' => $day,
            'minutes' => 60,
        ]);
        // 'status' / decided_* are NOT mass-assignable (OvertimeApproval::
        // $fillable) — explicit assignment only. Passing them in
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
    // Yeh test check karta hai ke PENDING overtime bilkul na gina jaye — approved 0, unapproved mein 1 ghanta.
    public function test_pending_ot_counts_as_unapproved_only(): void
    {
        [$month, $date] = $this->payrollWeekday();
        $day = $date->toDateString();

        AttendancePunch::create(['employee_id' => '7002', 'punch_time' => $day.' 09:00:00', 'punch_type' => 'in', 'source' => 'biometric']);
        AttendancePunch::create(['employee_id' => '7002', 'punch_time' => $day.' 18:00:00', 'punch_type' => 'out', 'source' => 'biometric']);

        // 60 minute darj hain lekin abhi PENDING hain — gine nahi jane chahiye.
        $pendingOt = OvertimeApproval::create([
            'employee_id' => $this->staffEmployee->id,
            'date' => $day,
            'minutes' => 60,
        ]);
        // 'status' is NOT mass-assignable (OvertimeApproval::
        // $fillable) — explicit assignment only ('pending' is also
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
    // Yeh test check karta hai ke approved half-day leave Half Days column mein 1 aur Casual Leave mein 0.5 gini jaye.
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
        // Status mass-assignable nahi hai — alag se (explicitly) set karna parta hai.
        $leave->status = 'approved';
        $leave->save();

        [$header, $rows] = $this->payrollCsv($this->adminUser, $month);
        $row = $this->rowFor($rows, '7002');

        $this->assertNotNull($row);
        $this->assertSame('1', $row['Half Days']);
        $this->assertSame('0.5', $row['Casual Leave']);
    }
    // Yeh test check karta hai ke payroll CSV mein salary se mutaliq koi column na ho — na salary, na rate, na amount, na pay.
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
