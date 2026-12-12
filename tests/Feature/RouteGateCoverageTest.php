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
use App\Models\RoleTemplate;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Route / gate coverage tests - one test per role.
 *
 * Every route in routes/web.php is exercised for every role
 * (admin, super_admin, hr, it, department_manager, employee):
 * allowed routes must NOT return 403, forbidden routes MUST return 403.
 *
 * The expected allow/deny table is the permission matrix in
 * workspace/goals/university-biometric-attendance-system/files/security-audit/permission-matrix.md
 * (built by static read of routes/web.php, all controllers and the 30
 * gates in AppServiceProvider, main @ c6ba8a0b). If a test here fails,
 * either the code or the matrix is wrong - check the code first.
 *
 * Conventions copied from LeaveBusinessLogicTest / PayrollExportTest:
 * RefreshDatabase (phpunit.xml SQLite in-memory), actingAs() per role,
 * makeEmployee()/makeUser() helpers (role is NOT mass-assignable -
 * explicit assignment only), route() helpers for URLs.
 *
 * Dates are relative to today (never fixed 2026-12-xx dates) so the
 * suite does not rot: leaves are filed a few days out, corrections /
 * overtime / manual punches a few days back.
 *
 * Deliberately NOT exercised for their allowed side (see matrix §5):
 * - POST /backups/run - dispatches backup:database (writes a real
 *   backup file / runs pg_dump on sync queue). Only the 403 side is
 *   asserted; the manage-backups gate itself is proven by GET /backups.
 * - POST /backups/{file}/restore - rewrites the whole database. Only
 *   the 403 side (with a confirmed password in session) is asserted.
 *
 * Run: php artisan test --filter=RouteGateCoverageTest
 * (Uses the phpunit.xml SQLite in-memory database; never run against
 * the live database.)
 */
class RouteGateCoverageTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptLabs;
    protected Department $deptIt;
    protected Shift $shift;
    protected Shift $altShift;
    protected Employee $adminEmployee;
    protected Employee $superAdminEmployee;
    protected Employee $staffEmployee;
    protected Employee $otherStaffEmployee;
    protected Employee $managerEmployee;
    protected Employee $hrEmployee;
    protected Employee $itEmployee;
    protected User $adminUser;
    protected User $superAdminUser;
    protected User $hrUser;
    protected User $itUser;
    protected User $managerUser;
    protected User $staffUser;
    protected User $otherStaffUser;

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

        // A second shift, so fileShiftChange() can file a REAL change:
        // filing a move TO the employee's current shift is rejected by
        // ShiftChangeRequestController::store() ("already on the selected
        // shift"), which left no row for firstOrFail() and failed the
        // admin/hr/it/manager coverage tests with ModelNotFoundException.
        $this->altShift = Shift::create([
            'name' => 'Evening Shift',
            'start_time' => '14:00', 'late_time' => '15:00',
            'min_exit_time' => '18:00', 'end_time' => '22:00',
        ]);

        $this->adminEmployee = $this->makeEmployee('7001', 'Admin User', $this->deptLabs);
        // Root Cause B fix (2026-12-05): super_admin MUST have its own
        // employee record. It previously shared $this->adminEmployee with
        // the admin login, so makeUser() tried to insert a second user
        // with users.employee_id = 1 - violating the unique constraint
        // added by 2026_12_03_180600_make_users_employee_id_unique.php
        // ($table->unique('employee_id')) and failing setUp() for all
        // 9 methods before any test body ran. Code 7007 is unused
        // (7001-7006 are the role fixtures, 7098/7099 are temp users).
        $this->superAdminEmployee = $this->makeEmployee('7007', 'Super Admin User', $this->deptLabs);
        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User', $this->deptLabs);
        $this->otherStaffEmployee = $this->makeEmployee('7003', 'Other Staff User', $this->deptIt);
        $this->managerEmployee = $this->makeEmployee('7004', 'Manager User', $this->deptIt);
        $this->hrEmployee = $this->makeEmployee('7005', 'HR User', $this->deptLabs);
        $this->itEmployee = $this->makeEmployee('7006', 'IT User', $this->deptLabs);

        $this->adminUser = $this->makeUser('admin@uni.local', $this->adminEmployee, 'admin');
        $this->superAdminUser = $this->makeUser('superadmin@uni.local', $this->superAdminEmployee, 'super_admin');
        $this->hrUser = $this->makeUser('hr@uni.local', $this->hrEmployee, 'hr');
        $this->itUser = $this->makeUser('it@uni.local', $this->itEmployee, 'it');
        $this->managerUser = $this->makeUser('manager@uni.local', $this->managerEmployee, 'department_manager');
        $this->staffUser = $this->makeUser('staff@uni.local', $this->staffEmployee, 'employee');
        $this->otherStaffUser = $this->makeUser('otherstaff@uni.local', $this->otherStaffEmployee, 'employee');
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

    // -----------------------------------------------------------------
    // Fixture helpers
    // -----------------------------------------------------------------

    /** A pending leave for $employee, $from..$to as Y-m-d strings. */
    protected function pendingLeave(Employee $employee, string $from, string $to, string $status = 'pending'): Leave
    {
        return Leave::create([
            'employee_id' => $employee->id,
            'type' => 'casual',
            'from_date' => $from,
            'to_date' => $to,
            'reason' => 'Test leave',
            'status' => $status,
            'half_day' => false,
        ]);
    }

    protected function headApprovedLeave(Employee $employee, string $from, string $to): Leave
    {
        $leave = $this->pendingLeave($employee, $from, $to);
        // 'status' / head_decided_* are NOT mass-assignable - explicit
        // assignment (passing 'head_approved' to pendingLeave() is
        // silently dropped by the fillable guard, so the leave
        // would stay pending).
        $leave->status = 'head_approved';
        $leave->head_decided_by = $this->managerUser->id;
        $leave->head_decided_at = now();
        $leave->save();

        return $leave->fresh();
    }

    protected function makeDevice(array $overrides = []): Device
    {
        return Device::create(array_merge([
            'name' => 'K40 Pro',
            'brand' => 'ZKTeco',
            'model' => 'K40 Pro',
            'connection_type' => 'csv_usb',
            'port' => 4370,
            'verification_mode' => 'fingerprint',
            'is_active' => true,
        ], $overrides));
    }

    protected function makeHoliday(string $date): Holiday
    {
        return Holiday::create(['date' => $date, 'name' => 'Test Holiday']);
    }

    protected function makeOtEntry(Employee $employee, string $date, string $status = 'pending'): OvertimeApproval
    {
        return OvertimeApproval::create([
            'employee_id' => $employee->id,
            'date' => $date,
            'minutes' => 30,
            'status' => $status,
        ]);
    }

    /** In 09:00 + Out 18:00 on $date, so 60 verifiable after-shift minutes exist. */
    protected function seedPunches(Employee $employee, string $date): void
    {
        AttendancePunch::create(['employee_id' => $employee->employee_id, 'punch_time' => $date.' 09:00:00', 'punch_type' => 'in', 'source' => 'biometric']);
        AttendancePunch::create(['employee_id' => $employee->employee_id, 'punch_time' => $date.' 18:00:00', 'punch_type' => 'out', 'source' => 'biometric']);
    }

    /** File a correction via the route (as $filer) and return the created row. */
    protected function fileCorrection(User $filer, Employee $target, string $date): \App\Models\PunchCorrectionRequest
    {
        $this->actingAs($filer)->post(route('punch-corrections.store'), [
            'employee_id' => $target->id,
            'date' => $date,
            'claimed_in' => '09:00',
            'reason' => 'Missed punch.',
        ]);

        return \App\Models\PunchCorrectionRequest::where('employee_id', $target->id)
            ->where('date', $date)->firstOrFail();
    }

    /** File a shift change via the route (as $filer) and return the created row. */
    protected function fileShiftChange(User $filer, Employee $target, string $effectiveFrom): \App\Models\ShiftChangeRequest
    {
        $this->actingAs($filer)->post(route('shift-changes.store'), [
            'employee_id' => $target->id,
            'to_shift_id' => $this->altShift->id,
            'effective_from' => $effectiveFrom,
            'reason' => 'Test shift change.',
        ]);

        return \App\Models\ShiftChangeRequest::where('employee_id', $target->id)
            ->where('effective_from', $effectiveFrom)->firstOrFail();
    }

    /** A real 1x1 JPEG, built from bytes - UploadedFile::fake()->image()
     * needs the GD extension (imagejpeg), which Herd Lite PHP does not
     * ship, so the employee coverage test died with LogicException.
     * createWithContent() needs no GD; the bytes are a valid JPEG, so
     * the image/mimes/dimensions rules in ProfilePhotoService still run. */
    protected function fakePhoto(): UploadedFile
    {
        $jpeg1x1 = base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDASIAAhEBAxEB/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/xAAUAQEAAAAAAAAAAAAAAAAAAAAA/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAwDAQACEQMRAD8AvwH/2Q==');

        return UploadedFile::fake()->createWithContent('photo.jpg', $jpeg1x1);
    }

    protected function notify(User $user): DatabaseNotification
    {
        return DatabaseNotification::create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\TestNotification',
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'data' => ['action' => 'test'],
            'read_at' => null,
        ]);
    }

    // -----------------------------------------------------------------
    // Table driver
    //
    // Each check: [method, url, data, expectation]
    //   'ok'        => GET must return 200
    //   'redirect'  => must redirect (302) - allowed POST/PATCH/DELETE
    //   'forbidden' => must return 403
    //   'non403'    => must be 200 or 302 (allowed, exact outcome varies:
    //                  validation error, settled-year guard, etc.)
    // -----------------------------------------------------------------

    protected function check(User $user, array $checks): void
    {
        foreach ($checks as [$method, $url, $data, $expect]) {
            $response = $this->actingAs($user)->call($method, $url, $data ?? []);
            $label = "{$method} {$url} as {$user->email} (role {$user->effectiveRole()})";

            if ($expect === 'ok') {
                $this->assertSame(200, $response->getStatusCode(), $label);
                if ($response->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse) {
                    // Streamed CSV download: the gate runs before streamDownload
                    // returns, so 200 + attachment header proves the gate passed.
                    $this->assertStringContainsString('attachment', $response->baseResponse->headers->get('Content-Disposition'), $label.' must be a CSV download');
                }
            } elseif ($expect === 'redirect') {
                $this->assertContains($response->getStatusCode(), [201, 301, 302, 303, 307, 308], $label.' must redirect');
            } elseif ($expect === 'forbidden') {
                $this->assertSame(403, $response->getStatusCode(), $label);
            } elseif ($expect === 'notfound') {
                // Gate passed, resource missing (e.g. backup download).
                $this->assertSame(404, $response->getStatusCode(), $label);
            } else {
                $this->assertNotSame(403, $response->getStatusCode(), $label.' must not be 403');
                $this->assertContains($response->getStatusCode(), [200, 302], $label);
            }
        }
    }

    /** Same as check(), but with a recently-confirmed password in session. */
    protected function checkWithConfirmedPassword(User $user, array $checks): void
    {
        foreach ($checks as [$method, $url, $data, $expect]) {
            $response = $this->actingAs($user)
                ->withSession(['auth.password_confirmed_at' => now()->timestamp])
                ->call($method, $url, $data ?? []);
            $label = "{$method} {$url} as {$user->email} (confirmed password)";

            if ($expect === 'forbidden') {
                $this->assertSame(403, $response->getStatusCode(), $label);
            } else {
                // Allowed side: missing backup file => 404 (gate passed).
                $this->assertSame(404, $response->getStatusCode(), $label);
            }
        }
    }

    protected function leaveDates(int $offsetDays): array
    {
        $from = Carbon::today()->addDays($offsetDays)->toDateString();
        $to = Carbon::today()->addDays($offsetDays + 1)->toDateString();

        return [$from, $to];
    }

    protected function pastDate(int $daysAgo = 2): string
    {
        return Carbon::today()->subDays($daysAgo)->toDateString();
    }

    // -----------------------------------------------------------------
    // One test per role
    // -----------------------------------------------------------------

    public function test_admin_role_gate_coverage(): void
    {
        $user = $this->adminUser;
        [$fromA, $toA] = $this->leaveDates(2);
        [$fromB, $toB] = $this->leaveDates(9);
        [$fromC, $toC] = $this->leaveDates(16);
        [$fromD, $toD] = $this->leaveDates(23);
        $past = $this->pastDate(2);
        $this->seedPunches($this->staffEmployee, $past);

        $leaveToApprove = $this->pendingLeave($this->staffEmployee, $fromA, $toA);
        $leaveToReject = $this->pendingLeave($this->staffEmployee, $fromB, $toB);
        $leaveToCancel = $this->pendingLeave($this->staffEmployee, $fromC, $toC, 'approved');
        $leaveToDelete = $this->pendingLeave($this->staffEmployee, $fromD, $toD);
        $headApproved = $this->headApprovedLeave($this->otherStaffEmployee, $fromA, $toA);
        $correction = $this->fileCorrection($this->staffUser, $this->staffEmployee, $past);
        $shiftChange = $this->fileShiftChange($this->staffUser, $this->staffEmployee, $fromA);
        $ot = $this->makeOtEntry($this->staffEmployee, $this->pastDate(3));
        $ownOt = $this->makeOtEntry($this->adminEmployee, $this->pastDate(4));
        $device = $this->makeDevice();
        // A second device for the connection/ingestion checks - $device
        // is destroyed in the table below, and must not be reused after.
        $device2 = $this->makeDevice(['name' => 'K40 Second']);
        $holiday = $this->makeHoliday(Carbon::today()->addDays(30)->toDateString());
        $balance = LeaveBalance::ensureFor($this->staffEmployee->id, 'casual', (int) Carbon::now()->year);
        $dept = Department::create(['name' => 'Temp Dept']);
        $shift = Shift::create([
            'name' => 'Temp Shift', 'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);
        $tempEmployee = $this->makeEmployee('7099', 'Temp User', $this->deptLabs);
        $throwaway = User::factory()->create(['name' => 'Throwaway', 'email' => 'throwaway@uni.local', 'employee_id' => null]);
        $throwaway->role = 'employee';
        $throwaway->save();

        $this->check($user, [
            // Home / dashboard / profile / notifications - no gate, own only.
            ['GET', route('dashboard'), null, 'ok'],
            ['GET', route('my-record'), null, 'ok'],
            ['GET', route('profile.edit'), null, 'ok'],
            ['PATCH', route('profile.update'), ['name' => $user->name, 'email' => $user->email], 'redirect'],
            ['POST', route('profile.photo.update'), ['photo' => $this->fakePhoto()], 'redirect'],
            ['DELETE', route('profile.photo.remove'), null, 'redirect'],
            ['DELETE', route('profile.destroy'), ['password' => 'wrong-password'], 'redirect'],
            ['GET', route('notifications.index'), null, 'ok'],
            ['POST', route('notifications.read-all'), null, 'redirect'],
            // Employees + users - admin only.
            ['GET', route('employees.index'), null, 'ok'],
            ['GET', route('employees.create'), null, 'ok'],
            ['POST', route('employees.store'), [], 'redirect'],
            ['GET', route('employees.show', $this->otherStaffEmployee), null, 'ok'],
            ['GET', route('employees.edit', $this->otherStaffEmployee), null, 'ok'],
            ['PATCH', route('employees.update', $this->otherStaffEmployee), [], 'redirect'],
            ['DELETE', route('employees.destroy', $tempEmployee), null, 'redirect'],
            ['GET', route('users.index'), null, 'ok'],
            ['GET', route('users.create'), null, 'ok'],
            ['POST', route('users.store'), [
                'name' => 'New Login', 'email' => 'newlogin@uni.local',
                'password' => 'Password12345', 'password_confirmation' => 'Password12345',
                'role' => 'employee',
            ], 'redirect'],
            ['GET', route('users.edit', $this->staffUser), null, 'ok'],
            ['PATCH', route('users.update', $this->staffUser), [], 'redirect'],
            ['DELETE', route('users.destroy', $throwaway), null, 'redirect'],
            // Departments / shifts - admin only.
            ['GET', route('departments.index'), null, 'ok'],
            ['GET', route('departments.create'), null, 'ok'],
            ['POST', route('departments.store'), ['name' => 'Another Dept'], 'redirect'],
            ['GET', route('departments.show', $dept), null, 'ok'],
            ['GET', route('departments.edit', $dept), null, 'ok'],
            ['PATCH', route('departments.update', $dept), ['name' => 'Renamed Dept'], 'redirect'],
            ['DELETE', route('departments.destroy', $dept), null, 'redirect'],
            ['GET', route('shifts.index'), null, 'ok'],
            ['POST', route('shifts.store'), [
                'name' => 'Night Shift', 'start_time' => '20:00', 'late_time' => '21:00',
                'min_exit_time' => '02:00', 'end_time' => '04:00',
            ], 'redirect'],
            ['DELETE', route('shifts.destroy', $shift), null, 'redirect'],
            // Devices - admin (+IT). Mode change allowed for admin.
            ['GET', route('devices.index'), null, 'ok'],
            ['GET', route('devices.create'), null, 'ok'],
            ['POST', route('devices.store'), [
                'name' => 'K40 2', 'brand' => 'ZKTeco', 'connection_type' => 'csv_usb',
                'verification_mode' => 'fingerprint_card',
            ], 'redirect'],
            ['GET', route('devices.show', $device), null, 'ok'],
            ['GET', route('devices.edit', $device), null, 'ok'],
            ['PATCH', route('devices.update', $device), [
                'name' => 'K40 Pro', 'brand' => 'ZKTeco', 'connection_type' => 'csv_usb',
                'verification_mode' => 'face_card',
            ], 'redirect'],
            ['DELETE', route('devices.destroy', $device), null, 'redirect'],
            ['GET', route('device-settings.index'), null, 'ok'],
            ['POST', route('device-settings.update'), [], 'redirect'],
            ['POST', route('devices.test-connection', $device2), [], 'redirect'],
            ['GET', route('devices.ingestion-status', $device2), null, 'ok'],
            ['POST', route('devices.ingest', $device2), [], 'redirect'],
            // Punches - admin + HR may file manual punches.
            ['GET', route('punches.index'), null, 'ok'],
            ['POST', route('punches.store'), [
                'employee_id' => '7002', 'punch_time' => $this->pastDate(4).' 09:00:00', 'punch_type' => 'in',
            ], 'redirect'],
            // Corrections / shift changes - admin decides (final step).
            ['GET', route('punch-corrections.index'), null, 'ok'],
            ['GET', route('punch-corrections.create'), null, 'ok'],
            ['POST', route('punch-corrections.store'), [
                'employee_id' => $this->staffEmployee->id, 'date' => $this->pastDate(3),
                'claimed_in' => '09:00', 'reason' => 'Missed punch.',
            ], 'redirect'],
            ['POST', route('punch-corrections.approve', $correction), ['decision_note' => 'Approved.'], 'redirect'],
            ['GET', route('shift-changes.index'), null, 'ok'],
            ['POST', route('shift-changes.store'), [
                'employee_id' => $this->staffEmployee->id, 'to_shift_id' => $this->shift->id,
                'effective_from' => $fromB, 'reason' => 'Test.',
            ], 'redirect'],
            ['POST', route('shift-changes.approve', $shiftChange), ['decision_note' => 'Approved.'], 'redirect'],
            // Leaves - admin approves (final), final-approves, rejects, cancels.
            ['GET', route('leaves.index'), null, 'ok'],
            ['GET', route('leaves.create'), null, 'ok'],
            ['POST', route('leaves.store'), [
                'employee_id' => $this->otherStaffEmployee->id, 'type' => 'casual',
                'from_date' => $fromD, 'to_date' => $toD, 'reason' => 'Filed for other.',
            ], 'redirect'],
            ['GET', route('leaves.show', $leaveToApprove), null, 'ok'],
            ['GET', route('leaves.edit', $leaveToApprove), null, 'ok'],
            ['POST', route('leaves.approve', $leaveToApprove), ['decision_note' => 'Approved.'], 'redirect'],
            ['POST', route('leaves.reject', $leaveToReject), ['decision_note' => 'Rejected.'], 'redirect'],
            ['POST', route('leaves.final-approve', $headApproved), ['decision_note' => 'Final.'], 'redirect'],
            ['POST', route('leaves.cancel', $leaveToCancel), ['decision_note' => 'Cancelled by admin.'], 'redirect'],
            ['DELETE', route('leaves.destroy', $leaveToDelete), null, 'redirect'],
            // Holidays / balances / encashment - admin + HR.
            ['GET', route('holidays.index'), null, 'ok'],
            ['GET', route('holidays.create'), null, 'ok'],
            ['POST', route('holidays.store'), ['date' => Carbon::today()->addDays(31)->toDateString(), 'name' => 'New Holiday'], 'redirect'],
            ['GET', route('holidays.edit', $holiday), null, 'ok'],
            ['PATCH', route('holidays.update', $holiday), ['date' => $holiday->date, 'name' => 'Renamed Holiday'], 'redirect'],
            ['DELETE', route('holidays.destroy', $holiday), null, 'redirect'],
            ['GET', route('leave-balances.index'), null, 'ok'],
            ['POST', route('leave-balances.store'), [
                'employee_id' => $this->otherStaffEmployee->id, 'year' => (int) Carbon::now()->year,
                'type' => 'earned', 'entitled' => 10,
            ], 'redirect'],
            ['PATCH', route('leave-balances.update', $balance), ['entitled' => 14], 'redirect'],
            ['GET', route('year-end-encashment.index'), null, 'ok'],
            ['GET', route('year-end-encashment.settings'), null, 'ok'],
            ['POST', route('year-end-encashment.settings.update'), [], 'redirect'],
            ['POST', route('year-end-encashment.mark-paid'), [
                'employee_id' => $this->otherStaffEmployee->id, 'year' => (int) Carbon::now()->year - 1, 'type' => 'casual',
            ], 'non403'],
            ['POST', route('year-end-encashment.mark-unpaid'), [
                'employee_id' => $this->otherStaffEmployee->id, 'year' => (int) Carbon::now()->year - 1, 'type' => 'casual',
            ], 'non403'],
            // Reports / overtime / audit / settings / backups.
            ['GET', route('reports.monthly'), null, 'ok'],
            ['GET', route('reports.monthly.csv'), null, 'ok'],
            ['GET', route('reports.payroll.csv'), null, 'ok'],
            ['GET', route('reports.daily'), null, 'ok'],
            ['GET', route('overtime-approvals.index'), null, 'ok'],
            ['POST', route('overtime-approvals.store'), [
                'employee_id' => $this->staffEmployee->id, 'date' => $past, 'minutes' => 30, 'note' => 'OT.',
            ], 'redirect'],
            ['POST', route('overtime-approvals.approve', $ot), null, 'redirect'],
            ['GET', route('audit-logs.index'), null, 'ok'],
            ['GET', route('audit-logs.csv'), null, 'ok'],
            ['GET', route('email-settings.index'), null, 'ok'],
            // The four alert toggles MUST be posted (like the real
            // form, which sends a hidden 0 + checkbox 1 for each):
            // EmailSettingsController reads them with boolean(), so
            // omitting them saves all four as OFF into the on-disk
            // JSON - and that file survives RefreshDatabase, so the
            // next alert test reads 'disabled' not 'smtp_off'
            // (live failure, full run 2026-12-06 at HEAD 062d0f30).
            ['POST', route('email-settings.update'), [
                'mail_host' => 'smtp.example.com', 'mail_port' => 587,
                'mail_from_address' => 'attendance.cfd@nu.edu.pk', 'mail_from_name' => 'Attendance',
                'email_alerts_enabled' => 1, 'email_alerts_device_offline' => 1,
                'email_alerts_missed_checkin' => 1, 'email_alerts_missed_checkout' => 1,
            ], 'redirect'],
            ['POST', route('email-settings.test'), null, 'redirect'],
            ['GET', route('auto-checkout-settings.index'), null, 'ok'],
            ['POST', route('auto-checkout-settings.update'), [], 'redirect'],
            ['GET', route('backups.index'), null, 'ok'],
            ['GET', route('backups.download', ['file' => 'missing.enc']), null, 'notfound'],
            // Role Rights: super_admin only. Password reset: admin
            // may reset employee targets only, never an admin target.
            ['GET', route('role-rights.index'), null, 'forbidden'],
            ['PUT', route('role-rights.update'), ['role' => 'department_manager', 'permissions' => []], 'forbidden'],
            ['GET', route('users.reset-password', $this->staffUser), null, 'ok'],
            ['POST', route('users.reset-password.update', $this->staffUser), ['password' => 'NewPass123456', 'password_confirmation' => 'NewPass123456'], 'redirect'],
            ['GET', route('users.reset-password', $this->superAdminUser), null, 'forbidden'],
            ['POST', route('users.reset-password.update', $this->superAdminUser), ['password' => 'NewPass123456', 'password_confirmation' => 'NewPass123456'], 'forbidden'],
            // backups.run is NOT called for its allowed side (it would
            // dispatch/run a real backup) - see class docblock.
        ]);

        // Admin approving their OWN leave is a 403 (self-decision rule).
        $ownLeave = $this->pendingLeave($this->adminEmployee, $fromD, $toD);
        $this->actingAs($user)->post(route('leaves.approve', $ownLeave))
            ->assertForbidden('admin must not approve their own leave');
        $this->assertSame('approved', $leaveToApprove->fresh()->status);
        // Admin approving their OWN overtime entry is a 403 too.
        $this->actingAs($user)->post(route('overtime-approvals.approve', $ownOt))
            ->assertForbidden('admin must not approve their own overtime');
        // Admin filing overtime for themselves is refused (error redirect, not 403).
        $this->actingAs($user)->post(route('overtime-approvals.store'), [
            'employee_id' => $this->adminEmployee->id, 'date' => $past, 'minutes' => 30,
        ])->assertRedirect();
    }

    public function test_super_admin_role_gate_coverage(): void
    {
        $user = $this->superAdminUser;
        [$fromA, $toA] = $this->leaveDates(2);
        $past = $this->pastDate(2);
        $device = $this->makeDevice();

        // super_admin == admin on every gate (isAdmin() covers both).
        $this->check($user, [
            ['GET', route('dashboard'), null, 'ok'],
            ['GET', route('employees.index'), null, 'ok'],
            ['GET', route('users.index'), null, 'ok'],
            ['GET', route('departments.index'), null, 'ok'],
            ['GET', route('shifts.index'), null, 'ok'],
            ['GET', route('devices.index'), null, 'ok'],
            ['GET', route('device-settings.index'), null, 'ok'],
            ['GET', route('punches.index'), null, 'ok'],
            ['POST', route('punches.store'), [
                'employee_id' => '7002', 'punch_time' => $this->pastDate(4).' 09:00:00', 'punch_type' => 'in',
            ], 'redirect'],
            ['GET', route('punch-corrections.index'), null, 'ok'],
            ['GET', route('shift-changes.index'), null, 'ok'],
            ['GET', route('leaves.index'), null, 'ok'],
            ['GET', route('holidays.index'), null, 'ok'],
            ['GET', route('leave-balances.index'), null, 'ok'],
            ['GET', route('year-end-encashment.index'), null, 'ok'],
            ['GET', route('year-end-encashment.settings'), null, 'ok'],
            ['GET', route('reports.monthly'), null, 'ok'],
            ['GET', route('reports.daily'), null, 'ok'],
            ['GET', route('overtime-approvals.index'), null, 'ok'],
            ['GET', route('audit-logs.index'), null, 'ok'],
            ['GET', route('email-settings.index'), null, 'ok'],
            ['GET', route('auto-checkout-settings.index'), null, 'ok'],
            ['GET', route('backups.index'), null, 'ok'],
            // Role Rights: super_admin only (this role opens it).
            // Password reset: super_admin may reset any target.
            ['GET', route('role-rights.index'), null, 'ok'],
            ['PUT', route('role-rights.update'), ['role' => 'department_manager', 'permissions' => ['view-reports' => '1']], 'redirect'],
            ['GET', route('users.reset-password', $this->staffUser), null, 'ok'],
            ['POST', route('users.reset-password.update', $this->staffUser), ['password' => 'NewPass123456', 'password_confirmation' => 'NewPass123456'], 'redirect'],
            ['GET', route('users.reset-password', $this->adminUser), null, 'ok'],
            ['POST', route('users.reset-password.update', $this->adminUser), ['password' => 'NewPass123456', 'password_confirmation' => 'NewPass123456'], 'redirect'],
        ]);

        // The ONE place super_admin differs: only a super_admin may
        // create a login with role admin / super_admin / department_manager.
        $this->actingAs($user)->post(route('users.store'), [
            'name' => 'New Admin', 'email' => 'newadmin@uni.local',
            'password' => 'Password12345', 'password_confirmation' => 'Password12345',
            'role' => 'admin',
        ])->assertRedirect(route('users.index'));
        $this->assertDatabaseHas('users', ['email' => 'newadmin@uni.local', 'role' => 'admin']);

        // And a plain admin attempting the same is refused (not a 403).
        $this->actingAs($this->adminUser)->post(route('users.store'), [
            'name' => 'Nope Admin', 'email' => 'nopeadmin@uni.local',
            'password' => 'Password12345', 'password_confirmation' => 'Password12345',
            'role' => 'admin',
        ])->assertRedirect()->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('users', ['email' => 'nopeadmin@uni.local']);

        // Device verification mode: admin-family may set it (IT may not).
        $this->actingAs($user)->post(route('devices.store'), [
            'name' => 'K40 SA', 'brand' => 'ZKTeco', 'connection_type' => 'csv_usb',
            'verification_mode' => 'fingerprint_card',
        ])->assertRedirect();
        $this->assertDatabaseHas('devices', ['name' => 'K40 SA', 'verification_mode' => 'fingerprint_card']);
    }

    public function test_hr_role_gate_coverage(): void
    {
        $user = $this->hrUser;
        [$fromA, $toA] = $this->leaveDates(2);
        [$fromB, $toB] = $this->leaveDates(9);
        [$fromC, $toC] = $this->leaveDates(16);
        $past = $this->pastDate(2);
        $this->seedPunches($this->staffEmployee, $past);

        $leaveToApprove = $this->pendingLeave($this->staffEmployee, $fromA, $toA);
        $leaveToReject = $this->pendingLeave($this->staffEmployee, $fromB, $toB);
        $headApproved = $this->headApprovedLeave($this->staffEmployee, $fromC, $toC);
        $correction = $this->fileCorrection($this->staffUser, $this->staffEmployee, $past);
        $shiftChange = $this->fileShiftChange($this->staffUser, $this->staffEmployee, $fromA);
        $ot = $this->makeOtEntry($this->staffEmployee, $this->pastDate(3));
        $device = $this->makeDevice();
        $holiday = $this->makeHoliday(Carbon::today()->addDays(30)->toDateString());
        $balance = LeaveBalance::ensureFor($this->staffEmployee->id, 'casual', (int) Carbon::now()->year);
        $tempEmployee = $this->makeEmployee('7099', 'Temp User', $this->deptLabs);

        $this->check($user, [
            ['GET', route('dashboard'), null, 'ok'],
            ['GET', route('my-record'), null, 'ok'],
            ['GET', route('profile.edit'), null, 'ok'],
            ['GET', route('notifications.index'), null, 'ok'],
            // Employees: HR reads the directory and writes it too
            // (Haroon, 2026-12-07) - add / remove / import, with a
            // second admin approving deletes. Role / Status stay
            // admin-only (update forces them back).
            ['GET', route('employees.index'), null, 'ok'],
            ['GET', route('employees.show', $this->otherStaffEmployee), null, 'ok'],
            ['GET', route('employees.edit', $this->otherStaffEmployee), null, 'ok'],
            ['PATCH', route('employees.update', $this->otherStaffEmployee), [], 'redirect'],
            ['GET', route('employees.create'), null, 'ok'],
            ['POST', route('employees.store'), [], 'redirect'],
            ['DELETE', route('employees.destroy', $tempEmployee), null, 'redirect'],
            ['GET', route('users.index'), null, 'forbidden'],
            ['POST', route('users.store'), [], 'forbidden'],
            ['GET', route('departments.index'), null, 'forbidden'],
            ['GET', route('shifts.index'), null, 'forbidden'],
            // Devices / settings / backups: HR gets none of these.
            ['GET', route('devices.index'), null, 'forbidden'],
            ['POST', route('devices.store'), [], 'forbidden'],
            ['GET', route('device-settings.index'), null, 'forbidden'],
            ['POST', route('devices.test-connection', $device), [], 'forbidden'],
            ['GET', route('email-settings.index'), null, 'forbidden'],
            ['GET', route('auto-checkout-settings.index'), null, 'forbidden'],
            ['GET', route('backups.index'), null, 'forbidden'],
            ['POST', route('backups.run'), null, 'forbidden'],
            // Role Rights: super_admin only. Password reset: HR has
            // no reset right at all.
            ['GET', route('role-rights.index'), null, 'forbidden'],
            ['PUT', route('role-rights.update'), ['role' => 'department_manager', 'permissions' => []], 'forbidden'],
            ['GET', route('users.reset-password', $this->staffUser), null, 'forbidden'],
            ['POST', route('users.reset-password.update', $this->staffUser), ['password' => 'NewPass123456', 'password_confirmation' => 'NewPass123456'], 'forbidden'],
            // Punches: HR files manual punches, sees all.
            ['GET', route('punches.index'), null, 'ok'],
            ['POST', route('punches.store'), [
                'employee_id' => '7002', 'punch_time' => $this->pastDate(4).' 09:00:00', 'punch_type' => 'in',
            ], 'redirect'],
            // Corrections / shift changes: HR decides (final step).
            ['GET', route('punch-corrections.index'), null, 'ok'],
            ['POST', route('punch-corrections.approve', $correction), ['decision_note' => 'Approved.'], 'redirect'],
            ['GET', route('shift-changes.index'), null, 'ok'],
            ['POST', route('shift-changes.approve', $shiftChange), ['decision_note' => 'Approved.'], 'redirect'],
            // Leaves: HR approves, rejects, final-approves, cancels.
            ['GET', route('leaves.index'), null, 'ok'],
            ['POST', route('leaves.store'), [
                'employee_id' => $this->staffEmployee->id, 'type' => 'casual',
                'from_date' => $fromC, 'to_date' => $toC, 'reason' => 'Filed for other.',
            ], 'redirect'],
            ['GET', route('leaves.show', $leaveToApprove), null, 'ok'],
            ['GET', route('leaves.edit', $leaveToApprove), null, 'ok'],
            ['POST', route('leaves.approve', $leaveToApprove), ['decision_note' => 'Approved.'], 'redirect'],
            ['POST', route('leaves.reject', $leaveToReject), ['decision_note' => 'Rejected.'], 'redirect'],
            ['POST', route('leaves.final-approve', $headApproved), ['decision_note' => 'Final.'], 'redirect'],
            // Holidays / balances / encashment: HR manages.
            ['GET', route('holidays.index'), null, 'ok'],
            ['GET', route('holidays.create'), null, 'ok'],
            ['POST', route('holidays.store'), ['date' => Carbon::today()->addDays(31)->toDateString(), 'name' => 'HR Holiday'], 'redirect'],
            ['PATCH', route('holidays.update', $holiday), ['date' => $holiday->date, 'name' => 'Renamed'], 'redirect'],
            ['DELETE', route('holidays.destroy', $holiday), null, 'redirect'],
            ['GET', route('leave-balances.index'), null, 'ok'],
            ['POST', route('leave-balances.store'), [
                'employee_id' => $this->otherStaffEmployee->id, 'year' => (int) Carbon::now()->year,
                'type' => 'earned', 'entitled' => 10,
            ], 'redirect'],
            ['PATCH', route('leave-balances.update', $balance), ['entitled' => 14], 'redirect'],
            ['GET', route('year-end-encashment.index'), null, 'ok'],
            ['GET', route('year-end-encashment.settings'), null, 'ok'],
            ['POST', route('year-end-encashment.mark-paid'), [
                'employee_id' => $this->staffEmployee->id, 'year' => (int) Carbon::now()->year - 1, 'type' => 'casual',
            ], 'non403'],
            // Reports / overtime / audit: HR sees reports + audit log.
            ['GET', route('reports.monthly'), null, 'ok'],
            ['GET', route('reports.monthly.csv'), null, 'ok'],
            ['GET', route('reports.payroll.csv'), null, 'ok'],
            ['GET', route('reports.daily'), null, 'ok'],
            ['GET', route('overtime-approvals.index'), null, 'ok'],
            ['POST', route('overtime-approvals.store'), [
                'employee_id' => $this->staffEmployee->id, 'date' => $past, 'minutes' => 30,
            ], 'redirect'],
            ['POST', route('overtime-approvals.approve', $ot), null, 'redirect'],
            ['GET', route('audit-logs.index'), null, 'ok'],
            ['GET', route('audit-logs.csv'), null, 'ok'],
        ]);

        // HR approving their OWN leave is a 403 (self-decision rule).
        $ownLeave = $this->pendingLeave($this->hrEmployee, $fromC, $toC);
        $this->actingAs($user)->post(route('leaves.approve', $ownLeave))
            ->assertForbidden('HR must not approve their own leave');
        $this->assertSame('approved', $leaveToApprove->fresh()->status);
        // HR cannot delete another employee's pending leave (owner/admin only).
        $otherPending = $this->pendingLeave($this->staffEmployee, $fromB, $toB);
        $this->actingAs($user)->delete(route('leaves.destroy', $otherPending))
            ->assertForbidden('HR must not delete another employee\'s pending leave');
    }

    public function test_it_role_gate_coverage(): void
    {
        $user = $this->itUser;
        [$fromA, $toA] = $this->leaveDates(2);
        $past = $this->pastDate(2);
        $device = $this->makeDevice();
        $otherLeave = $this->pendingLeave($this->staffEmployee, $fromA, $toA);

        $this->check($user, [
            ['GET', route('dashboard'), null, 'ok'],
            ['GET', route('my-record'), null, 'ok'],
            ['GET', route('profile.edit'), null, 'ok'],
            ['GET', route('notifications.index'), null, 'ok'],
            // Employees: IT has NO directory access, but may EDIT any record.
            ['GET', route('employees.index'), null, 'forbidden'],
            ['GET', route('employees.show', $this->staffEmployee), null, 'forbidden'],
            ['GET', route('employees.show', $this->itEmployee), null, 'ok'],
            ['GET', route('employees.edit', $this->staffEmployee), null, 'ok'],
            ['PATCH', route('employees.update', $this->staffEmployee), [], 'redirect'],
            ['GET', route('employees.create'), null, 'forbidden'],
            ['DELETE', route('employees.destroy', $this->staffEmployee), null, 'forbidden'],
            ['GET', route('users.index'), null, 'forbidden'],
            ['GET', route('departments.index'), null, 'forbidden'],
            ['GET', route('shifts.index'), null, 'forbidden'],
            // Devices: IT manages devices - but NEVER the verification mode.
            ['GET', route('devices.index'), null, 'ok'],
            ['GET', route('devices.create'), null, 'ok'],
            ['POST', route('devices.store'), [
                'name' => 'K40 IT', 'brand' => 'ZKTeco', 'connection_type' => 'csv_usb',
                'verification_mode' => 'fingerprint',
            ], 'redirect'],
            ['POST', route('devices.store'), [
                'name' => 'K40 IT Dual', 'brand' => 'ZKTeco', 'connection_type' => 'csv_usb',
                'verification_mode' => 'fingerprint_card',
            ], 'forbidden'],
            ['GET', route('devices.show', $device), null, 'ok'],
            ['PATCH', route('devices.update', $device), [
                'name' => 'K40 Pro', 'brand' => 'ZKTeco', 'connection_type' => 'csv_usb',
            ], 'redirect'],
            ['PATCH', route('devices.update', $device), [
                'name' => 'K40 Pro', 'brand' => 'ZKTeco', 'connection_type' => 'csv_usb',
                'verification_mode' => 'face_card',
            ], 'forbidden'],
            ['GET', route('device-settings.index'), null, 'ok'],
            ['POST', route('device-settings.update'), [], 'redirect'],
            ['POST', route('devices.test-connection', $device), [], 'redirect'],
            ['GET', route('devices.ingestion-status', $device), null, 'ok'],
            ['POST', route('devices.ingest', $device), [], 'redirect'],
            // Punches: IT sees own only, never files manual punches.
            ['GET', route('punches.index'), null, 'ok'],
            ['POST', route('punches.store'), [], 'forbidden'],
            // Corrections / shift changes / leaves: IT decides nothing.
            ['GET', route('punch-corrections.index'), null, 'ok'],
            ['POST', route('punch-corrections.approve', $this->fileCorrection($this->staffUser, $this->staffEmployee, $past)), [], 'forbidden'],
            ['GET', route('shift-changes.index'), null, 'ok'],
            ['POST', route('shift-changes.approve', $this->fileShiftChange($this->staffUser, $this->staffEmployee, $fromA)), [], 'forbidden'],
            ['GET', route('leaves.index'), null, 'ok'],
            ['POST', route('leaves.approve', $this->pendingLeave($this->staffEmployee, $fromA, $toA)), [], 'forbidden'],
            ['POST', route('leaves.final-approve', $this->headApprovedLeave($this->staffEmployee, $fromA, $toA)), [], 'forbidden'],
            ['GET', route('leaves.show', $otherLeave), null, 'forbidden'],
            // Holidays: IT views, never manages. Balances: never.
            ['GET', route('holidays.index'), null, 'ok'],
            ['GET', route('holidays.create'), null, 'forbidden'],
            ['GET', route('leave-balances.index'), null, 'forbidden'],
            // Encashment: IT sees only its own row.
            ['GET', route('year-end-encashment.index'), null, 'ok'],
            ['GET', route('year-end-encashment.settings'), null, 'forbidden'],
            ['POST', route('year-end-encashment.mark-paid'), [
                'employee_id' => $this->staffEmployee->id, 'year' => (int) Carbon::now()->year - 1, 'type' => 'casual',
            ], 'forbidden'],
            // Reports: IT is deliberately EXCLUDED from payroll/reports.
            ['GET', route('reports.monthly'), null, 'forbidden'],
            ['GET', route('reports.monthly.csv'), null, 'forbidden'],
            ['GET', route('reports.payroll.csv'), null, 'forbidden'],
            ['GET', route('reports.daily'), null, 'forbidden'],
            // Overtime: IT files own only, never decides.
            ['GET', route('overtime-approvals.index'), null, 'ok'],
            ['POST', route('overtime-approvals.approve', $this->makeOtEntry($this->staffEmployee, $this->pastDate(3))), [], 'forbidden'],
            // Audit log: IT reads it. Email/auto-checkout: admin only.
            ['GET', route('audit-logs.index'), null, 'ok'],
            ['GET', route('audit-logs.csv'), null, 'ok'],
            ['GET', route('email-settings.index'), null, 'forbidden'],
            ['GET', route('auto-checkout-settings.index'), null, 'forbidden'],
            // Backups: IT lists them and can run one (manage-backups)
            // - lekin poora dump download aur restore ki darkhwast
            // sirf Admin ki hai (D3, 2026-12-06): download ab 403,
            // restore darkhwast bhi 403.
            ['GET', route('backups.index'), null, 'ok'],
            ['GET', route('backups.download', ['file' => 'missing.enc']), null, 'forbidden'],
            // Role Rights: super_admin only. Password reset: IT has
            // no grant here, so both the form and the action 403.
            ['GET', route('role-rights.index'), null, 'forbidden'],
            ['PUT', route('role-rights.update'), ['role' => 'department_manager', 'permissions' => []], 'forbidden'],
            ['GET', route('users.reset-password', $this->staffUser), null, 'forbidden'],
            ['POST', route('users.reset-password.update', $this->staffUser), ['password' => 'NewPass123456', 'password_confirmation' => 'NewPass123456'], 'forbidden'],
        ]);

        $this->checkWithConfirmedPassword($user, [
            // D3 (2026-12-06): restore ki darkhwast sirf Admin -
            // IT confirmed password ke saath bhi 403 pata hai.
            ['POST', route('backups.restore', ['file' => 'missing.enc']), null, 'forbidden'],
        ]);
    }

    public function test_department_manager_role_gate_coverage(): void
    {
        // Manager of deptIt: otherStaffEmployee is in their department,
        // staffEmployee (Labs) is NOT.
        $user = $this->managerUser;
        [$fromA, $toA] = $this->leaveDates(2);
        [$fromB, $toB] = $this->leaveDates(9);
        [$fromC, $toC] = $this->leaveDates(16);
        $past = $this->pastDate(2);

        $ownDeptLeave = $this->pendingLeave($this->otherStaffEmployee, $fromA, $toA);
        $otherDeptLeave = $this->pendingLeave($this->staffEmployee, $fromB, $toB);
        $ownDeptCorrection = $this->fileCorrection($this->otherStaffUser, $this->otherStaffEmployee, $past);
        $ownDeptShiftChange = $this->fileShiftChange($this->otherStaffUser, $this->otherStaffEmployee, $fromA);
        $device = $this->makeDevice();

        $this->check($user, [
            ['GET', route('dashboard'), null, 'ok'],
            ['GET', route('my-record'), null, 'ok'],
            ['GET', route('profile.edit'), null, 'ok'],
            ['GET', route('notifications.index'), null, 'ok'],
            // Employees: own department only - read, and edit own dept.
            ['GET', route('employees.index'), null, 'ok'],
            ['GET', route('employees.show', $this->otherStaffEmployee), null, 'ok'],
            ['GET', route('employees.show', $this->staffEmployee), null, 'forbidden'],
            ['GET', route('employees.edit', $this->otherStaffEmployee), null, 'ok'],
            ['GET', route('employees.edit', $this->staffEmployee), null, 'forbidden'],
            ['PATCH', route('employees.update', $this->otherStaffEmployee), [], 'redirect'],
            ['PATCH', route('employees.update', $this->staffEmployee), [], 'forbidden'],
            ['GET', route('employees.create'), null, 'forbidden'],
            ['POST', route('employees.store'), [], 'forbidden'],
            ['DELETE', route('employees.destroy', $this->otherStaffEmployee), null, 'forbidden'],
            ['GET', route('users.index'), null, 'forbidden'],
            ['GET', route('departments.index'), null, 'forbidden'],
            ['GET', route('shifts.index'), null, 'forbidden'],
            ['GET', route('devices.index'), null, 'forbidden'],
            // Punches: own department; asking for another dept's employee 403s.
            ['GET', route('punches.index'), null, 'ok'],
            ['GET', route('punches.index', ['employee_id' => '7002']), null, 'forbidden'],
            ['GET', route('punches.index', ['employee_id' => '7003']), null, 'ok'],
            ['POST', route('punches.store'), [], 'forbidden'],
            // Corrections / shift changes: own dept, step 1 only.
            ['GET', route('punch-corrections.index'), null, 'ok'],
            ['POST', route('punch-corrections.store'), [
                'employee_id' => $this->otherStaffEmployee->id, 'date' => $this->pastDate(3),
                'claimed_in' => '09:00', 'reason' => 'Missed punch.',
            ], 'redirect'],
            ['POST', route('punch-corrections.store'), [
                'employee_id' => $this->staffEmployee->id, 'date' => $this->pastDate(3),
                'claimed_in' => '09:00', 'reason' => 'Missed punch.',
            ], 'forbidden'],
            ['POST', route('punch-corrections.approve', $ownDeptCorrection), ['decision_note' => 'Forward to HR.'], 'redirect'],
            ['GET', route('shift-changes.index'), null, 'ok'],
            ['POST', route('shift-changes.store'), [
                'employee_id' => $this->otherStaffEmployee->id, 'to_shift_id' => $this->shift->id,
                'effective_from' => $fromB, 'reason' => 'Test.',
            ], 'redirect'],
            ['POST', route('shift-changes.store'), [
                'employee_id' => $this->staffEmployee->id, 'to_shift_id' => $this->shift->id,
                'effective_from' => $fromB, 'reason' => 'Test.',
            ], 'forbidden'],
            ['POST', route('shift-changes.approve', $ownDeptShiftChange), ['decision_note' => 'Head approved.'], 'redirect'],
            // Leaves: own dept, manager approval is final - final approve is HR/admin (legacy leaves only).
            ['GET', route('leaves.index'), null, 'ok'],
            ['POST', route('leaves.store'), [
                'employee_id' => $this->otherStaffEmployee->id, 'type' => 'casual',
                'from_date' => $fromC, 'to_date' => $toC, 'reason' => 'Filed for own dept.',
            ], 'redirect'],
            ['POST', route('leaves.store'), [
                'employee_id' => $this->staffEmployee->id, 'type' => 'casual',
                'from_date' => $fromC, 'to_date' => $toC, 'reason' => 'Filed for other dept.',
            ], 'forbidden'],
            ['GET', route('leaves.show', $ownDeptLeave), null, 'ok'],
            ['GET', route('leaves.show', $otherDeptLeave), null, 'forbidden'],
            ['GET', route('leaves.edit', $ownDeptLeave), null, 'forbidden'],
            ['POST', route('leaves.approve', $ownDeptLeave), ['decision_note' => 'Head approved.'], 'redirect'],
            ['POST', route('leaves.approve', $otherDeptLeave), ['decision_note' => 'Nope.'], 'forbidden'],
            ['POST', route('leaves.final-approve', $this->headApprovedLeave($this->otherStaffEmployee, $fromB, $toB)), [], 'forbidden'],
            // Holidays: views, never manages. Balances: never sees them.
            ['GET', route('holidays.index'), null, 'ok'],
            ['GET', route('holidays.create'), null, 'forbidden'],
            ['GET', route('leave-balances.index'), null, 'forbidden'],
            // Encashment: own department view only.
            ['GET', route('year-end-encashment.index'), null, 'ok'],
            ['GET', route('year-end-encashment.settings'), null, 'forbidden'],
            // Reports: monthly HTML is admin/HR only, and the CSV
            // export follows the same rule (L-1, 2026-12-07) - a
            // department manager sees their own department on their
            // dashboard, not the payroll report in either form.
            ['GET', route('reports.monthly'), null, 'forbidden'],
            ['GET', route('reports.monthly.csv'), null, 'forbidden'],
            ['GET', route('reports.payroll.csv'), null, 'forbidden'],
            ['GET', route('reports.daily'), null, 'forbidden'],
            // Overtime: own entries only, never decides.
            ['GET', route('overtime-approvals.index'), null, 'ok'],
            ['POST', route('overtime-approvals.store'), [
                'employee_id' => $this->staffEmployee->id, 'date' => $past, 'minutes' => 30,
            ], 'forbidden'],
            ['POST', route('overtime-approvals.approve', $this->makeOtEntry($this->otherStaffEmployee, $this->pastDate(3))), [], 'forbidden'],
            ['GET', route('audit-logs.index'), null, 'forbidden'],
            ['GET', route('email-settings.index'), null, 'forbidden'],
            ['GET', route('auto-checkout-settings.index'), null, 'forbidden'],
            ['GET', route('backups.index'), null, 'forbidden'],
            ['POST', route('backups.run'), null, 'forbidden'],
            // Role Rights: super_admin only. Password reset: no
            // right at all for a Head.
            ['GET', route('role-rights.index'), null, 'forbidden'],
            ['PUT', route('role-rights.update'), ['role' => 'department_manager', 'permissions' => []], 'forbidden'],
            ['GET', route('users.reset-password', $this->staffUser), null, 'forbidden'],
            ['POST', route('users.reset-password.update', $this->staffUser), ['password' => 'NewPass123456', 'password_confirmation' => 'NewPass123456'], 'forbidden'],
        ]);

        $this->assertSame('approved', $ownDeptLeave->fresh()->status);
        $this->assertSame('head_approved', $ownDeptShiftChange->fresh()->status);
        // A LEGACY head-approved leave can no longer be rejected by
        // the DM - only HR/admin may reject it now (final step).
        $legacyLeave = $this->headApprovedLeave($this->otherStaffEmployee, $fromB, $toB);
        $this->actingAs($user)->post(route('leaves.reject', $legacyLeave), ['decision_note' => 'Too late.'])
            ->assertForbidden('DM must not reject a head-approved leave');
        $this->assertSame('head_approved', $legacyLeave->fresh()->status);
        // DM approving their OWN leave is a 403 (self-decision rule).
        $ownLeave = $this->pendingLeave($this->managerEmployee, $fromC, $toC);
        $this->actingAs($user)->post(route('leaves.approve', $ownLeave))
            ->assertForbidden('DM must not approve their own leave');
    }

    public function test_employee_role_gate_coverage(): void
    {
        $user = $this->staffUser;
        [$fromA, $toA] = $this->leaveDates(2);
        [$fromB, $toB] = $this->leaveDates(9);
        [$fromC, $toC] = $this->leaveDates(16);
        [$fromD, $toD] = $this->leaveDates(23);
        // Free range for the "file for other" check below: $fromD/$toD is
        // already occupied by $ownLeaveToDelete while the POST runs, so
        // the overlap guard (correctly) rejects a second filing there.
        // Free working-day pair dhoondo jo upar wali chaar ranges se
        // overlap na kare. Sirf agla Monday lene se Sunday ko woh
        // range fromA se takra jati thi aur overlap guard sahi tor
        // par filing reject kar deta tha; yeh test gate check karta
        // hai, calendar ki qismat nahi.
        $fromE = $toE = null;
        foreach (range(4, 21) as $offset) {
            if (in_array($offset, [8, 9, 10, 15, 16, 17], true)) {
                continue;
            }
            $candidate = Carbon::today()->addDays($offset);
            if (! $candidate->isWeekend() && ! $candidate->copy()->addDay()->isWeekend()) {
                $fromE = $candidate->toDateString();
                $toE = $candidate->copy()->addDay()->toDateString();
                break;
            }
        }
        $past = $this->pastDate(2);
        $this->seedPunches($this->staffEmployee, $past);

        $ownLeave = $this->pendingLeave($this->staffEmployee, $fromA, $toA);
        $otherLeave = $this->pendingLeave($this->otherStaffEmployee, $fromB, $toB);
        $ownLeaveToCancel = $this->pendingLeave($this->staffEmployee, $fromC, $toC);
        $ownLeaveToDelete = $this->pendingLeave($this->staffEmployee, $fromD, $toD);
        $device = $this->makeDevice();
        $notification = $this->notify($user);

        $this->check($user, [
            ['GET', route('dashboard'), null, 'ok'],
            ['GET', route('my-record'), null, 'ok'],
            ['GET', route('profile.edit'), null, 'ok'],
            ['PATCH', route('profile.update'), ['name' => $user->name, 'email' => $user->email], 'redirect'],
            ['POST', route('profile.photo.update'), ['photo' => $this->fakePhoto()], 'redirect'],
            ['DELETE', route('profile.photo.remove'), null, 'redirect'],
            ['GET', route('notifications.index'), null, 'ok'],
            ['POST', route('notifications.read-all'), null, 'redirect'],
            ['POST', route('notifications.read', ['id' => $notification->id]), null, 'redirect'],
            // Employees: directory 403, own record view-only (edit 403 even own).
            ['GET', route('employees.index'), null, 'forbidden'],
            ['GET', route('employees.show', $this->staffEmployee), null, 'ok'],
            ['GET', route('employees.show', $this->otherStaffEmployee), null, 'forbidden'],
            ['GET', route('employees.edit', $this->staffEmployee), null, 'forbidden'],
            ['PATCH', route('employees.update', $this->staffEmployee), [], 'forbidden'],
            ['GET', route('employees.create'), null, 'forbidden'],
            ['GET', route('users.index'), null, 'forbidden'],
            ['GET', route('departments.index'), null, 'forbidden'],
            ['GET', route('shifts.index'), null, 'forbidden'],
            ['GET', route('devices.index'), null, 'forbidden'],
            ['GET', route('device-settings.index'), null, 'forbidden'],
            // Punches: own only, never files manual punches.
            ['GET', route('punches.index'), null, 'ok'],
            ['POST', route('punches.store'), [], 'forbidden'],
            // Corrections / shift changes: files own only, decides nothing.
            ['GET', route('punch-corrections.index'), null, 'ok'],
            ['GET', route('punch-corrections.create'), null, 'ok'],
            ['POST', route('punch-corrections.store'), [
                'employee_id' => $this->staffEmployee->id, 'date' => $this->pastDate(3),
                'claimed_in' => '09:00', 'reason' => 'Missed punch.',
            ], 'redirect'],
            ['POST', route('punch-corrections.approve', $this->fileCorrection($this->staffUser, $this->staffEmployee, $past)), [], 'forbidden'],
            ['GET', route('shift-changes.index'), null, 'ok'],
            ['POST', route('shift-changes.store'), [
                'employee_id' => $this->staffEmployee->id, 'to_shift_id' => $this->shift->id,
                'effective_from' => $fromB, 'reason' => 'Test.',
            ], 'redirect'],
            ['POST', route('shift-changes.approve', $this->fileShiftChange($this->staffUser, $this->staffEmployee, $fromB)), [], 'forbidden'],
            // Leaves: own only - applies, views, edits (pending), cancels, deletes.
            ['GET', route('leaves.index'), null, 'ok'],
            ['GET', route('leaves.create'), null, 'ok'],
            ['POST', route('leaves.store'), [
                'employee_id' => $this->otherStaffEmployee->id, 'type' => 'casual',
                'from_date' => $fromE, 'to_date' => $toE, 'reason' => 'Tried filing for other.',
            ], 'redirect'],
            ['GET', route('leaves.show', $ownLeave), null, 'ok'],
            ['GET', route('leaves.show', $otherLeave), null, 'forbidden'],
            ['GET', route('leaves.edit', $ownLeave), null, 'ok'],
            ['GET', route('leaves.edit', $otherLeave), null, 'forbidden'],
            ['POST', route('leaves.approve', $ownLeave), [], 'forbidden'],
            ['POST', route('leaves.reject', $ownLeave), [], 'forbidden'],
            ['POST', route('leaves.final-approve', $ownLeave), [], 'forbidden'],
            ['POST', route('leaves.cancel', $ownLeaveToCancel), [], 'redirect'],
            ['DELETE', route('leaves.destroy', $ownLeaveToDelete), null, 'redirect'],
            ['DELETE', route('leaves.destroy', $otherLeave), null, 'forbidden'],
            // Holidays: views. Balances / settings / backups: never.
            ['GET', route('holidays.index'), null, 'ok'],
            ['GET', route('holidays.create'), null, 'forbidden'],
            ['GET', route('leave-balances.index'), null, 'forbidden'],
            ['GET', route('year-end-encashment.index'), null, 'ok'],
            ['GET', route('year-end-encashment.settings'), null, 'forbidden'],
            // Reports: monthly page + CSV show the own row only; daily 403.
            ['GET', route('reports.monthly'), null, 'ok'],
            ['GET', route('reports.monthly.csv'), null, 'ok'],
            ['GET', route('reports.payroll.csv'), null, 'ok'],
            ['GET', route('reports.daily'), null, 'forbidden'],
            // Overtime: files own only, never decides.
            ['GET', route('overtime-approvals.index'), null, 'ok'],
            ['POST', route('overtime-approvals.store'), [
                'employee_id' => $this->staffEmployee->id, 'date' => $past, 'minutes' => 30,
            ], 'redirect'],
            ['POST', route('overtime-approvals.store'), [
                'employee_id' => $this->otherStaffEmployee->id, 'date' => $past, 'minutes' => 30,
            ], 'forbidden'],
            ['POST', route('overtime-approvals.approve', $this->makeOtEntry($this->staffEmployee, $this->pastDate(3))), [], 'forbidden'],
            ['GET', route('audit-logs.index'), null, 'forbidden'],
            ['GET', route('email-settings.index'), null, 'forbidden'],
            ['GET', route('auto-checkout-settings.index'), null, 'forbidden'],
            ['GET', route('backups.index'), null, 'forbidden'],
            // Role Rights: super_admin only. Password reset: no
            // right at all (and never your own password here).
            ['GET', route('role-rights.index'), null, 'forbidden'],
            ['PUT', route('role-rights.update'), ['role' => 'department_manager', 'permissions' => []], 'forbidden'],
            ['GET', route('users.reset-password', $this->staffUser), null, 'forbidden'],
            ['POST', route('users.reset-password.update', $this->staffUser), ['password' => 'NewPass123456', 'password_confirmation' => 'NewPass123456'], 'forbidden'],
        ]);

        $this->assertSame('cancelled', $ownLeaveToCancel->fresh()->status);
        $this->assertDatabaseMissing('leaves', ['id' => $ownLeaveToDelete->id]);
        // Filing "for" another employee silently files for self instead.
        // The new row lands on $fromE/$toE (see the note above): $fromD
        // was occupied by $ownLeaveToDelete when the POST ran, and the
        // overlap guard rightly refused a second filing on those dates.
        $this->assertDatabaseHas('leaves', [
            'employee_id' => $this->staffEmployee->id,
            'from_date' => $fromE, 'status' => 'pending',
        ]);
        // Another user's notification can never be marked read (404, not 403).
        $otherNotification = $this->notify($this->otherStaffUser);
        $this->actingAs($user)->post(route('notifications.read', ['id' => $otherNotification->id]))
            ->assertNotFound('employee must not read another user\'s notification');
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('employees.index'))->assertRedirect(route('login'));
        $this->get('/')->assertOk();
    }

    public function test_deactivated_account_gets_nothing_from_gates(): void
    {
        // A deactivated employee cannot log in at all (LoginRequest).
        // A stale session is logged out by EnsureActiveAccount and
        // redirected to login on every web request - never a 403, and
        // never a 200, even on gateless pages like leaves.index.
        $inactiveEmployee = $this->makeEmployee('7098', 'Left User', $this->deptLabs);
        $inactiveEmployee->is_active = false;
        $inactiveEmployee->save();
        $inactiveAdmin = $this->makeUser('left-admin@uni.local', $inactiveEmployee, 'admin');

        // Login attempt FIRST: actingAs() below would make this request
        // hit the guest middleware instead (redirect to dashboard).
        $this->post(route('login'), ['email' => 'left-admin@uni.local', 'password' => 'password'])
            ->assertRedirect();
        $this->assertGuest();

        $this->actingAs($inactiveAdmin)->get(route('employees.index'))->assertRedirect(route('login'));
        $this->actingAs($inactiveAdmin)->get(route('devices.index'))->assertRedirect(route('login'));
        $this->actingAs($inactiveAdmin)->get(route('leaves.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_restore_requires_confirmed_password_before_the_gate(): void
    {
        // password.confirm middleware runs before the controller gate:
        // WITHOUT a confirmed password, even a forbidden role is
        // redirected to confirm-password instead of 403.
        $this->actingAs($this->staffUser)
            ->post(route('backups.restore', ['file' => 'missing.enc']))
            ->assertRedirect(route('password.confirm'));

        // WITH a confirmed password the gate decides: forbidden roles 403.
        $this->checkWithConfirmedPassword($this->staffUser, [
            ['POST', route('backups.restore', ['file' => 'missing.enc']), null, 'forbidden'],
        ]);
        $this->checkWithConfirmedPassword($this->hrUser, [
            ['POST', route('backups.restore', ['file' => 'missing.enc']), null, 'forbidden'],
        ]);
    }

    /**
     * Phase 3 routes (Haroon, 2026-12-06): the maker-checker queue,
     * delegations and role templates - per role.
     *
     * Approvals: admin / super_admin only. The requester approving
     * their own request is a 302-with-errors (approveBy refuses),
     * not a 403 - that rule is proven in MakerCheckerTest; here the
     * gate itself is what is covered (non-admins get 403).
     * Delegations + templates: super_admin only.
     */
    public function test_phase3_routes_gate_coverage(): void
    {
        $template = RoleTemplate::create([
            'name' => 'Coverage Template',
            'role' => 'department_manager',
            'description' => 'Gate coverage fixture',
            'rights' => ['role' => [], 'user' => []],
            'created_by' => $this->superAdminUser->id,
        ]);

        // --- Approvals queue: admin + super_admin in, everyone else 403.
        $this->check($this->adminUser, [
            ['GET', route('approvals.index'), null, 'ok'],
        ]);
        $this->check($this->superAdminUser, [
            ['GET', route('approvals.index'), null, 'ok'],
        ]);
        foreach ([$this->hrUser, $this->itUser, $this->managerUser, $this->staffUser] as $user) {
            $this->check($user, [
                ['GET', route('approvals.index'), null, 'forbidden'],
            ]);
        }

        // A pending delete request, filed by the admin, for the
        // approve / reject gate checks below.
        $disposable = $this->makeEmployee('7099', 'Disposable Employee', $this->deptLabs);
        $this->actingAs($this->adminUser)->delete(route('employees.destroy', $disposable));
        $request = ApprovalRequest::query()->where('action', 'employee.delete')->firstOrFail();
        $this->assertSame('pending', $request->status);

        // Second admin approves (redirect) - the delete executes.
        $this->check($this->superAdminUser, [
            ['POST', route('approvals.approve', $request), null, 'redirect'],
        ]);
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertDatabaseMissing('employees', ['id' => $disposable->id]);

        // A second request, for the reject side (and the non-admin 403).
        $disposable2 = $this->makeEmployee('7098', 'Disposable Two', $this->deptLabs);
        $this->actingAs($this->adminUser)->delete(route('employees.destroy', $disposable2));
        $request2 = ApprovalRequest::query()->where('action', 'employee.delete')->where('status', 'pending')->firstOrFail();

        $this->check($this->staffUser, [
            ['POST', route('approvals.approve', $request2), null, 'forbidden'],
            ['POST', route('approvals.reject', $request2), ['decision_note' => 'No.'], 'forbidden'],
        ]);
        $this->check($this->superAdminUser, [
            ['POST', route('approvals.reject', $request2), ['decision_note' => 'Not now.'], 'redirect'],
        ]);
        $this->assertSame('rejected', $request2->fresh()->status);
        $this->assertDatabaseHas('employees', ['id' => $disposable2->id]);

        // --- Delegations: super_admin only.
        $this->check($this->superAdminUser, [
            ['POST', route('users.delegations.store', $this->staffUser), [
                'department_id' => $this->deptLabs->id,
                'expires_at' => Carbon::today()->addDays(5)->toDateString(),
            ], 'redirect'],
        ]);
        $delegation = \App\Models\Delegation::query()->where('user_id', $this->staffUser->id)->firstOrFail();
        $this->check($this->adminUser, [
            ['POST', route('users.delegations.store', $this->otherStaffUser), [
                'department_id' => $this->deptLabs->id,
                'expires_at' => Carbon::today()->addDays(5)->toDateString(),
            ], 'forbidden'],
            ['POST', route('delegations.revoke', $delegation), null, 'forbidden'],
        ]);
        $this->check($this->staffUser, [
            ['POST', route('users.delegations.store', $this->otherStaffUser), [
                'department_id' => $this->deptLabs->id,
                'expires_at' => Carbon::today()->addDays(5)->toDateString(),
            ], 'forbidden'],
        ]);
        $this->check($this->superAdminUser, [
            ['POST', route('delegations.revoke', $delegation), null, 'redirect'],
        ]);
        $this->assertNotNull($delegation->fresh()->revoked_at);

        // --- Role templates: super_admin only (create / edit / apply / delete).
        $this->check($this->superAdminUser, [
            ['GET', route('role-templates.create'), null, 'ok'],
            ['GET', route('role-templates.edit', $template), null, 'ok'],
        ]);
        $this->check($this->adminUser, [
            ['GET', route('role-templates.create'), null, 'forbidden'],
            ['POST', route('role-templates.store'), ['name' => 'Nope', 'role' => 'department_manager'], 'forbidden'],
            ['GET', route('role-templates.edit', $template), null, 'forbidden'],
            ['PUT', route('role-templates.update', $template), ['name' => 'Nope'], 'forbidden'],
            ['DELETE', route('role-templates.destroy', $template), null, 'forbidden'],
            ['POST', route('users.apply-template', $this->staffUser), ['template_id' => $template->id], 'forbidden'],
        ]);
        $this->check($this->staffUser, [
            ['GET', route('role-templates.create'), null, 'forbidden'],
        ]);
        $this->check($this->superAdminUser, [
            ['POST', route('users.apply-template', $this->staffUser), ['template_id' => $template->id], 'redirect'],
            ['PUT', route('role-templates.update', $template), ['name' => 'Coverage Template Renamed'], 'redirect'],
            ['DELETE', route('role-templates.destroy', $template), null, 'redirect'],
        ]);
        $this->assertDatabaseMissing('role_templates', ['id' => $template->id]);
        $this->assertSame('department_manager', $this->staffUser->fresh()->role);
    }
}
