<?php

namespace Tests\Feature;

use App\Models\Device;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M-4 (2026-12-07, fix/ingestion-auth): ADMS heartbeat endpoints
 * (GET /iclock/getrequest, GET /iclock/cdata) last_seen_at sirf
 * authenticated device ke liye update karte hain.
 *
 * WHAT THIS COVERS: deactivated device, non-ADMS device, IP
 * mismatch, missing/wrong comm key - sab par jawab OK rehta hai
 * (device retry na kare) lekin last_seen_at update NAHI hoti.
 * Sahi device ki contact par update hoti hai.
 *
 * WHAT THIS DOES NOT COVER: ATTLOG push ka auth (cdata POST -
 * AdmsIngestionTest mein hai); yeh sirf heartbeat/handshake ka
 * last_seen_at gate hai.
 *
 * Run: php8.4 vendor/bin/phpunit --filter=AdmsHeartbeatAuthTest
 */
class AdmsHeartbeatAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function makeDevice(array $overrides = []): Device
    {
        // Group F (2026-12-09): secured by default - IP 127.0.0.1,
        // comm key 'secret-key', require on.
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
        $device->comm_key_hash = hash('sha256', (string) ($overrides['comm_key'] ?? 'secret-key'));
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

    /** Sahi active ADMS device ki heartbeat last_seen_at update karti hai. */
    public function test_getrequest_from_authenticated_device_updates_last_seen(): void
    {
        // Test request 127.0.0.1 se aati hai - device IP wahi rakho.
        $device = $this->makeDevice(['ip_address' => '127.0.0.1']);
        $this->assertNull($device->last_seen_at);

        // Group F: secured device ki heartbeat ko key chahiye.
        $this->call('GET', '/iclock/getrequest?SN=SN1001', [], [], [], ['HTTP_X_ADMS_KEY' => 'secret-key'])
            ->assertOk()->assertSee('OK');

        $this->assertNotNull($device->fresh()->last_seen_at);
    }

    /** Deactivated device ki heartbeat last_seen_at update nahi karti (OK phir bhi). */
    public function test_getrequest_from_inactive_device_does_not_update_last_seen(): void
    {
        $device = $this->makeDevice(['is_active' => false]);

        $this->get('/iclock/getrequest?SN=SN1001')->assertOk()->assertSee('OK');

        $this->assertNull($device->fresh()->last_seen_at);
    }

    /** Non-ADMS device ki heartbeat last_seen_at update nahi karti. */
    public function test_getrequest_from_wrong_type_device_does_not_update_last_seen(): void
    {
        $device = $this->makeDevice(['connection_type' => 'sdk_pull']);

        $this->get('/iclock/getrequest?SN=SN1001')->assertOk()->assertSee('OK');

        $this->assertNull($device->fresh()->last_seen_at);
    }

    /** Ghalat IP se heartbeat last_seen_at update nahi karti. */
    public function test_getrequest_with_ip_mismatch_does_not_update_last_seen(): void
    {
        $device = $this->makeDevice(['ip_address' => '192.168.1.50']);

        $this->get('/iclock/getrequest?SN=SN1001')->assertOk()->assertSee('OK');

        $this->assertNull($device->fresh()->last_seen_at);
    }

    /** require_comm_key on ho aur key na aaye to heartbeat last_seen_at update nahi karti. */
    public function test_getrequest_without_required_comm_key_does_not_update_last_seen(): void
    {
        $device = $this->makeDevice(['comm_key' => 'secret-key', 'require_comm_key' => true]);

        $this->get('/iclock/getrequest?SN=SN1001')->assertOk()->assertSee('OK');

        $this->assertNull($device->fresh()->last_seen_at);
    }

    /** Ghalat comm key se heartbeat last_seen_at update nahi karti. */
    public function test_getrequest_with_wrong_comm_key_does_not_update_last_seen(): void
    {
        $device = $this->makeDevice(['comm_key' => 'secret-key', 'require_comm_key' => true]);

        $this->get('/iclock/getrequest?SN=SN1001&key=wrong-key')->assertOk()->assertSee('OK');

        $this->assertNull($device->fresh()->last_seen_at);
    }

    /** Sahi comm key se heartbeat last_seen_at update karti hai. */
    public function test_getrequest_with_correct_comm_key_updates_last_seen(): void
    {
        $device = $this->makeDevice(['comm_key' => 'secret-key', 'require_comm_key' => true]);

        $this->get('/iclock/getrequest?SN=SN1001&key=secret-key')->assertOk()->assertSee('OK');

        $this->assertNotNull($device->fresh()->last_seen_at);
    }

    /** Handshake (cdata GET): deactivated device ki last_seen_at update nahi hoti. */
    public function test_cdata_get_from_inactive_device_does_not_update_last_seen(): void
    {
        $device = $this->makeDevice(['is_active' => false]);

        $this->get('/iclock/cdata?SN=SN1001')->assertOk()->assertSee('OK');

        $this->assertNull($device->fresh()->last_seen_at);
    }

    /** Handshake (cdata GET): sahi device ki last_seen_at update hoti hai. */
    public function test_cdata_get_from_authenticated_device_updates_last_seen(): void
    {
        $device = $this->makeDevice(['ip_address' => '127.0.0.1']);

        // Group F: secured device ki handshake ko key chahiye.
        $this->call('GET', '/iclock/cdata?SN=SN1001', [], [], [], ['HTTP_X_ADMS_KEY' => 'secret-key'])
            ->assertOk()->assertSee('OK');

        $this->assertNotNull($device->fresh()->last_seen_at);
    }
}
