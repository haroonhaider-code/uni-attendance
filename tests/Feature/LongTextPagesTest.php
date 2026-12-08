<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Long-text pages (Haroon, 2026-12-08): Device Settings, Backups,
 * Auto-Checkout Settings, Role Rights aur Email Settings par har
 * lambi helper/tafseeli paragraph ek short line hai ya hata di
 * gayi. Ye tests purani lambi lines ke gayab hone aur nayi short
 * lines ke maujood hone ko check karte hain. Controls, buttons
 * aur forms ko kuch nahi badla - sirf text chhota hua hai.
 *
 * Run: php artisan test --filter=LongTextPagesTest
 * (Uses the phpunit.xml SQLite in-memory database; never run against
 * the live database.)
 */
class LongTextPagesTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        $dept = Department::create(['name' => 'Computing Labs']);
        $shift = Shift::create([
            'name' => 'Day Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $adminEmployee = Employee::create([
            'employee_id' => '7001', 'name' => 'Admin User', 'designation' => 'Assistant',
            'department_id' => $dept->id, 'shift_id' => $shift->id,
            'campus' => 'CFD Campus', 'is_active' => true,
        ]);

        $this->adminUser = User::factory()->create([
            'name' => 'Admin User', 'email' => 'admin@uni.local',
            'employee_id' => $adminEmployee->id,
        ]);
        $this->adminUser->role = 'super_admin';
        $this->adminUser->save();
    }

    /** Device Settings: header, offline, ADMS aur punch window lines short hui. */
    public function test_device_settings_short_texts(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('device-settings.index'));

        $response->assertOk();
        $response->assertDontSee('Global defaults for the Device Offline Alert');
        $response->assertDontSee('Per-device overrides are on each device');
        $response->assertDontSee('"Seen" = last real contact');
        $response->assertDontSee('a device must also have its own alert switch on');
        $response->assertDontSee('The /iclock/cdata path is fixed');
        $response->assertDontSee('This server\'s LAN IP. Leave empty');
        $response->assertDontSee('The port this app\'s web server listens on');
        $response->assertDontSee('A punch is accepted only within this many minutes');
        $response->assertDontSee('Device clock must be correct');
        $response->assertSee('Global defaults for the offline alert.');
        $response->assertSee('OFFLINE means no contact for the minutes below.');
        $response->assertSee('Leave empty until this server has a fixed LAN IP.');
        $response->assertSee('8000 for local serve, 80/443 behind a web server.');
        $response->assertSee('Default 15 minutes. Keep the device clock correct.');
        // Pehle se short line baqi hai (ShortTextLayoutTest ka anchor).
        $response->assertSee('Offline alerts also go by email (Admin + IT)');
    }

    /** Backups: restore confirm dialog short hua; card intro pehle se short hai. */
    public function test_backups_short_restore_confirm(): void
    {
        Storage::fake('backups');
        Storage::disk('backups')->put('backup-2026-12-08.sql', 'test');

        $response = $this->actingAs($this->adminUser)->get(route('backups.index'));

        $response->assertOk();
        $response->assertDontSee('before anything is restored over the LIVE database');
        $response->assertSee('Restore overwrites the live database and needs a second admin.');

        // Second-admin wali line ab confirm page par hai (flow fix:
        // restore seedha POST nahi, pehle GET confirm page khulta hai).
        $confirm = $this->actingAs($this->adminUser)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('backups.restore.confirm', 'backup-2026-12-08.sql'));
        $confirm->assertOk();
        $confirm->assertSee('Nothing is restored until a second admin approves it in the queue.');
    }

    /** Auto-checkout: intro, status, grace aur How-it-works lines short hui. */
    public function test_auto_checkout_settings_short_texts(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('auto-checkout-settings.index'));

        $response->assertOk();
        $response->assertDontSee('If an employee forgets to check out, the system checks them out automatically');
        $response->assertDontSee('auto check-out does nothing anywhere while it is OFF');
        $response->assertDontSee('Turning this ON is only half the switch');
        $response->assertDontSee('Recorded time is shift end + grace');
        $response->assertDontSee('weekends and holidays are skipped');
        $response->assertDontSee('the employee sees "Auto check-out" on their record');
        $response->assertDontSee('A shift is only auto-checked-out when it opts in here');
        $response->assertSee('Always marked');
        $response->assertSee('OFF means auto check-out does nothing.');
        $response->assertSee('Each shift must also opt in on its edit page.');
        $response->assertSee('0 = check-out at shift end. Blank keeps the current value.');
        $response->assertSee('Working days only. Night shifts use the shift date.');
        $response->assertSee('Only shifts opted in here are auto-checked-out.');
    }

    /** Role Rights (Department Head): header, toggles intro aur descriptions short hui. */
    public function test_role_rights_manager_short_texts(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('role-rights.index'));

        $response->assertOk();
        $response->assertDontSee('Choose which options each role gets');
        $response->assertDontSee('Unticked = the menu item / button disappears');
        $response->assertDontSee('they cannot be turned off');
        $response->assertDontSee('Creating or deleting employees stays admin-only (editing');
        $response->assertDontSee('The Reports menu link appears too');
        $response->assertDontSee('Turning it OFF leaves the Head with only their own row, like a guard');
        $response->assertDontSee('the leave does not go to HR afterwards');
        $response->assertDontSee('The Corrections list itself stays visible');
        $response->assertDontSee('each department row expands to show its employees as photo cards');
        $response->assertSee('Changes apply to');
        $response->assertSee('Ticked means this role has the right. Admin and super_admin rights are never listed here.');
        $response->assertSee('Own department\'s Employees list only.');
        $response->assertSee('Daily Report for their own department only.');
        $response->assertSee('Guard roster for the Security Head only.');
        $response->assertSee('Own department\'s leaves, approval is final.');
    }

    /** Role Rights (HR / IT / Employee tabs): descriptions short hui. */
    public function test_role_rights_other_roles_short_descriptions(): void
    {
        $hr = $this->actingAs($this->adminUser)->get(route('role-rights.index', ['role' => 'hr']));
        $hr->assertOk();
        $hr->assertDontSee('Add employees, import them by CSV');
        $hr->assertDontSee('Turning it OFF hides the Add, Import and Delete buttons');
        $hr->assertSee('Add, import and request deletes.');

        $it = $this->actingAs($this->adminUser)->get(route('role-rights.index', ['role' => 'it']));
        $it->assertOk();
        $it->assertDontSee('payroll is not an IT function');
        $it->assertDontSee('This toggle adds list access only');
        $it->assertSee('Daily Report, own row only.');

        $employee = $this->actingAs($this->adminUser)->get(route('role-rights.index', ['role' => 'employee']));
        $employee->assertOk();
        $employee->assertDontSee('The monthly report opens too, but only their own row');
        $employee->assertDontSee('They can still open only their own record');
        $employee->assertSee('Daily Report and monthly report, own row only.');
    }

    /** Email Settings: header, OFF banner, live aur planned lines short hui. */
    public function test_email_settings_short_texts(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('email-settings.index'));

        $response->assertOk();
        $response->assertDontSee('Live sending comes later, once the mailbox is chosen');
        $response->assertDontSee('Emails are sent with the live SMTP settings below');
        $response->assertDontSee('No email is sent by the system yet');
        $response->assertDontSee('the bell icon is unaffected');
        $response->assertDontSee('Read from the server configuration');
        $response->assertDontSee('Only the server .env MAIL_* values drive mail today');
        $response->assertDontSee('never stored by the app');
        $response->assertDontSee('(locked) - this field cannot be changed here');
        $response->assertSee('Sending starts once the mailbox is chosen.');
        $response->assertSee('Email sending is OFF');
        $response->assertSee('No email is sent yet.');
        $response->assertSee('In-app notifications still work.');
        $response->assertSee('Saved for later only. They do not send email');
        $response->assertSee('No password field here: the password goes in the server');
    }
}
