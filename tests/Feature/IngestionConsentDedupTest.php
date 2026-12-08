<?php

namespace Tests\Feature;

use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Device;
use App\Models\DeviceIngestionLog;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * H-1 + M-7 (2026-12-07, fix/ingestion-auth).
 *
 * WHAT THIS COVERS:
 * - H-1: a fingerprint punch for an employee who never gave
 *   biometric consent is REJECTED at ADMS ingestion (logged with
 *   reason no_biometric_consent) and on the manual punch path
 *   (validation error, no punch stored). A consenting employee's
 *   punch is accepted on both paths.
 * - M-7: a device re-sending the same punch 1 second apart does
 *   NOT create a duplicate - the second line is a duplicate
 *   (60-second window). A punch 70 seconds later IS a new punch.
 *
 * WHAT THIS DOES NOT COVER: the real K40 Pro (simulated lines
 * only), and the consent form itself (ConsentLeaverTest covers
 * granting/revoking consent).
 *
 * Run: php8.4 vendor/bin/phpunit --filter=IngestionConsentDedupTest
 */
class IngestionConsentDedupTest extends TestCase
{
    use RefreshDatabase;

    protected Department $dept;
    protected Shift $shift;
    protected User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dept = Department::create(['name' => 'Computing Labs']);
        $this->shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $adminEmployee = Employee::create([
            'employee_id' => '7001',
            'name' => 'Admin User',
            'designation' => 'Assistant',
            'department_id' => $this->dept->id,
            'shift_id' => $this->shift->id,
            'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $adminEmployee->role = 'admin';
        $adminEmployee->save();

        $this->adminUser = User::factory()->create([
            'name' => 'Admin User',
            'email' => 'admin@uni.local',
            'employee_id' => $adminEmployee->id,
        ]);
        $this->adminUser->role = 'admin';
        $this->adminUser->save();
    }

    protected function makeEmployee(string $employeeId, bool $consent = false): Employee
    {
        $employee = Employee::create([
            'employee_id' => $employeeId,
            'name' => 'Employee '.$employeeId,
            'designation' => 'Assistant',
            'department_id' => $this->dept->id,
            'shift_id' => $this->shift->id,
            'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $employee->role = 'employee';
        if ($consent) {
            $employee->biometric_consent = true;
            $employee->biometric_consent_at = now();
        }
        $employee->save();

        return $employee->fresh();
    }

    protected function makeDevice(array $overrides = []): Device
    {
        // Group F (2026-12-09): secured by default - IP 127.0.0.1,
        // comm key 'secret123', require on.
        $device = Device::create(array_merge([
            'name' => 'K40 Pro Main',
            'brand' => 'ZKTeco',
            'model' => 'K40 Pro',
            'serial' => 'SN1001',
            'ip_address' => '127.0.0.1',
            'connection_type' => 'adms_push',
            'is_active' => true,
        ], $overrides));
        $device->comm_key_hash = hash('sha256', (string) ($overrides['comm_key'] ?? 'secret123'));
        if (array_key_exists('comm_key', $overrides) && $overrides['comm_key'] === null) {
            $device->comm_key_hash = null;
        }
        $device->require_comm_key = (bool) ($overrides['require_comm_key'] ?? true);
        if (array_key_exists('adms_legacy_insecure', $overrides)) {
            $device->adms_legacy_insecure = (bool) $overrides['adms_legacy_insecure'];
        }
        $device->save();

        return $device->fresh();
    }

    protected function attlogLine(string $pin, string $time, int $status = 0, int $verify = 1): string
    {
        return $pin."\t".$time."\t".$status."\t".$verify."\t0";
    }

    protected function pushAttlog(string $serial, string $body)
    {
        // Group F (2026-12-09): secured device ki key bhejte hain.
        return $this->call(
            'POST',
            '/iclock/cdata?SN='.$serial.'&table=ATTLOG',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'text/plain', 'HTTP_X_ADMS_KEY' => 'secret123'],
            $body
        );
    }

    /** H-1 (ADMS): no-consent employee ka punch reject hota hai aur log hota hai. */
    public function test_adms_punch_without_consent_is_rejected_and_logged(): void
    {
        $this->makeEmployee('7002', false);
        $this->makeDevice();

        $this->pushAttlog('SN1001', $this->attlogLine('7002', now()->format('Y-m-d H:i:s'), 0, 1))
            ->assertOk()->assertSee('OK');

        $this->assertDatabaseCount('attendance_punches', 0);
        $log = DeviceIngestionLog::firstOrFail();
        $this->assertSame('rejected', $log->result);
        $this->assertSame('no_biometric_consent', $log->reason);
    }

    /** H-1 (ADMS): consenting employee ka punch accept hota hai. */
    public function test_adms_punch_with_consent_is_accepted(): void
    {
        $this->makeEmployee('7002', true);
        $this->makeDevice();

        $this->pushAttlog('SN1001', $this->attlogLine('7002', now()->format('Y-m-d H:i:s'), 0, 1))
            ->assertOk()->assertSee('OK');

        $this->assertDatabaseCount('attendance_punches', 1);
        $this->assertSame('accepted', DeviceIngestionLog::firstOrFail()->result);
    }

    /** H-1 (manual): no-consent employee ke liye manual punch refuse hota hai. */
    public function test_manual_punch_without_consent_is_refused(): void
    {
        $this->makeEmployee('7002', false);

        $this->actingAs($this->adminUser)
            ->post(route('punches.store'), [
                'employee_id' => '7002',
                'punch_time' => now()->subHour()->format('Y-m-d H:i:s'),
                'punch_type' => 'in',
            ])
            ->assertSessionHasErrors('employee_id');

        $this->assertDatabaseCount('attendance_punches', 0);
    }

    /** H-1 (manual): consenting employee ke liye manual punch record hota hai. */
    public function test_manual_punch_with_consent_is_recorded(): void
    {
        $this->makeEmployee('7002', true);

        $this->actingAs($this->adminUser)
            ->post(route('punches.store'), [
                'employee_id' => '7002',
                'punch_time' => now()->subHour()->format('Y-m-d H:i:s'),
                'punch_type' => 'in',
            ])
            ->assertRedirect(route('punches.index'));

        $this->assertDatabaseCount('attendance_punches', 1);
    }

    /** M-7: 1 second ke farq se dobara bheja punch duplicate hai, doosri punch nahi banti. */
    public function test_resent_punch_one_second_apart_is_a_duplicate(): void
    {
        $this->makeEmployee('7002', true);
        $this->makeDevice();

        $first = $this->attlogLine('7002', now()->subSeconds(30)->format('Y-m-d H:i:s'), 0, 1);
        $resent = $this->attlogLine('7002', now()->subSeconds(29)->format('Y-m-d H:i:s'), 0, 1);

        $this->pushAttlog('SN1001', $first)->assertOk();
        $this->pushAttlog('SN1001', $resent)->assertOk();

        $this->assertDatabaseCount('attendance_punches', 1);
        $secondLog = DeviceIngestionLog::orderByDesc('id')->firstOrFail();
        $this->assertSame('duplicate', $secondLog->result);
        $this->assertSame('duplicate', $secondLog->reason);
    }

    /** M-7: 60 second se zyada farq ho to punch nayi hai, duplicate nahi. */
    public function test_punch_more_than_sixty_seconds_apart_is_a_new_punch(): void
    {
        $this->makeEmployee('7002', true);
        $this->makeDevice();

        $first = $this->attlogLine('7002', now()->subSeconds(100)->format('Y-m-d H:i:s'), 0, 1);
        // Group F (R11, 2026-12-09): doosri punch Out hai - In ke
        // baad In alternation reject karta, is liye dedupe test
        // In -> Out se hota hai (70 second ka farq phir bhi nayi
        // punch hai, duplicate nahi).
        $later = $this->attlogLine('7002', now()->subSeconds(29)->format('Y-m-d H:i:s'), 1, 1);

        $this->pushAttlog('SN1001', $first)->assertOk();
        $this->pushAttlog('SN1001', $later)->assertOk();

        $this->assertDatabaseCount('attendance_punches', 2);
        $this->assertSame('accepted', DeviceIngestionLog::orderByDesc('id')->firstOrFail()->result);
    }
}
