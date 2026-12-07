<?php

namespace Tests\Feature;

use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\SentAttendanceAlert;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * HR can change the Employee ID (Haroon, 2026-12-07): HR ke paas
 * employee code badalne ka haq hai, admin jaisa. Punches
 * employee_id STRING se bandhe hain, is liye code badalne par
 * purani punches naye code par le jayi jati hain, warna history
 * gayab ho jati. Role / active status HR ko nahi milte, woh
 * admin-only rehte hain. Apna khud ka code kabhi nahi badal
 * sakta (self-edit protection). Dedup collision guard ka koi
 * test nahi hai: FK + unique rule ki wajah se woh app se kabhi
 * trigger nahi hota, sirf defense-in-depth hai.
 */
class HrChangeEmployeeIdTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptLabs;
    protected Shift $shift;
    protected Employee $hrEmployee;
    protected Employee $itEmployee;
    protected Employee $plainEmployee;
    protected Employee $target;
    protected Employee $other;
    protected User $hrUser;
    protected User $itUser;
    protected User $plainUser;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');

        $this->deptLabs = Department::create(['name' => 'Computing Labs']);
        $this->shift = Shift::create([
            'name' => 'Day Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $this->hrEmployee = $this->makeEmployee('7001', 'HR User', 'hr@uni.local');
        $this->hrEmployee->role = 'hr';
        $this->hrEmployee->save();
        $this->itEmployee = $this->makeEmployee('7002', 'IT User', 'it@uni.local');
        $this->itEmployee->role = 'it';
        $this->itEmployee->save();
        $this->plainEmployee = $this->makeEmployee('7003', 'Plain User', 'plain@uni.local');
        $this->target = $this->makeEmployee('7043', 'Ali Hassan', 'ali.hassan@nu.edu.pk');
        $this->other = $this->makeEmployee('7044', 'Other Staff', 'other@nu.edu.pk');

        $this->hrUser = $this->makeUser('hr@uni.local', $this->hrEmployee, 'hr');
        $this->itUser = $this->makeUser('it@uni.local', $this->itEmployee, 'it');
        $this->plainUser = $this->makeUser('plain@uni.local', $this->plainEmployee, 'employee');
    }

    protected function makeEmployee(string $code, string $name, ?string $email = null): Employee
    {
        $employee = Employee::create([
            'employee_id' => $code,
            'name' => $name,
            'designation' => 'Assistant',
            'email' => $email,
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

    /** HR ke liye update payload (form jaisa). */
    protected function payload(Employee $employee, array $overrides = []): array
    {
        return array_merge([
            'employee_id' => $employee->employee_id,
            'name' => $employee->name,
            'designation' => $employee->designation,
            'email' => $employee->email,
            'department_id' => $employee->department_id,
            'shift_id' => $employee->shift_id,
            'campus' => $employee->campus,
            'is_active' => 1,
            'auto_checkout_enabled' => 0,
            'biometric_consent' => 0,
        ], $overrides);
    }

    protected function punch(string $code, string $at, string $type = 'in', ?string $device = null): AttendancePunch
    {
        return AttendancePunch::create([
            'employee_id' => $code,
            'punch_time' => $at,
            'punch_type' => $type,
            'source' => 'biometric',
            'device_serial' => $device,
        ]);
    }

    /** 1x1 JPEG bytes (RouteGateCoverageTest jaisa). */
    protected function jpegBytes(): string
    {
        return base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDASIAAhEBAxEB/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/xAAUAQEAAAAAAAAAAAAAAAAAAAAA/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAwDAQACEQMRAD8AvwH/2Q==');
    }

    public function test_hr_sees_editable_employee_id_and_data_sections(): void
    {
        $response = $this->actingAs($this->hrUser)
            ->get(route('employees.edit', $this->target));

        $response->assertOk();
        $response->assertDontSee('Only Admin or HR can change the Employee ID.');
        $response->assertSee('Specialization');
        $response->assertSee('Department and Shift');
        $response->assertSee('Joining Date');
        $response->assertDontSee('Role and Status');
    }

    public function test_it_still_sees_readonly_employee_id(): void
    {
        $response = $this->actingAs($this->itUser)
            ->get(route('employees.edit', $this->target));

        $response->assertOk();
        $response->assertSee('Only Admin or HR can change the Employee ID.');
    }

    public function test_hr_can_change_employee_id(): void
    {
        $response = $this->actingAs($this->hrUser)
            ->put(route('employees.update', $this->target), $this->payload($this->target, [
                'employee_id' => '7050',
            ]));

        $response->assertRedirect(route('dashboard'));
        $this->assertSame('7050', $this->target->fresh()->employee_id);
    }

    public function test_hr_change_moves_punches_to_new_code(): void
    {
        $this->punch('7043', '2026-12-06 08:40:00', 'in');
        $this->punch('7043', '2026-12-06 17:14:00', 'out');

        $this->actingAs($this->hrUser)
            ->put(route('employees.update', $this->target), $this->payload($this->target, [
                'employee_id' => '7050',
            ]));

        $this->assertSame('7050', $this->target->fresh()->employee_id);
        $this->assertSame(0, AttendancePunch::where('employee_id', '7043')->count());
        $this->assertSame(2, AttendancePunch::where('employee_id', '7050')->count());
        $this->assertSame(2, $this->target->fresh()->punches()->count());
    }

    public function test_hr_change_moves_alert_dedup_to_new_code(): void
    {
        $this->assertTrue(SentAttendanceAlert::claim('7043', '2026-12-06', 'missed_checkin'));

        $this->actingAs($this->hrUser)
            ->put(route('employees.update', $this->target), $this->payload($this->target, [
                'employee_id' => '7050',
            ]));

        $this->assertSame(0, SentAttendanceAlert::where('employee_id', '7043')->count());
        $this->assertSame(1, SentAttendanceAlert::where('employee_id', '7050')->count());
        $this->assertFalse(SentAttendanceAlert::claim('7050', '2026-12-06', 'missed_checkin'));
    }

    public function test_hr_change_renames_staged_photo_and_attaches_it(): void
    {
        Storage::disk('local')->put('staged-photos/7043.jpg', $this->jpegBytes());
        $this->assertNull($this->target->fresh()->photo_path);

        $this->actingAs($this->hrUser)
            ->put(route('employees.update', $this->target), $this->payload($this->target, [
                'employee_id' => '7050',
            ]));

        $fresh = $this->target->fresh();
        $this->assertSame('7050', $fresh->employee_id);
        $this->assertNotNull($fresh->photo_path);
        Storage::disk('local')->assertMissing('staged-photos/7043.jpg');
        Storage::disk('local')->assertMissing('staged-photos/7050.jpg');
    }

    public function test_employee_id_must_stay_unique(): void
    {
        $response = $this->actingAs($this->hrUser)
            ->put(route('employees.update', $this->target), $this->payload($this->target, [
                'employee_id' => '7044',
            ]));

        $response->assertSessionHasErrors('employee_id');
        $this->assertSame('7043', $this->target->fresh()->employee_id);
    }

    public function test_plain_employee_cannot_edit(): void
    {
        $response = $this->actingAs($this->plainUser)
            ->put(route('employees.update', $this->target), $this->payload($this->target, [
                'employee_id' => '7050',
            ]));

        $response->assertForbidden();
        $this->assertSame('7043', $this->target->fresh()->employee_id);
    }

    public function test_hr_cannot_change_role(): void
    {
        $this->actingAs($this->hrUser)
            ->put(route('employees.update', $this->target), $this->payload($this->target, [
                'role' => 'admin',
            ]));

        $this->assertSame('employee', $this->target->fresh()->role);

        $this->actingAs($this->hrUser)
            ->put(route('employees.update', $this->target), $this->payload($this->target, [
                'role' => 'department_manager',
            ]));

        $this->assertSame('employee', $this->target->fresh()->role);
    }

    public function test_hr_cannot_change_own_employee_id(): void
    {
        $response = $this->actingAs($this->hrUser)
            ->put(route('employees.update', $this->hrEmployee), $this->payload($this->hrEmployee, [
                'employee_id' => '7050',
            ]));

        $response->assertRedirect(route('dashboard'));
        $this->assertSame('7001', $this->hrEmployee->fresh()->employee_id);
    }

    public function test_it_cannot_change_employee_id(): void
    {
        $response = $this->actingAs($this->itUser)
            ->put(route('employees.update', $this->target), $this->payload($this->target, [
                'employee_id' => '7050',
            ]));

        $response->assertRedirect(route('dashboard'));
        $this->assertSame('7043', $this->target->fresh()->employee_id);
    }

    public function test_hr_can_change_department_and_joining_date(): void
    {
        $deptOther = Department::create(['name' => 'IT Services']);

        $this->actingAs($this->hrUser)
            ->put(route('employees.update', $this->target), $this->payload($this->target, [
                'department_id' => $deptOther->id,
                'joining_date' => '2026-01-15',
            ]));

        $fresh = $this->target->fresh();
        $this->assertSame($deptOther->id, $fresh->department_id);
        $this->assertSame('2026-01-15', $fresh->joining_date->format('Y-m-d'));
    }
}
