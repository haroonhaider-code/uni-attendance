<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaverChecklist;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Short-text sweep (Haroon, 2026-12-07): har visible helper paragraph
 * ek short line hai, lambi "yeh feature kya karta hai" wali tafseel
 * khatam. Ye tests purani lambi lines ke gayab hone aur do chaudi
 * tables (employees/show weekly, dashboard-employee) ki px-4
 * tightening check karte hain.
 *
 * Run: php artisan test --filter=ShortTextLayoutTest
 * (Uses the phpunit.xml SQLite in-memory database; never run against
 * the live database.)
 */
class ShortTextLayoutTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;
    protected Employee $staffEmployee;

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
        $this->staffEmployee = Employee::create([
            'employee_id' => '7002', 'name' => 'Staff User', 'designation' => 'Assistant',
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

    /** Devices page: lambi config-check tafseel khatam, short line baqi. */
    public function test_devices_page_short_config_note(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('devices.index'));

        $response->assertOk();
        $response->assertDontSee('so no ping/TCP probe is made');
        $response->assertDontSee('Admin + IT are alerted once per offline episode');
        $response->assertSee('Config check only - it never means a device is online.');
    }

    /** Punches page: manual punch wali lambi warning short hui. */
    public function test_punches_page_short_manual_note(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('punches.index'));

        $response->assertOk();
        $response->assertDontSee('it is not a test entry');
        $response->assertDontSee('a wrong entry is corrected with a new audited entry');
        $response->assertSee('Use only when the machine missed a punch.');
    }

    /** Admin dashboard: neeche wali lambi lines khatam. */
    public function test_admin_dashboard_no_long_bottom_texts(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('dashboard'));

        $response->assertOk();
        $response->assertDontSee('the chart never hides a quiet day');
        $response->assertDontSee('not from any one shift above');
        $response->assertDontSee('Early-outs are counted inside Present');
        $response->assertDontSee('unless a section says otherwise');
        $response->assertSee('Figures are for today');
    }

    /** Daily report: Late/Gross/Effective wali lambi tafseel short hui. */
    public function test_daily_report_short_definition_note(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('reports.daily', ['date' => '2026-12-07']));

        $response->assertOk();
        $response->assertDontSee('never a guessed number');
        $response->assertDontSee('excluding gaps between an Out and a later In');
        $response->assertSee('Effective = paired time only.');
    }

    /** Backups page: restore wali lambi tafseel short hui. */
    public function test_backups_page_short_restore_note(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('backups.index'));

        $response->assertOk();
        $response->assertDontSee('There is no delete button here on purpose');
        $response->assertDontSee('clicking Restore below only sends the request');
        $response->assertSee('Restore overwrites the live database and needs a second admin.');
    }

    /** Auto-checkout settings: grace wali lambi tafseel short hui. */
    public function test_auto_checkout_settings_short_grace_note(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('auto-checkout-settings.index'));

        $response->assertOk();
        $response->assertDontSee('Leave blank to keep the current value');
        $response->assertDontSee('so check-out happens up to 15 minutes after shift end');
        $response->assertSee('Blank keeps the current value.');
    }

    /** Shifts create: time-order wali lambi tafseel short hui. */
    public function test_shifts_create_short_time_order_note(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('shifts.create'));

        $response->assertOk();
        $response->assertDontSee('A night shift may end after midnight (end before start)');
        $response->assertSee('Night shifts may end after midnight.');
    }

    /** Employees/show: Roman Urdu wali line gayab, English short line baqi. */
    public function test_employee_show_no_roman_urdu_leaver_note(): void
    {
        LeaverChecklist::create([
            'employee_id' => $this->staffEmployee->id,
            'status' => 'open',
            'items' => [],
        ]);

        $response = $this->actingAs($this->adminUser)->get(route('employees.show', $this->staffEmployee));

        $response->assertOk();
        $response->assertDontSee('Employee deactivate hua');
        $response->assertSee('Employee deactivated. The checklist stays open until the fingerprint template is deleted.');
    }

    /** Employees create: biometric consent label English only, no Roman Urdu. */
    public function test_employee_create_consent_label_english_only(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('employees.create'));

        $response->assertOk();
        $response->assertDontSee('razamandi');
        $response->assertSee('Biometric consent given');
    }

    /** Device settings: offline-alert email wali lambi tafseel short hui. */
    public function test_device_settings_short_offline_email_note(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('device-settings.index'));

        $response->assertOk();
        $response->assertDontSee('While SMTP is not configured yet');
        $response->assertDontSee('no email is ever faked as sent');
        $response->assertSee('Offline alerts also go by email (Admin + IT)');
    }

    /** Devices create: offline threshold wali lambi tafseel short hui. */
    public function test_devices_create_short_threshold_note(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('devices.create'));

        $response->assertOk();
        $response->assertDontSee('A device with no contact for longer than this is flagged OFFLINE');
        $response->assertSee('Leave empty to use the global default from Device Settings');
    }

    /** Role rights: delegation wali lambi tafseel short hui. */
    public function test_role_rights_short_delegation_note(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('role-rights.index'));

        $response->assertOk();
        $response->assertDontSee('Rights stop working the day after the expiry date');
        $response->assertSee('A delegation gives one person a Department Head');
    }

    /** Employees/show weekly table: px-6 se px-4, 7 columns fit karne ke liye. */
    public function test_employee_show_weekly_table_tightened(): void
    {
        // Weekly table sirf owner ki apni My Record par banti hai ($myWeek).
        $staffUser = User::factory()->create([
            'name' => 'Staff User', 'email' => 'staff@uni.local',
            'employee_id' => $this->staffEmployee->id,
        ]);
        $staffUser->role = 'employee';
        $staffUser->save();

        $response = $this->actingAs($staffUser)->get(route('employees.show', $this->staffEmployee));

        $response->assertOk();
        // UX review 2026-12-12 should-fix 16+17: header standard class par
        // hai, Working Hours numeric hai (right tabular) aur phone par
        // chhupta hai, hours Date cell ki doosri line mein aate hain.
        $response->assertSee('<th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Date</th>', false);
        $response->assertSee('<th scope="col" class="hidden md:table-cell px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Working Hours</th>', false);
    }

    /** Employee dashboard: hafte wali table px-6 se px-4. */
    public function test_employee_dashboard_week_table_tightened(): void
    {
        $staffUser = User::factory()->create([
            'name' => 'Staff User', 'email' => 'staff@uni.local',
            'employee_id' => $this->staffEmployee->id,
        ]);
        $staffUser->role = 'employee';
        $staffUser->save();

        $response = $this->actingAs($staffUser)->get(route('dashboard'));

        $response->assertOk();
        // UX review 2026-12-12: Working Hours numeric (right tabular) aur
        // phone par chhupta hai, hours Date cell ki doosri line mein hain.
        $response->assertSee('<th scope="col" class="hidden md:table-cell px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Working Hours</th>', false);
    }
}
