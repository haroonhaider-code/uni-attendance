<?php

namespace Tests\Feature;

use App\Casts\LegacyEncrypted;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Audit + alerts + docs (Haroon, 2026-12-06 - C3, G3, D6):
 *
 * - C3: roster assignment / preferences ki tabdeeli audit log mein.
 * - G3: naye user ki email_notifications default ON; migration
 *   maujooda Admin/HR/IT ko ON karti hai (plain employee nahi).
 * - D6: decrypt failure LOUD - payload ki shakal wali value jo
 *   decrypt na ho, woh Log::error likhti hai; legacy plaintext
 *   khamoshi se as-is milta hai.
 */
class SecurityAuditAlertsTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptLabs;
    protected Department $deptSecurity;
    protected Shift $shift;
    protected User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->deptLabs = Department::create(['name' => 'Computing Labs']);
        $this->deptSecurity = Department::create(['name' => 'Security']);
        $this->shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $adminEmployee = $this->makeEmployee('7001', 'Admin User', $this->deptLabs);
        $this->adminUser = $this->makeUser('admin@uni.local', $adminEmployee, 'admin');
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

    /** C3: guard ki assignment badle to audit log mein aaye. */
    public function test_roster_assignment_change_is_audited(): void
    {
        $guard = $this->makeEmployee('7101', 'Guard One', $this->deptSecurity);
        $newShift = Shift::create([
            'name' => 'Night Shift',
            'start_time' => '20:00', 'late_time' => '21:00',
            'min_exit_time' => '02:00', 'end_time' => '04:00',
        ]);

        $this->actingAs($this->adminUser)
            ->patch(route('security-roster.update', $guard), ['shift_id' => $newShift->id])
            ->assertRedirect();

        $log = AuditLog::query()
            ->where('action', 'security_roster.assignment_updated')
            ->where('auditable_type', Employee::class)
            ->where('auditable_id', $guard->id)
            ->firstOrFail();

        // new_values / old_values model par 'array' cast hain.
        $new = $log->new_values;
        $this->assertSame($newShift->id, $new['shift_id']);
        $old = $log->old_values;
        $this->assertSame($this->shift->id, $old['shift_id']);
    }

    /** C3: roster section toggles badle to audit log mein aaye. */
    public function test_roster_preferences_change_is_audited(): void
    {
        $this->actingAs($this->adminUser)
            ->post(route('security-roster.preferences'), ['sections' => ['duty', 'roster']])
            ->assertRedirect();

        $log = AuditLog::query()
            ->where('action', 'security_roster.preferences_updated')
            ->where('auditable_type', User::class)
            ->where('auditable_id', $this->adminUser->id)
            ->firstOrFail();

        $new = $log->new_values;
        $this->assertSame(['duty', 'roster'], $new['security_roster_sections']);
    }

    /** G3: naye user ki email_notifications default ON hai. */
    public function test_new_user_has_email_notifications_on_by_default(): void
    {
        $employee = $this->makeEmployee('7002', 'Staff User', $this->deptLabs);
        $user = User::factory()->create([
            'name' => 'Staff User',
            'email' => 'staff@uni.local',
            'employee_id' => $employee->id,
        ]);

        $this->assertTrue((bool) $user->fresh()->email_notifications);
    }

    /** G3: migration maujooda Admin/HR/IT ko ON karti hai, employee ko nahi. */
    public function test_migration_enables_email_notifications_for_admin_hr_it_only(): void
    {
        // setUp ka admin (7001 / admin@uni.local) pehle se hai - is
        // test ke users ke codes/emails alag hone chahiye.
        $roles = [
            'admin' => ['code' => '7011', 'email' => 'admin2@uni.local'],
            'hr' => ['code' => '7015', 'email' => 'hr2@uni.local'],
            'it' => ['code' => '7016', 'email' => 'it2@uni.local'],
            'employee' => ['code' => '7012', 'email' => 'employee2@uni.local'],
        ];
        foreach ($roles as $role => $data) {
            $employee = $this->makeEmployee($data['code'], ucfirst($role).' User', $this->deptLabs);
            $user = $this->makeUser($data['email'], $employee, $role);
            // Model default ON hai - migration test ke liye zabardasti OFF karo.
            DB::table('users')->where('id', $user->id)->update(['email_notifications' => false]);
        }

        $migration = require database_path('migrations/2026_12_06_000012_enable_email_notifications_for_admin_hr_it.php');
        $migration->up();

        $this->assertTrue((bool) User::where('email', 'admin2@uni.local')->first()->email_notifications);
        $this->assertTrue((bool) User::where('email', 'hr2@uni.local')->first()->email_notifications);
        $this->assertTrue((bool) User::where('email', 'it2@uni.local')->first()->email_notifications);
        $this->assertFalse((bool) User::where('email', 'employee2@uni.local')->first()->email_notifications);
    }

    /** D6: payload ki shakal wali value decrypt na ho to LOUD error log hota hai. */
    public function test_corrupt_encrypted_payload_logs_loud_error(): void
    {
        Log::spy();

        // Asli payload ki shakal (base64 JSON: iv + value + mac),
        // lekin MAC galat - decrypt kabhi nahi hoga.
        $fakePayload = base64_encode(json_encode([
            'iv' => base64_encode(random_bytes(16)),
            'value' => base64_encode('secret'),
            'mac' => str_repeat('0', 64),
        ]));

        $result = LegacyEncrypted::decryptOrOriginal($fakePayload, 'Employee', 'date_of_birth');

        $this->assertSame($fakePayload, $result, 'Read path kabhi nahi girta - original wapas milta hai.');
        Log::shouldHaveReceived('error')
            ->withArgs(fn ($message) => str_contains($message, 'decryption FAILED'));
    }

    /** D6: legacy plaintext khamoshi se as-is milta hai - koi error nahi. */
    public function test_legacy_plaintext_returns_as_is_without_error(): void
    {
        Log::spy();

        $result = LegacyEncrypted::decryptOrOriginal('1990-05-12', 'Employee', 'date_of_birth');

        $this->assertSame('1990-05-12', $result);
        Log::shouldNotHaveReceived('error');
    }
}
