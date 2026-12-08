<?php

namespace Tests\Feature;

use App\Models\AttendancePunch;
use App\Models\Device;
use App\Models\DeviceIngestionLog;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Red-team Group F (R1 + R8 + R11, 2026-12-09).
 *
 * WHAT THIS COVERS:
 * - R1 CRITICAL: a fake punch with only a device serial (no comm
 *   key, no allowed IP) is refused with 401 - for a new device and
 *   for a device whose key was never set. The correct comm key +
 *   allowed IP is still accepted.
 * - R8 HIGH: a device with no IP configured refuses pushes
 *   (fail-closed, reason ip_missing) - the empty-IP fallback is gone.
 * - R11 MEDIUM: the device's verify code is validated against its
 *   capabilities (face/palm on a K40 Pro is rejected, unknown codes
 *   are rejected), a keypad password punch is stored as source
 *   'password' (never 'biometric'), and the manual punch in/out
 *   alternation check runs on ADMS lines too.
 * - Legacy grace: a device flagged by migration 2026_12_09_000001
 *   keeps accepting pushes without a key (Haroon's live K40 must
 *   not brick), shows the security warning, and clears the flag
 *   once an admin sets the key + IP + requirement.
 * - Device form: a new ADMS device cannot be created without a
 *   comm key, and the device page shows the blocking warning while
 *   the device is insecure.
 *
 * WHAT THIS DOES NOT COVER: the real K40 Pro on the campus LAN -
 * these tests push simulated lines. Whether the real firmware
 * actually sends the comm key on its pushes is still a live-test
 * question (see the device page warning step 3).
 *
 * Run: php8.4 vendor/bin/phpunit --filter=AdmsRedTeamGroupFTest
 */
class AdmsRedTeamGroupFTest extends TestCase
{
    use RefreshDatabase;

    protected function makeEmployee(string $employeeId): Employee
    {
        $employee = Employee::create([
            'employee_id' => $employeeId,
            'name' => 'Employee '.$employeeId,
            'designation' => 'Assistant',
            'campus' => 'CFD Campus',
            'biometric_consent' => true,
        ]);
        $employee->is_active = true;
        $employee->save();

        return $employee->fresh();
    }

    protected function makeDevice(array $overrides = [], ?string $commKey = 'secret123', bool $requireKey = true): Device
    {
        $device = Device::create(array_merge([
            'name' => 'K40 Pro Main',
            'brand' => 'ZKTeco',
            'model' => 'K40 Pro',
            'serial' => 'SN1001',
            'ip_address' => '127.0.0.1',
            'connection_type' => 'adms_push',
            'is_active' => true,
        ], $overrides));

        $device->comm_key_hash = $commKey !== null ? hash('sha256', $commKey) : null;
        $device->require_comm_key = $requireKey;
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

    protected function pushAttlog(string $serial, string $body, array $server = [])
    {
        if (! array_key_exists('HTTP_X_ADMS_KEY', $server)) {
            $server['HTTP_X_ADMS_KEY'] = 'secret123';
        }
        if ($server['HTTP_X_ADMS_KEY'] === null) {
            unset($server['HTTP_X_ADMS_KEY']);
        }

        return $this->call(
            'POST',
            '/iclock/cdata?SN='.$serial.'&table=ATTLOG',
            [],
            [],
            [],
            array_merge(['CONTENT_TYPE' => 'text/plain'], $server),
            $body
        );
    }

    protected function adminUser(): User
    {
        $employee = Employee::create([
            'employee_id' => '7001',
            'name' => 'Admin User',
            'designation' => 'Assistant',
            'campus' => 'CFD Campus',
            'biometric_consent' => true,
        ]);
        $employee->role = 'admin';
        $employee->save();

        $user = User::factory()->create([
            'name' => 'Admin User',
            'email' => 'admin@uni.local',
            'employee_id' => $employee->id,
        ]);
        $user->role = 'admin';
        $user->save();

        return $user;
    }

    /** R1: the red-team PoC - serial only, no key, no IP allowlist - is refused. */
    public function test_r1_fake_punch_with_serial_only_is_refused(): void
    {
        $this->makeEmployee('7044');
        // Red-team PoC device: serial only, no key, no IP set.
        $this->makeDevice(['serial' => 'K40-TEST-001', 'ip_address' => null], null, false);

        $this->pushAttlog('K40-TEST-001', $this->attlogLine('7044', now()->format('Y-m-d H:i:s'), 0, 1), ['HTTP_X_ADMS_KEY' => null])
            ->assertStatus(401);

        $this->assertDatabaseCount('attendance_punches', 0);
        $this->assertSame('ip_missing', DeviceIngestionLog::firstOrFail()->reason);
    }

    /** R1: a secured device accepts the correct key + allowed IP. */
    public function test_r1_correct_comm_key_and_allowed_ip_is_accepted(): void
    {
        $this->makeEmployee('7044');
        $this->makeDevice();

        $this->pushAttlog('SN1001', $this->attlogLine('7044', now()->format('Y-m-d H:i:s'), 0, 1))
            ->assertOk();

        $this->assertDatabaseCount('attendance_punches', 1);
        $this->assertSame('accepted', DeviceIngestionLog::firstOrFail()->result);
    }

    /** R1: a secured device refuses a push with no key at all. */
    public function test_r1_secured_device_without_comm_key_is_refused(): void
    {
        $this->makeEmployee('7044');
        $this->makeDevice();

        $this->pushAttlog('SN1001', $this->attlogLine('7044', now()->format('Y-m-d H:i:s'), 0, 1), ['HTTP_X_ADMS_KEY' => null])
            ->assertStatus(401);

        $this->assertDatabaseCount('attendance_punches', 0);
        $this->assertSame('comm_key_required', DeviceIngestionLog::firstOrFail()->reason);
    }

    /** R1: unknown serial is still rejected (the defence that already held). */
    public function test_r1_unknown_serial_is_still_rejected(): void
    {
        $this->makeEmployee('7044');
        $this->makeDevice();

        $this->pushAttlog('UNKNOWN-SN', $this->attlogLine('7044', now()->format('Y-m-d H:i:s'), 0, 1))
            ->assertOk();

        $this->assertDatabaseCount('attendance_punches', 0);
        $this->assertSame('unknown_device', DeviceIngestionLog::firstOrFail()->reason);
    }

    /** R8: the red-team PoC - device with NULL IP accepts nothing now. */
    public function test_r8_null_ip_device_push_is_refused(): void
    {
        $this->makeEmployee('7044');
        // IP NULL, key set: the IP check must still fail closed.
        $this->makeDevice(['serial' => 'K40-NOIP-002', 'ip_address' => null]);

        $this->pushAttlog('K40-NOIP-002', $this->attlogLine('7044', now()->format('Y-m-d H:i:s'), 0, 1))
            ->assertStatus(401);

        $this->assertDatabaseCount('attendance_punches', 0);
        $this->assertSame('ip_missing', DeviceIngestionLog::firstOrFail()->reason);
    }

    /** R8: Device::ipMatches() no longer passes an empty IP. */
    public function test_r8_ip_matches_fails_closed_on_empty_ip(): void
    {
        $device = $this->makeDevice(['ip_address' => null], null, false);

        $this->assertFalse($device->fresh()->ipMatches('127.0.0.1'));
        $this->assertFalse($device->fresh()->ipMatches(null));
    }

    /** R11: verify 0 (password) is stored as source password, not biometric. */
    public function test_r11_password_punch_is_stored_as_password_source(): void
    {
        $this->makeEmployee('7044');
        $this->makeDevice();

        $this->pushAttlog('SN1001', $this->attlogLine('7044', now()->format('Y-m-d H:i:s'), 1, 0))
            ->assertOk();

        $punch = AttendancePunch::firstOrFail();
        $this->assertSame('password', $punch->source);
        $this->assertSame('Password (device keypad)', $punch->sourceLabel());
        $this->assertSame('not_applicable', $punch->verification_status);
        $this->assertNull($punch->verification_factors);
    }

    /** R11: face (verify 15) on a K40 Pro - which has no face camera - is rejected. */
    public function test_r11_face_punch_on_k40_pro_is_rejected(): void
    {
        $this->makeEmployee('7044');
        $this->makeDevice(['model' => 'K40 Pro']);

        $this->pushAttlog('SN1001', $this->attlogLine('7044', now()->format('Y-m-d H:i:s'), 0, 15))
            ->assertOk();

        $this->assertDatabaseCount('attendance_punches', 0);
        $log = DeviceIngestionLog::firstOrFail();
        $this->assertSame('rejected', $log->result);
        $this->assertSame('verify_not_supported', $log->reason);
    }

    /** R11: an unknown verify code is rejected, not stored with no factors. */
    public function test_r11_unknown_verify_code_is_rejected(): void
    {
        $this->makeEmployee('7044');
        $this->makeDevice();

        $this->pushAttlog('SN1001', $this->attlogLine('7044', now()->format('Y-m-d H:i:s'), 0, 99))
            ->assertOk();

        $this->assertDatabaseCount('attendance_punches', 0);
        $this->assertSame('invalid_verify', DeviceIngestionLog::firstOrFail()->reason);
    }

    /** R11: a second In with no Out between is rejected (manual-path alternation). */
    public function test_r11_double_in_punch_is_rejected(): void
    {
        $this->makeEmployee('7044');
        $this->makeDevice();

        $first = $this->attlogLine('7044', now()->subMinutes(5)->format('Y-m-d H:i:s'), 0, 1);
        $second = $this->attlogLine('7044', now()->format('Y-m-d H:i:s'), 0, 1);

        $this->pushAttlog('SN1001', $first)->assertOk();
        $this->pushAttlog('SN1001', $second)->assertOk();

        $this->assertDatabaseCount('attendance_punches', 1);
        $this->assertSame('sequence_violation', DeviceIngestionLog::orderByDesc('id')->firstOrFail()->reason);
    }

    /** R11: a second Out with no In between is rejected too. */
    public function test_r11_double_out_punch_is_rejected(): void
    {
        $this->makeEmployee('7044');
        $this->makeDevice();

        $first = $this->attlogLine('7044', now()->subMinutes(5)->format('Y-m-d H:i:s'), 1, 1);
        $second = $this->attlogLine('7044', now()->format('Y-m-d H:i:s'), 1, 1);

        $this->pushAttlog('SN1001', $first)->assertOk();
        $this->pushAttlog('SN1001', $second)->assertOk();

        $this->assertDatabaseCount('attendance_punches', 1);
        $this->assertSame('sequence_violation', DeviceIngestionLog::orderByDesc('id')->firstOrFail()->reason);
    }

    /** R11: a proper In then Out sequence still lands both punches. */
    public function test_r11_in_then_out_sequence_is_accepted(): void
    {
        $this->makeEmployee('7044');
        $this->makeDevice();

        $body = $this->attlogLine('7044', now()->subMinutes(5)->format('Y-m-d H:i:s'), 0, 1)
            ."\n".$this->attlogLine('7044', now()->format('Y-m-d H:i:s'), 1, 1);

        $this->pushAttlog('SN1001', $body)->assertOk();

        $this->assertDatabaseCount('attendance_punches', 2);
    }

    /** Legacy grace: Haroon's pre-fix K40 (no key, no IP) still pushes until secured. */
    public function test_legacy_device_without_key_or_ip_still_pushes(): void
    {
        $this->makeEmployee('7044');
        $this->makeDevice(['serial' => 'K40-LIVE-001', 'ip_address' => null], null, false);
        Device::where('serial', 'K40-LIVE-001')->update(['adms_legacy_insecure' => true]);

        $this->pushAttlog('K40-LIVE-001', $this->attlogLine('7044', now()->format('Y-m-d H:i:s'), 0, 1), ['HTTP_X_ADMS_KEY' => null])
            ->assertOk();

        $this->assertDatabaseCount('attendance_punches', 1);
    }

    /** Legacy grace: a legacy device with an IP still enforces that IP. */
    public function test_legacy_device_with_ip_still_enforces_ip(): void
    {
        $this->makeEmployee('7044');
        // Push comes from 127.0.0.1, device IP is elsewhere.
        $this->makeDevice(['serial' => 'K40-LIVE-002', 'ip_address' => '192.168.1.20'], null, false);
        Device::where('serial', 'K40-LIVE-002')->update(['adms_legacy_insecure' => true]);

        $this->pushAttlog('K40-LIVE-002', $this->attlogLine('7044', now()->format('Y-m-d H:i:s'), 0, 1), ['HTTP_X_ADMS_KEY' => null])
            ->assertStatus(401);

        $this->assertDatabaseCount('attendance_punches', 0);
        $this->assertSame('ip_mismatch', DeviceIngestionLog::firstOrFail()->reason);
    }

    /** Legacy grace: securing the device on the edit form clears the flag. */
    public function test_legacy_flag_clears_when_device_is_secured(): void
    {
        $device = $this->makeDevice(['ip_address' => '127.0.0.1'], null, false);
        Device::where('id', $device->id)->update(['adms_legacy_insecure' => true]);
        $this->assertTrue($device->fresh()->isAdmsLegacyInsecure());

        $this->actingAs($this->adminUser())
            ->put(route('devices.update', $device), [
                'name' => 'K40 Pro Main',
                'brand' => 'ZKTeco',
                'model' => 'K40 Pro',
                'serial' => 'SN1001',
                'ip_address' => '127.0.0.1',
                'connection_type' => 'adms_push',
                'verification_mode' => 'fingerprint',
                'comm_key' => 'NewKey12345',
                'require_comm_key' => '1',
            ])
            ->assertRedirect();

        $fresh = $device->fresh();
        $this->assertFalse($fresh->isAdmsLegacyInsecure());
        $this->assertTrue($fresh->admsIsSecure());
        $this->assertTrue($fresh->verifyCommKey('NewKey12345'));
    }

    /** A new ADMS device cannot be created without a comm key. */
    public function test_new_adms_device_requires_comm_key(): void
    {
        $this->actingAs($this->adminUser())
            ->post(route('devices.store'), [
                'name' => 'K40 New',
                'brand' => 'ZKTeco',
                'model' => 'K40 Pro',
                'serial' => 'K40NEW001',
                'ip_address' => '127.0.0.1',
                'connection_type' => 'adms_push',
                'verification_mode' => 'fingerprint',
            ])
            ->assertSessionHasErrors('comm_key');

        $this->assertDatabaseMissing('devices', ['serial' => 'K40NEW001']);
    }

    /** A new ADMS device with a key is created secured, never legacy. */
    public function test_new_adms_device_with_key_is_created_secured(): void
    {
        $this->actingAs($this->adminUser())
            ->post(route('devices.store'), [
                'name' => 'K40 New',
                'brand' => 'ZKTeco',
                'model' => 'K40 Pro',
                'serial' => 'K40NEW001',
                'ip_address' => '127.0.0.1',
                'connection_type' => 'adms_push',
                'verification_mode' => 'fingerprint',
                'comm_key' => 'NewKey12345',
            ])
            ->assertRedirect(route('devices.index'));

        $device = Device::where('serial', 'K40NEW001')->firstOrFail();
        $this->assertTrue($device->admsIsSecure());
        $this->assertTrue($device->verifyCommKey('NewKey12345'));
    }

    /** The device page shows the blocking warning while the device is insecure. */
    public function test_device_page_shows_blocking_warning_for_insecure_device(): void
    {
        $device = $this->makeDevice(['ip_address' => null], null, false);
        Device::where('id', $device->id)->update(['adms_legacy_insecure' => true]);

        $this->actingAs($this->adminUser())
            ->get(route('devices.show', $device))
            ->assertOk()
            ->assertSee('ADMS security incomplete')
            ->assertSee('On the machine');
    }

    /** The device page shows no warning once the device is secured. */
    public function test_device_page_shows_no_warning_for_secured_device(): void
    {
        $device = $this->makeDevice();

        $this->actingAs($this->adminUser())
            ->get(route('devices.show', $device))
            ->assertOk()
            ->assertDontSee('ADMS security incomplete');
    }
}
