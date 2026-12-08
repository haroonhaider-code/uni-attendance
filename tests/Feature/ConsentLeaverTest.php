<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaverChecklist;
use App\Models\PunchCorrectionRequest;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Consent + leaver (Haroon, 2026-12-06 - E1, E2):
 *
 * - E1: biometric consent default OFF; Admin/HR grant/revoke kar
 *   sakte hain (timestamp ke saath); IT/DM nahi badal sakte.
 * - E2: deactivation par leaver checklist khulti hai (photo +
 *   login AUTO done, device template MANUAL pending), photo file
 *   delete hoti hai, audit entry banti hai; device item sirf
 *   Admin/HR tick kar sakta hai.
 * - E2 guards (pehle se maujood - yahan verify, dobara nahi banaye):
 *   inactive employee ke liye manual punch aur correction approval
 *   dono refuse hote hain.
 */
class ConsentLeaverTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptLabs;
    protected Shift $shift;
    protected User $adminUser;
    protected User $hrUser;
    protected User $itUser;
    protected User $staffUser;
    protected Employee $staffEmployee;

    protected function setUp(): void
    {
        parent::setUp();

        // Q8 (security audit 2026-12-08): photo private (local)
        // disk par hai, is liye fake bhi wahi.
        Storage::fake('local');

        $this->deptLabs = Department::create(['name' => 'Computing Labs']);
        $this->shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $adminEmployee = $this->makeEmployee('7001', 'Admin User', $this->deptLabs);
        $hrEmployee = $this->makeEmployee('7005', 'HR User', $this->deptLabs);
        $itEmployee = $this->makeEmployee('7006', 'IT User', $this->deptLabs);
        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User', $this->deptLabs);

        $this->adminUser = $this->makeUser('admin@uni.local', $adminEmployee, 'admin');
        $this->hrUser = $this->makeUser('hr@uni.local', $hrEmployee, 'hr');
        $this->itUser = $this->makeUser('it@uni.local', $itEmployee, 'it');
        $this->staffUser = $this->makeUser('staff@uni.local', $this->staffEmployee, 'employee');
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
        $user->role = $role;
        $user->save();

        return $user->fresh();
    }

    /** E1: naye employee ki consent default OFF hoti hai. */
    public function test_new_employee_has_no_biometric_consent_by_default(): void
    {
        $this->assertFalse($this->staffEmployee->fresh()->hasBiometricConsent());
        $this->assertNull($this->staffEmployee->fresh()->biometric_consent_at);
    }

    /** E1: Admin consent grant kar sakta hai - timestamp ke saath. */
    public function test_admin_can_grant_biometric_consent(): void
    {
        $this->actingAs($this->adminUser)
            ->patch(route('employees.update', $this->staffEmployee), $this->updatePayload(['biometric_consent' => 1]))
            ->assertRedirect();

        $fresh = $this->staffEmployee->fresh();
        $this->assertTrue($fresh->hasBiometricConsent());
        $this->assertNotNull($fresh->biometric_consent_at);

        $this->actingAs($this->adminUser)
            ->get(route('employees.show', $this->staffEmployee))
            ->assertOk()
            ->assertSee('Biometric Consent')
            ->assertSee('Given');
    }

    /** E1: consent wapas lene par timestamp bhi saaf hota hai. */
    public function test_admin_can_revoke_biometric_consent(): void
    {
        $this->staffEmployee->biometric_consent = true;
        $this->staffEmployee->biometric_consent_at = now();
        $this->staffEmployee->save();

        $this->actingAs($this->adminUser)
            ->patch(route('employees.update', $this->staffEmployee), $this->updatePayload(['biometric_consent' => 0]))
            ->assertRedirect();

        $fresh = $this->staffEmployee->fresh();
        $this->assertFalse($fresh->hasBiometricConsent());
        $this->assertNull($fresh->biometric_consent_at);
    }

    /** E1: IT consent nahi badal sakta - crafted request bhi nahi. */
    public function test_it_cannot_change_biometric_consent(): void
    {
        $this->actingAs($this->itUser)
            ->patch(route('employees.update', $this->staffEmployee), $this->updatePayload(['biometric_consent' => 1]))
            ->assertRedirect();

        $this->assertFalse($this->staffEmployee->fresh()->hasBiometricConsent());
    }

    /** E2: deactivation par checklist + photo delete + audit. */
    public function test_deactivation_opens_leaver_checklist_and_deletes_photo(): void
    {
        $photoPath = 'profile-photos/test-7002.jpg';
        Storage::disk('local')->put($photoPath, 'fake-jpg-bytes');
        $this->staffEmployee->photo_path = $photoPath;
        $this->staffEmployee->save();
        $this->staffUser->photo_path = $photoPath;
        $this->staffUser->save();

        $this->actingAs($this->adminUser)
            ->patch(route('employees.update', $this->staffEmployee), $this->updatePayload(['is_active' => 0]))
            ->assertRedirect();

        $fresh = $this->staffEmployee->fresh();
        $this->assertFalse((bool) $fresh->is_active);
        $this->assertNull($fresh->photo_path);
        $this->assertNull($this->staffUser->fresh()->photo_path);
        $this->assertTrue(Storage::disk('local')->missing($photoPath), 'Leaver ki photo file delete honi chahiye.');

        $checklist = LeaverChecklist::where('employee_id', $fresh->id)->firstOrFail();
        $this->assertSame('open', $checklist->status);
        $this->assertTrue((bool) $checklist->items['photo_deleted']['done']);
        $this->assertTrue((bool) $checklist->items['login_deactivated']['done']);
        $this->assertFalse((bool) $checklist->items['device_template_deleted']['done']);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'employee.leaver_checklist_opened',
            'auditable_type' => Employee::class,
            'auditable_id' => $fresh->id,
        ]);

        $this->actingAs($this->adminUser)
            ->get(route('employees.show', $this->staffEmployee))
            ->assertOk()
            ->assertSee('Leaver Checklist')
            ->assertSee('Fingerprint template device');
    }

    /** E2: device item sirf Admin/HR tick kar sakta hai; sab done = completed. */
    public function test_device_template_item_can_be_ticked_by_admin_only(): void
    {
        $this->deactivateStaff();

        // Deactivated staff khud to login hi nahi kar sakta
        // (EnsureActiveAccount) - 403 check ke liye ek ACTIVE
        // plain employee istemal karo.
        $otherEmployee = $this->makeEmployee('7003', 'Other User', $this->deptLabs);
        $otherUser = $this->makeUser('other@uni.local', $otherEmployee, 'employee');

        $this->actingAs($otherUser)
            ->patch(route('employees.leaver-checklist.update', $this->staffEmployee), ['item' => 'device_template_deleted', 'done' => 1])
            ->assertForbidden();

        $this->actingAs($this->adminUser)
            ->patch(route('employees.leaver-checklist.update', $this->staffEmployee), ['item' => 'device_template_deleted', 'done' => 1])
            ->assertRedirect();

        $checklist = LeaverChecklist::where('employee_id', $this->staffEmployee->id)->firstOrFail();
        $this->assertTrue((bool) $checklist->items['device_template_deleted']['done']);
        $this->assertSame('completed', $checklist->status);
        $this->assertNotNull($checklist->completed_at);
    }

    /** E2 guard (verify): inactive employee ke liye manual punch refuse hota hai. */
    public function test_manual_punch_for_inactive_employee_is_refused(): void
    {
        $this->deactivateStaff();

        $this->actingAs($this->adminUser)
            ->post(route('punches.store'), [
                'employee_id' => '7002',
                'punch_time' => now()->subHour()->format('Y-m-d H:i:s'),
                'punch_type' => 'in',
            ])
            ->assertSessionHasErrors('employee_id');

        $this->assertDatabaseCount('attendance_punches', 0);
    }

    /** E2 guard (verify): inactive employee ki correction approve nahi hoti. */
    public function test_correction_for_inactive_employee_cannot_be_approved(): void
    {
        $this->deactivateStaff();

        $correction = PunchCorrectionRequest::create([
            'employee_id' => $this->staffEmployee->id,
            'date' => now()->subDay()->toDateString(),
            'punch_type' => 'in',
            'claimed_in' => '09:00',
            'reason' => 'Missed punch.',
        ]);

        $this->actingAs($this->hrUser)
            ->post(route('punch-corrections.approve', $correction))
            ->assertSessionHasErrors('correction');

        $this->assertSame('pending', $correction->fresh()->status);
        $this->assertDatabaseCount('attendance_punches', 0);
    }

    protected function updatePayload(array $overrides = []): array
    {
        return array_merge([
            'employee_id' => '7002',
            'name' => 'Staff User',
            'role' => 'employee',
            'is_active' => 1,
            'biometric_consent' => 0,
        ], $overrides);
    }

    protected function deactivateStaff(): void
    {
        $this->actingAs($this->adminUser)
            ->patch(route('employees.update', $this->staffEmployee), $this->updatePayload(['is_active' => 0]))
            ->assertRedirect();
        $this->assertFalse((bool) $this->staffEmployee->fresh()->is_active);
    }
}
