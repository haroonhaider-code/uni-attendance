<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\Employee;
use App\Models\User;
use App\Services\DeviceSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Device Offline Alert ke feature tests (2026-12-04) — device band ho jaye to Admin/IT ko khabar mile.
 *
 * Offline sirf last_seen_at se tay hota hai (kabhi ping se nahi):
 * device ka aakhri rabta threshold se purana ho
 * (global default 15 minute) to device offline mana jata hai.
 * Ek offline episode par ek hi alert; device dobara nazar aaye to ek recovery alert.
 *
 * Run: php artisan test --filter=DeviceOfflineAlertTest
 * (phpunit.xml wali SQLite in-memory database use hoti hai;
 * live database par kabhi nahi chalana. Tests mein email sending
 * OFF hai (MAIL_MAILER=log), is liye alert email imandari se 'smtp_off' likhi jati hai.)
 *
 * Master Report 10 P1-3: in-app notification HI offline_alert_sent_at timestamp ki delivery hai —
 * in-app alert milne par timestamp lag jata hai, chahe email 'smtp_off' ho;
 * is liye ek episode par ek hi alert jata hai aur 5 minute wali run
 * dobara notify nahi karti.
 * Email phir bhi imandari se 'smtp_off' rehti hai — kabhi bheji hui nahi dikhayi jati.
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
            // Master Report 8 P2: alert email ab har user ki email_notifications setting manti hai —
            // yeh test users opt-in karte hain, is liye neeche 'smtp_off' (SMTP set nahi) wala
            // email outcome phir bhi check hota hai.
            // Jo user opt-out kare us ko sirf in-app notification milti hai, email kabhi nahi.
            // (smtp_off ka matlab: SMTP configure nahi, email bheji hi nahi gayi.)
            'email_notifications' => true,
        ]);
        // Role is not mass-assignable — explicit assignment only.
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
        // last_seen_at mass-assignable NAHI hai — sirf asli ingestion run hi is ko set kar sakti hai,
        // is liye test usi tarah alag se (explicitly) set karta hai, jaise ek asli ingestion run karti.
        $device->last_seen_at = $lastSeenAt;
        $device->save();

        return $device->fresh();
    }
    // Yeh test check karta hai ke 20 minute se offline device par ek hi dafa alert jaye — Admin aur IT dono ko ek ek in-app notification, email 'smtp_off'; doosri run par dobara alert na aaye (spam na ho).
    public function test_offline_device_gets_one_alert_per_episode(): void
    {
        $device = $this->makeDevice('K40 Pro Main', now()->subMinutes(20));

        $this->artisan('devices:check-offline')->assertExitCode(0);

        $device->refresh();
        $this->assertNotNull($device->offline_since);
        $this->assertNotNull($device->offline_alert_sent_at);

        // Dono ko in-app alert mila — har ek ko sirf ek dafa.
        $this->assertCount(1, $this->adminUser->fresh()->notifications);
        $this->assertCount(1, $this->itUser->fresh()->notifications);
        $offline = $this->adminUser->fresh()->notifications->first();
        $this->assertSame('offline', $offline->data['status']);
        // Tests mein email OFF hai (MAIL_MAILER=log) — imandari se pending,
        // aur in-app delivery phir bhi timestamp laga deti hai (Master
        // Report 10 P1-3): episode alerted mark ho jata hai, is liye
        // agli run dobara notify NAHI karti.
        $this->assertSame('smtp_off', $offline->data['email_status']);

        // Offline rehte hue doosri run: doosra alert NAHI (spam na ho).
        $this->artisan('devices:check-offline')->assertExitCode(0);
        $this->assertCount(1, $this->adminUser->fresh()->notifications);
        $this->assertCount(1, $this->itUser->fresh()->notifications);
    }
    // Yeh test check karta hai ke 5 minute pehle nazar aane wala device (threshold 15 minute ke andar) offline flag na ho.
    public function test_device_seen_within_threshold_is_not_flagged(): void
    {
        $device = $this->makeDevice('K40 Pro Main', now()->subMinutes(5));

        $this->artisan('devices:check-offline')->assertExitCode(0);

        $this->assertNull($device->fresh()->offline_since);
        $this->assertCount(0, $this->adminUser->fresh()->notifications);
    }
    // Yeh test check karta hai ke kabhi nazar na aane wala (naya) device offline flag na ho — pehli dafa aane se pehle alert nahi banta.
    public function test_never_seen_device_is_not_flagged_offline(): void
    {
        $this->makeDevice('K40 Pro New', null);

        $this->artisan('devices:check-offline')->assertExitCode(0);

        $this->assertCount(0, $this->adminUser->fresh()->notifications);
    }
    // Yeh test check karta hai ke device dobara nazar aaye to episode clear ho jaye aur ek recovery alert mile — har ek ko kul 2 notifications (1 offline + 1 online).
    public function test_recovery_clears_episode_and_alerts_once(): void
    {
        $device = $this->makeDevice('K40 Pro Main', now()->subMinutes(20));

        $this->artisan('devices:check-offline')->assertExitCode(0);
        $this->assertNotNull($device->fresh()->offline_since);

        // Device dobara nazar aaya (ek punch aa gaya).
        $device->last_seen_at = now();
        $device->save();

        $this->artisan('devices:check-offline')->assertExitCode(0);

        $this->assertNull($device->fresh()->offline_since);
        $this->assertNull($device->fresh()->offline_alert_sent_at);

        // Har ek ko 2 notifications: 1 offline + 1 recovery.
        $this->assertCount(2, $this->adminUser->fresh()->notifications);
        $this->assertSame('online', $this->adminUser->fresh()->notifications->last()->data['status']);
    }
    // Yeh test check karta hai ke device ka alert switch OFF ho to alert na jaye — episode phir bhi track ho (badge OFFLINE dikhaye).
    public function test_per_device_alert_switch_off_means_no_alert(): void
    {
        $device = $this->makeDevice('K40 Pro Main', now()->subMinutes(20));
        $device->offline_alerts_enabled = false;
        $device->save();

        $this->artisan('devices:check-offline')->assertExitCode(0);

        // Episode phir bhi track hota hai (badge OFFLINE dikhata hai), lekin alert nahi jata.
        $this->assertNotNull($device->fresh()->offline_since);
        $this->assertNull($device->fresh()->offline_alert_sent_at);
        $this->assertCount(0, $this->adminUser->fresh()->notifications);
    }
}
