<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\Employee;
use App\Models\User;
use App\Services\DeviceSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Feature tests for the Device Offline Alert (2026-12-04).
 *
 * Offline is decided from last_seen_at ONLY (never a ping): a device
 * counts as offline when its last contact is older than its threshold
 * (global default 15 minutes). One alert per offline episode; one
 * recovery alert when the device is seen again.
 *
 * Run: php artisan test --filter=DeviceOfflineAlertTest
 * (Uses the phpunit.xml SQLite in-memory database; never run against
 * the live database. Email sending is OFF in tests (MAIL_MAILER=log),
 * so the alert email is honestly recorded as 'smtp_off'.)
 *
 * Master Report 10 P1-3: the in-app notification IS the delivery
 * for the offline_alert_sent_at timestamp - a delivered in-app
 * alert sets it even though the email is 'smtp_off', so one alert
 * goes out per episode and the 5-minute run does not re-notify.
 * The email is still honestly 'smtp_off', never faked as sent.
 */
class DeviceOfflineAlertTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;
    protected User $itUser;

    protected function setUp(): void
    {
        parent::setUp();

        DeviceSettings::forgetCache();

        $adminEmployee = Employee::create([
            'employee_id' => '7001',
            'name' => 'Admin User',
            'designation' => 'Assistant',
            'campus' => 'CFD Campus',
        ]);
        $itEmployee = Employee::create([
            'employee_id' => '7002',
            'name' => 'IT User',
            'designation' => 'Assistant',
            'campus' => 'CFD Campus',
        ]);

        $this->adminUser = $this->makeUser('admin@uni.local', $adminEmployee, 'super_admin');
        $this->itUser = $this->makeUser('it@uni.local', $itEmployee, 'it');
    }

    protected function makeUser(string $email, Employee $employee, string $role): User
    {
        $user = User::factory()->create([
            'name' => $employee->name,
            'email' => $email,
            'employee_id' => $employee->id,
            // Master Report 8 P2: alert emails now respect the
            // per-user email_notifications opt-in - these test users
            // opt in, so the 'smtp_off' (SMTP not configured) email
            // outcome below is still exercised. An opted-out user
            // gets the in-app notification only, never the email.
            'email_notifications' => true,
        ]);
        // Role is not mass-assignable - explicit assignment only.
        $user->role = $role;
        $user->save();

        return $user->fresh();
    }

    protected function makeDevice(string $name, ?\DateTimeInterface $lastSeenAt): Device
    {
        $device = Device::create([
            'name' => $name,
            'brand' => 'ZKTeco',
            'model' => 'K40 Pro',
            'connection_type' => 'adms_push',
            'is_active' => true,
        ]);
        // last_seen_at is NOT mass-assignable - only a real ingestion
        // run may set it, so the test sets it explicitly like one.
        $device->last_seen_at = $lastSeenAt;
        $device->save();

        return $device->fresh();
    }

    public function test_offline_device_gets_one_alert_per_episode(): void
    {
        $device = $this->makeDevice('K40 Pro Main', now()->subMinutes(20));

        $this->artisan('devices:check-offline')->assertExitCode(0);

        $device->refresh();
        $this->assertNotNull($device->offline_since);
        $this->assertNotNull($device->offline_alert_sent_at);

        // Both recipients got the in-app alert, once each.
        $this->assertCount(1, $this->adminUser->fresh()->notifications);
        $this->assertCount(1, $this->itUser->fresh()->notifications);
        $offline = $this->adminUser->fresh()->notifications->first();
        $this->assertSame('offline', $offline->data['status']);
        // Email is OFF in tests (MAIL_MAILER=log) - honestly pending,
        // and the in-app delivery still sets the timestamp (Master
        // Report 10 P1-3): the episode is marked alerted, so the
        // next run does NOT re-notify.
        $this->assertSame('smtp_off', $offline->data['email_status']);

        // Second run while still offline: NO second alert (no spam).
        $this->artisan('devices:check-offline')->assertExitCode(0);
        $this->assertCount(1, $this->adminUser->fresh()->notifications);
        $this->assertCount(1, $this->itUser->fresh()->notifications);
    }

    public function test_device_seen_within_threshold_is_not_flagged(): void
    {
        $device = $this->makeDevice('K40 Pro Main', now()->subMinutes(5));

        $this->artisan('devices:check-offline')->assertExitCode(0);

        $this->assertNull($device->fresh()->offline_since);
        $this->assertCount(0, $this->adminUser->fresh()->notifications);
    }

    public function test_never_seen_device_is_not_flagged_offline(): void
    {
        $this->makeDevice('K40 Pro New', null);

        $this->artisan('devices:check-offline')->assertExitCode(0);

        $this->assertCount(0, $this->adminUser->fresh()->notifications);
    }

    public function test_recovery_clears_episode_and_alerts_once(): void
    {
        $device = $this->makeDevice('K40 Pro Main', now()->subMinutes(20));

        $this->artisan('devices:check-offline')->assertExitCode(0);
        $this->assertNotNull($device->fresh()->offline_since);

        // Device is seen again (a punch arrives).
        $device->last_seen_at = now();
        $device->save();

        $this->artisan('devices:check-offline')->assertExitCode(0);

        $this->assertNull($device->fresh()->offline_since);
        $this->assertNull($device->fresh()->offline_alert_sent_at);

        // 2 notifications each: 1 offline + 1 recovery.
        // Dono aik hi second mein banti hain, is liye database ka
        // return order pakka nahi; last() par bharosa flaky tha.
        // Asal baat dono status ka maujood hona hai.
        $statuses = $this->adminUser->fresh()->notifications
            ->map(fn ($notification) => $notification->data['status'])
            ->sort()
            ->values()
            ->all();
        $this->assertSame(['offline', 'online'], $statuses);
    }

    public function test_per_device_alert_switch_off_means_no_alert(): void
    {
        $device = $this->makeDevice('K40 Pro Main', now()->subMinutes(20));
        $device->offline_alerts_enabled = false;
        $device->save();

        $this->artisan('devices:check-offline')->assertExitCode(0);

        // Episode is still tracked (badge shows OFFLINE) but no alert.
        $this->assertNotNull($device->fresh()->offline_since);
        $this->assertNull($device->fresh()->offline_alert_sent_at);
        $this->assertCount(0, $this->adminUser->fresh()->notifications);
    }
}
