<?php

namespace Tests\Feature;

use App\Models\AttendancePunch;
use App\Models\Device;
use App\Models\DeviceIngestionLog;
use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Feature tests for ADMS push ingestion (Haroon, 2026-12-06).
 *
 * WHAT THIS COVERS: the whole device-push path - GET /iclock/
 * getrequest (heartbeat, last_seen_at), POST /iclock/cdata with
 * table=ATTLOG (punch lands, deduped, validated, verification
 * evaluated from the device's own Verify code), and the refusals
 * (unknown serial/PIN, inactive device/employee, out-of-window
 * time, IP mismatch, comm-key mismatch, OPERLOG/ATTPHOTO, malformed
 * lines). The tests POST with a raw body and NO CSRF token, exactly
 * like the K40 Pro does - a 200 here also proves the iclock/*
 * CSRF exemption works.
 *
 * WHAT THIS DOES NOT COVER: the real K40 Pro on the campus LAN -
 * these tests push simulated lines. The morning on-site test (real
 * device, real firmware) is still the live check, and the Verify
 * code mapping below is from the public protocol docs, not from a
 * transcript of this exact firmware (see AdmsIngestionService).
 *
 * Run: php8.4 vendor/bin/phpunit --filter=AdmsIngestionTest
 * (Uses the phpunit.xml SQLite in-memory database; never run
 * against the live database.)
 */
class AdmsIngestionTest extends TestCase
{
    use RefreshDatabase;

    protected function makeEmployee(string $employeeId, bool $active = true): Employee
    {
        $employee = Employee::create([
            'employee_id' => $employeeId,
            'name' => 'Employee ' . $employeeId,
            'designation' => 'Assistant',
            'campus' => 'CFD Campus',
            // H-1 (2026-12-07): consent ke baghair punch reject hota
            // hai, is liye test employee ki consent ON rakho - ye
            // sirf test setup hai, asli employee ki consent form se
            // aati hai, test se nahi.
            'biometric_consent' => true,
        ]);
        $employee->is_active = $active;
        $employee->save();

        return $employee->fresh();
    }

    protected function makeDevice(array $overrides = []): Device
    {
        // Group F (2026-12-09): secured by default - IP 127.0.0.1
        // (test requests come from there), comm key 'secret123',
        // require on. A test that needs the old insecure device
        // passes its own overrides (or 'adms_legacy_insecure').
        $device = Device::create(array_merge([
            'name' => 'K40 Pro Main',
            'brand' => 'ZKTeco',
            'model' => 'K40 Pro',
            'serial' => 'SN1001',
            'ip_address' => '127.0.0.1',
            'connection_type' => 'adms_push',
            'is_active' => true,
        ], $overrides));

        // comm_key_hash / require_comm_key fillable nahi hain -
        // explicit assignment, jaisa DeviceController karta hai.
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

    /** One ATTLOG line, tab-separated, exactly as the device sends it. */
    protected function attlogLine(string $pin, string $time, int $status = 0, int $verify = 1): string
    {
        return $pin . "\t" . $time . "\t" . $status . "\t" . $verify . "\t0";
    }

    protected function pushAttlog(string $serial, string $body, array $server = [])
    {
        // NOTE: withHeaders() + call() se header nahi jata (call()
        // defaultHeaders merge nahi karta) - key jaise header ko
        // server vars (HTTP_X_...) se bhejna lazmi hai.
        // Group F (2026-12-09): secured device ki key default
        // bhejte hain - caller 'HTTP_X_ADMS_KEY' => null de kar key
        // rok sakta hai (missing-key test ke liye).
        if (! array_key_exists('HTTP_X_ADMS_KEY', $server)) {
            $server['HTTP_X_ADMS_KEY'] = 'secret123';
        }
        if ($server['HTTP_X_ADMS_KEY'] === null) {
            unset($server['HTTP_X_ADMS_KEY']);
        }

        return $this->call(
            'POST',
            '/iclock/cdata?SN=' . $serial . '&table=ATTLOG',
            [],
            [],
            [],
            array_merge(['CONTENT_TYPE' => 'text/plain'], $server),
            $body
        );
    }

    public function test_getrequest_unknown_serial_returns_ok(): void
    {
        $this->get('/iclock/getrequest?SN=NOPE')->assertOk()->assertSee('OK');
        $this->assertDatabaseCount('device_ingestion_logs', 0);
        $this->assertDatabaseCount('attendance_punches', 0);
    }

    public function test_getrequest_known_device_returns_ok_and_updates_last_seen(): void
    {
        $device = $this->makeDevice();
        $this->assertNull($device->last_seen_at);

        // Group F: secured device ki heartbeat ko key chahiye.
        $this->call('GET', '/iclock/getrequest?SN=SN1001', [], [], [], ['HTTP_X_ADMS_KEY' => 'secret123'])
            ->assertOk()->assertSee('OK');

        $this->assertNotNull($device->fresh()->last_seen_at);
    }

    public function test_cdata_handshake_get_returns_ok(): void
    {
        $this->makeDevice();

        $this->get('/iclock/cdata?SN=SN1001')->assertOk()->assertSee('OK');
    }

    public function test_cdata_valid_fingerprint_punch_is_stored(): void
    {
        $this->makeEmployee('7001');
        $device = $this->makeDevice();

        // POST bina CSRF token ke - device bhi token nahi bhejta.
        // 200 ka matlab hai iclock/* CSRF-exempt hai (419 nahi).
        $this->pushAttlog('SN1001', $this->attlogLine('7001', now()->format('Y-m-d H:i:s'), 0, 1))
            ->assertOk()->assertSee('OK');

        $punch = AttendancePunch::first();
        $this->assertNotNull($punch);
        $this->assertSame('7001', $punch->employee_id);
        $this->assertSame('in', $punch->punch_type);
        $this->assertSame('biometric', $punch->source);
        $this->assertSame('SN1001', $punch->device_serial);
        // Device ne fingerprint report kiya (Verify 1) - verified.
        $this->assertSame('verified', $punch->verification_status);
        $this->assertSame('fingerprint', $punch->verification_factors);
        $this->assertNotNull($device->fresh()->last_seen_at);

        $log = DeviceIngestionLog::first();
        $this->assertSame('accepted', $log->result);
        $this->assertNull($log->reason);
    }

    public function test_cdata_duplicate_line_is_ignored(): void
    {
        $this->makeEmployee('7001');
        $this->makeDevice();
        $line = $this->attlogLine('7001', now()->format('Y-m-d H:i:s'), 0, 1);

        $this->pushAttlog('SN1001', $line)->assertOk();
        $this->pushAttlog('SN1001', $line)->assertOk();

        $this->assertDatabaseCount('attendance_punches', 1);
        // latest() created_at par tie ho sakta hai (dono logs ek hi
        // second mein bane) - id se order karein to doosri wali mile.
        $secondLog = DeviceIngestionLog::orderByDesc('id')->first();
        $this->assertSame('duplicate', $secondLog->result);
        $this->assertSame('duplicate', $secondLog->reason);
    }

    public function test_cdata_out_of_window_punch_is_rejected(): void
    {
        $this->makeEmployee('7001');
        $this->makeDevice();

        // Device ki clock 2 ghante peeche hai - window (15 min) se bahar.
        $this->pushAttlog('SN1001', $this->attlogLine('7001', now()->subHours(2)->format('Y-m-d H:i:s'), 0, 1))
            ->assertOk();

        $this->assertDatabaseCount('attendance_punches', 0);
        $log = DeviceIngestionLog::first();
        $this->assertSame('rejected', $log->result);
        $this->assertSame('out_of_window', $log->reason);
    }

    public function test_cdata_unknown_pin_is_rejected(): void
    {
        $this->makeDevice();

        $this->pushAttlog('SN1001', $this->attlogLine('9999', now()->format('Y-m-d H:i:s'), 0, 1))
            ->assertOk();

        $this->assertDatabaseCount('attendance_punches', 0);
        $this->assertSame('unknown_employee', DeviceIngestionLog::first()->reason);
    }

    public function test_cdata_inactive_employee_is_rejected(): void
    {
        $this->makeEmployee('7001', false);
        $this->makeDevice();

        $this->pushAttlog('SN1001', $this->attlogLine('7001', now()->format('Y-m-d H:i:s'), 0, 1))
            ->assertOk();

        $this->assertDatabaseCount('attendance_punches', 0);
        $this->assertSame('employee_inactive', DeviceIngestionLog::first()->reason);
    }

    public function test_cdata_inactive_device_is_rejected(): void
    {
        $this->makeEmployee('7001');
        $this->makeDevice(['is_active' => false]);

        $this->pushAttlog('SN1001', $this->attlogLine('7001', now()->format('Y-m-d H:i:s'), 0, 1))
            ->assertOk();

        $this->assertDatabaseCount('attendance_punches', 0);
        $this->assertSame('device_inactive', DeviceIngestionLog::first()->reason);
    }

    public function test_cdata_non_adms_device_is_rejected(): void
    {
        $this->makeEmployee('7001');
        $this->makeDevice(['connection_type' => 'sdk_pull']);

        $this->pushAttlog('SN1001', $this->attlogLine('7001', now()->format('Y-m-d H:i:s'), 0, 1))
            ->assertOk();

        $this->assertDatabaseCount('attendance_punches', 0);
        $this->assertSame('wrong_connection_type', DeviceIngestionLog::first()->reason);
    }

    public function test_cdata_ip_mismatch_is_refused_with_401(): void
    {
        $this->makeEmployee('7001');
        // Request test mein 127.0.0.1 se aati hai; device ki IP aur hai.
        $this->makeDevice(['ip_address' => '192.168.1.20']);

        $this->pushAttlog('SN1001', $this->attlogLine('7001', now()->format('Y-m-d H:i:s'), 0, 1))
            ->assertStatus(401);

        $this->assertDatabaseCount('attendance_punches', 0);
        $this->assertSame('ip_mismatch', DeviceIngestionLog::first()->reason);
    }

    public function test_cdata_matching_ip_is_accepted(): void
    {
        $this->makeEmployee('7001');
        $this->makeDevice(['ip_address' => '127.0.0.1']);

        $this->pushAttlog('SN1001', $this->attlogLine('7001', now()->format('Y-m-d H:i:s'), 0, 1))
            ->assertOk();

        $this->assertDatabaseCount('attendance_punches', 1);
    }

    public function test_cdata_comm_key_required_blocks_missing_and_wrong_key(): void
    {
        $this->makeEmployee('7001');
        $this->makeDevice(['comm_key' => 'secret123', 'require_comm_key' => true]);
        $line = $this->attlogLine('7001', now()->format('Y-m-d H:i:s'), 0, 1);

        // Key nahi bheji - 401.
        $this->pushAttlog('SN1001', $line, ['HTTP_X_ADMS_KEY' => null])->assertStatus(401);
        $this->assertDatabaseCount('attendance_punches', 0);

        // Ghalat key - 401.
        $this->pushAttlog('SN1001', $line, ['HTTP_X_ADMS_KEY' => 'wrong'])->assertStatus(401);
        $this->assertDatabaseCount('attendance_punches', 0);

        // Sahi key - punch land karta hai.
        $this->pushAttlog('SN1001', $line, ['HTTP_X_ADMS_KEY' => 'secret123'])->assertOk();
        $this->assertDatabaseCount('attendance_punches', 1);
    }

    public function test_cdata_wrong_presented_key_is_refused_even_when_not_required(): void
    {
        $this->makeEmployee('7001');
        $this->makeDevice(['comm_key' => 'secret123', 'require_comm_key' => false]);

        $this->pushAttlog('SN1001', $this->attlogLine('7001', now()->format('Y-m-d H:i:s'), 0, 1), ['HTTP_X_ADMS_KEY' => 'wrong'])
            ->assertStatus(401);

        $this->assertDatabaseCount('attendance_punches', 0);
    }

    public function test_cdata_card_punch_on_card_device_is_verified(): void
    {
        $this->makeEmployee('7001');
        $this->makeDevice(['verification_mode' => 'card']);

        // Verify 4 = card.
        $this->pushAttlog('SN1001', $this->attlogLine('7001', now()->format('Y-m-d H:i:s'), 0, 4))
            ->assertOk();

        $punch = AttendancePunch::first();
        $this->assertSame('verified', $punch->verification_status);
        $this->assertSame('card', $punch->verification_factors);
    }

    public function test_cdata_single_factor_on_dual_mode_device_is_incomplete(): void
    {
        $this->makeEmployee('7001');
        // Fingerprint + Card dono lazmi hain; sirf fingerprint aaya.
        $this->makeDevice(['verification_mode' => 'fingerprint_card']);

        $this->pushAttlog('SN1001', $this->attlogLine('7001', now()->format('Y-m-d H:i:s'), 0, 1))
            ->assertOk();

        $punch = AttendancePunch::first();
        $this->assertNotNull($punch);
        // Punch KEPT hai aur flagged hai - doosra factor kabhi
        // andaze se nahi lagaya jata.
        $this->assertSame('incomplete', $punch->verification_status);
        $this->assertSame('fingerprint', $punch->verification_factors);
    }

    public function test_cdata_break_and_overtime_statuses_fold_to_in_out(): void
    {
        $this->makeEmployee('7001');
        $this->makeDevice();
        $time = now()->format('Y-m-d H:i:s');

        // Status 2 = break-out → out; status 3 = break-in → in.
        $body = $this->attlogLine('7001', $time, 2, 1) . "\n"
            . $this->attlogLine('7001', now()->addMinute()->format('Y-m-d H:i:s'), 3, 1);

        $this->pushAttlog('SN1001', $body)->assertOk();

        $this->assertDatabaseCount('attendance_punches', 2);
        $this->assertSame(['out', 'in'], AttendancePunch::orderBy('punch_time')->pluck('punch_type')->all());
    }

    public function test_cdata_operlog_is_ignored_and_stores_nothing(): void
    {
        $this->makeDevice();

        // OPERLOG user-info hai - enrolment device par hoti hai,
        // server par template/user-info kabhi store nahi hota.
        // Group F: table dispatch se pehle device auth hoti hai,
        // is liye key bhejhte hain.
        $this->call(
            'POST',
            '/iclock/cdata?SN=SN1001&table=OPERLOG',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'text/plain', 'HTTP_X_ADMS_KEY' => 'secret123'],
            "PIN=7001\tName=Someone\tPri=0\tPasswd=\tCard=\tGrp=1\tTZ=0000000100000000\tVerify=0\tViceCard=\tStartDatetime=0\tEndDatetime=0"
        )->assertOk();

        $this->assertDatabaseCount('attendance_punches', 0);
        $this->assertDatabaseCount('employees', 0);
        $this->assertSame('ignored_table', DeviceIngestionLog::first()->reason);
    }

    public function test_cdata_attphoto_is_refused_and_stores_nothing(): void
    {
        $this->makeDevice();

        $this->call(
            'POST',
            '/iclock/cdata?SN=SN1001&table=ATTPHOTO',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'text/plain', 'HTTP_X_ADMS_KEY' => 'secret123'],
            "7001\t" . now()->format('Y-m-d H:i:s') . "\t0\t15\t0"
        )->assertOk();

        $this->assertDatabaseCount('attendance_punches', 0);
        $this->assertSame('refused_payload', DeviceIngestionLog::first()->reason);
    }

    public function test_cdata_malformed_line_is_rejected_without_crashing(): void
    {
        $this->makeEmployee('7001');
        $this->makeDevice();
        $goodLine = $this->attlogLine('7001', now()->format('Y-m-d H:i:s'), 0, 1);

        // Ek kharab line poore push ko nahi rokti - achhi line
        // phir bhi land karti hai.
        $this->pushAttlog('SN1001', "garbage-no-tabs-here\n" . $goodLine)->assertOk();

        $this->assertDatabaseCount('attendance_punches', 1);
        $this->assertSame('invalid_line', DeviceIngestionLog::where('result', 'rejected')->first()->reason);
    }

    public function test_cdata_unknown_serial_is_dropped_but_answered_ok(): void
    {
        $this->pushAttlog('UNKNOWN-SN', $this->attlogLine('7001', now()->format('Y-m-d H:i:s'), 0, 1))
            ->assertOk();

        $this->assertDatabaseCount('attendance_punches', 0);
        $this->assertSame('unknown_device', DeviceIngestionLog::first()->reason);
    }
}
