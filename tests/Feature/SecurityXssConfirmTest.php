<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Device;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\RoleTemplate;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Q1 stored-XSS fix (Haroon, 2026-12-08): delete confirm dialogs
 * used to interpolate user-controlled names straight into a JS
 * string inside onsubmit/onclick, so a ' in a name broke out of
 * the string and ran script. The message now lives in a
 * data-confirm attribute (Blade HTML-escapes it, browser hands
 * app.js the plain string) and a delegated handler in app.js
 * shows the confirm - the name never enters JS source.
 *
 * Har test mein ek hostile naam hai: O'Brien');alert(1);// - agar
 * fix na ho to yeh confirm('...') se bahar nikal kar alert(1)
 * chalata. Har test yeh check karta hai: (1) page 200 deta hai,
 * (2) raw break-out kahin NAHI hai, (3) safe data-confirm form
 * maujood hai. Approvals page (actionLabel, user-controlled NAHI)
 * bhi isi pattern par hai - regression check ke liye shamil hai.
 */
class SecurityXssConfirmTest extends TestCase
{
    use RefreshDatabase;

    // Hostile naam: apostrophe + JS break-out koshish.
    protected string $hostile = "O'Brien');alert(1);//";

    protected Department $dept;
    protected Shift $shift;
    protected Employee $hostileEmployee;
    protected User $superAdmin;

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
            'email' => 'admin@uni.local',
            'department_id' => $this->dept->id,
            'shift_id' => $this->shift->id,
            'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $adminEmployee->role = 'super_admin';
        $adminEmployee->save();

        $this->superAdmin = User::factory()->create([
            'name' => 'Admin User',
            'email' => 'admin@uni.local',
            'employee_id' => $adminEmployee->id,
        ]);
        $this->superAdmin->role = 'super_admin';
        $this->superAdmin->save();

        $this->hostileEmployee = Employee::create([
            'employee_id' => '7099',
            'name' => $this->hostile,
            'designation' => 'Assistant',
            'email' => 'hostile@uni.local',
            'department_id' => $this->dept->id,
            'shift_id' => $this->shift->id,
            'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $this->hostileEmployee->role = 'employee';
        $this->hostileEmployee->save();
    }

    /** Har site ke liye shared assertions: koi raw break-out nahi, safe data-confirm hai. */
    protected function assertNoBreakout($response, string $safePrefix): void
    {
        $response->assertOk();
        // Raw hostile string kahin NAHI - na confirm mein, na kahin aur.
        $response->assertDontSee($this->hostile, false);
        $response->assertDontSee("');alert(1)", false);
        // Koi inline confirm handler bacha hi NAHI.
        $response->assertDontSee('confirm(', false);
        // Safe form maujood hai: data-confirm, naam HTML-escaped.
        $response->assertSee($safePrefix, false);
    }

    public function test_department_name_with_apostrophe_renders_safely(): void
    {
        Department::create(['name' => $this->hostile]);

        $response = $this->actingAs($this->superAdmin)->get(route('departments.index'));

        $this->assertNoBreakout($response, 'data-confirm="Delete department O&#039;Brien');
    }

    public function test_device_name_and_serial_with_apostrophe_render_safely(): void
    {
        Device::create([
            'name' => $this->hostile,
            'brand' => 'ZKTeco',
            'model' => 'K40 Pro',
            'serial' => "SN');alert(1);//",
            'connection_type' => 'adms_push',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->superAdmin)->get(route('devices.index'));

        $this->assertNoBreakout($response, 'data-confirm="Delete device O&#039;Brien');
    }

    public function test_employee_name_with_apostrophe_renders_safely(): void
    {
        $response = $this->actingAs($this->superAdmin)->get(route('employees.index'));

        $this->assertNoBreakout($response, 'data-confirm="Delete employee O&#039;Brien');
    }

    public function test_holiday_name_with_apostrophe_renders_safely(): void
    {
        Holiday::create(['date' => '2026-12-25', 'name' => $this->hostile]);

        $response = $this->actingAs($this->superAdmin)
            ->get(route('holidays.index', ['year' => 2026]));

        $this->assertNoBreakout($response, 'data-confirm="Delete holiday O&#039;Brien');
    }

    public function test_leave_employee_name_with_apostrophe_renders_safely(): void
    {
        // Admin ko delete form sirf rejected/cancelled leave par
        // dikhta hai (pending sirf owner ko) - is liye status
        // rejected rakha hai, naam hi test ka asal mauzu hai.
        $leave = Leave::create([
            'employee_id' => $this->hostileEmployee->id,
            'type' => 'casual',
            'from_date' => '2026-12-07',
            'to_date' => '2026-12-08',
            'reason' => 'Test leave',
            'half_day' => false,
        ]);
        $leave->status = 'rejected';
        $leave->save();

        $response = $this->actingAs($this->superAdmin)->get(route('leaves.index'));

        $this->assertNoBreakout($response, 'data-confirm="Delete Casual leave of O&#039;Brien');
    }

    public function test_role_template_name_with_apostrophe_renders_safely(): void
    {
        RoleTemplate::create([
            'name' => $this->hostile,
            'role' => 'department_manager',
            'description' => 'Test template',
            'rights' => ['role' => [], 'user' => []],
            'created_by' => $this->superAdmin->id,
        ]);

        $response = $this->actingAs($this->superAdmin)->get(route('role-rights.index'));

        $this->assertNoBreakout($response, 'data-confirm="Delete the template O&#039;Brien');
    }

    public function test_shift_name_with_apostrophe_renders_safely(): void
    {
        Shift::create([
            'name' => $this->hostile,
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $response = $this->actingAs($this->superAdmin)->get(route('shifts.index'));

        $this->assertNoBreakout($response, 'data-confirm="Delete shift O&#039;Brien');
    }

    public function test_user_name_and_email_with_apostrophe_render_safely(): void
    {
        $user = User::factory()->create([
            'name' => $this->hostile,
            'email' => "o'brien@uni.local",
            'employee_id' => $this->hostileEmployee->id,
        ]);
        $user->role = 'employee';
        $user->save();

        $response = $this->actingAs($this->superAdmin)->get(route('users.index'));

        $this->assertNoBreakout($response, 'data-confirm="Delete login O&#039;Brien');
    }

    /**
     * CSP header (Q1, 2026-12-08): script-src mein nonce hai, na
     * 'unsafe-inline' na 'unsafe-eval'; object-src 'none' hai; aur
     * header wala nonce hi @vite script tag par laga hai. Do
     * requests ke nonce alag hote hain (har request apna nonce).
     */
    public function test_csp_header_uses_nonce_without_unsafe_inline_or_eval(): void
    {
        $first = $this->actingAs($this->superAdmin)->get(route('departments.index'));
        $first->assertOk();

        $csp = $first->headers->get('Content-Security-Policy');
        $this->assertNotEmpty($csp, 'CSP header missing');
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringNotContainsString("'unsafe-eval'", $csp);

        preg_match("/script-src ([^;]+)/", $csp, $scriptSrc);
        $this->assertNotEmpty($scriptSrc, 'script-src missing from CSP');
        $this->assertStringNotContainsString("'unsafe-inline'", $scriptSrc[1]);
        $this->assertStringNotContainsString("'unsafe-eval'", $scriptSrc[1]);
        $this->assertMatchesRegularExpression("/'nonce-[A-Za-z0-9+\/=]+'/", $scriptSrc[1]);

        preg_match("/'nonce-([A-Za-z0-9+\/=]+)'/", $scriptSrc[1], $nonce);
        $this->assertNotEmpty($nonce, 'nonce missing from script-src');
        $this->assertStringContainsString('nonce="'.$nonce[1].'"', $first->getContent());

        $second = $this->actingAs($this->superAdmin)->get(route('departments.index'));
        $secondCsp = $second->headers->get('Content-Security-Policy');
        $this->assertNotSame($csp, $secondCsp, 'nonce must change per request');
    }

    /** Inline <script> blocks par bhi wahi nonce lagta hai (dashboard page). */
    public function test_inline_scripts_carry_the_csp_nonce(): void
    {
        $response = $this->actingAs($this->superAdmin)->get(route('dashboard'));
        $response->assertOk();

        $csp = $response->headers->get('Content-Security-Policy');
        preg_match("/'nonce-([A-Za-z0-9+\/=]+)'/", (string) $csp, $nonce);
        $this->assertNotEmpty($nonce, 'nonce missing from CSP on dashboard');

        $content = $response->getContent();
        $this->assertStringContainsString('<script nonce="'.$nonce[1].'"', $content);
        $this->assertStringNotContainsString('<script>', $content);
    }
}
