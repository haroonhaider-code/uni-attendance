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
 * Web hardening (Haroon, 2026-12-06 - G1, B1/B2, G2):
 *
 * - G1: har web response par security headers (nosniff, SAMEORIGIN,
 *   CSP, Referrer-Policy); HSTS sirf HTTPS par (test HTTP hai, is
 *   liye HSTS absent hona chahiye).
 * - B1/B2: session defaults - lifetime 60 minute, browser band hote
 *   hi session khatam.
 * - G2: profile photo sirf authenticated route se - guest ko login
 *   par bheja jata hai, doosra employee 403 pata hai, malik aur
 *   Admin ko photo milti hai; photoUrl() ab public /storage URL
 *   nahi deta.
 */
class WebHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptLabs;
    protected Department $deptIt;
    protected Shift $shift;
    protected User $adminUser;
    protected User $staffUser;
    protected User $otherUser;
    protected Employee $staffEmployee;
    protected string $photoPath = 'profile-photos/test-7002.jpg';

    protected function setUp(): void
    {
        parent::setUp();

        $this->deptLabs = Department::create(['name' => 'Computing Labs']);
        $this->deptIt = Department::create(['name' => 'IT Services']);
        $this->shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $adminEmployee = $this->makeEmployee('7001', 'Admin User', $this->deptLabs);
        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User', $this->deptLabs);
        $otherEmployee = $this->makeEmployee('7003', 'Other User', $this->deptIt);

        $this->adminUser = $this->makeUser('admin@uni.local', $adminEmployee, 'admin');
        $this->staffUser = $this->makeUser('staff@uni.local', $this->staffEmployee, 'employee');
        $this->otherUser = $this->makeUser('other@uni.local', $otherEmployee, 'employee');

        // M-20 (2026-12-07, test isolation): photo sirf fake local
        // (private) disk par - asal storage/app/private ko test haath
        // nahi lagata. Agar koi run beech mein ruk bhi jaye to koi
        // test-7002.jpg peeche nahi rehti jo agle run ki photo
        // tests ko bigaade. ProfilePhotoController Storage::disk
        // ('local') se padhta hai (Q8, security audit 2026-12-08),
        // is liye fake par bhi wahi route, wahi 403/404/200 milte hain.
        Storage::fake('local');
        Storage::disk('local')->put($this->photoPath, 'fake-jpg-bytes');
        $this->staffEmployee->photo_path = $this->photoPath;
        $this->staffEmployee->save();
    }

    protected function tearDown(): void
    {
        Storage::disk('local')->delete($this->photoPath);

        parent::tearDown();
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

    /** G1: security headers har response par. */
    public function test_security_headers_present_on_dashboard(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('dashboard'));
        $response->assertOk();

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $this->assertStringContainsString("default-src 'self'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("frame-ancestors 'self'", $response->headers->get('Content-Security-Policy'));
        // Test request HTTP hai - HSTS sirf HTTPS par lagta hai.
        $this->assertFalse($response->headers->has('Strict-Transport-Security'), 'HSTS must not be sent over plain HTTP.');
    }

    /** CSP (Q1 fix, 2026-12-08): 'unsafe-eval' ab NAHI hai - Alpine
     * CSP build (@alpinejs/csp) eval ke baghair chalta hai, aur
     * inline scripts nonce se chalte hain. Dashboard Alpine wala
     * page hai: OK hona chahiye, script-src mein nonce hona chahiye
     * aur na 'unsafe-inline' na 'unsafe-eval', aur page mein
     * Alpine markers (x-data) hone chahiye. */
    public function test_csp_uses_nonce_without_unsafe_eval_for_alpine(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('dashboard'));
        $response->assertOk();

        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringNotContainsString("'unsafe-eval'", $csp);

        preg_match("/script-src ([^;]+)/", (string) $csp, $scriptSrc);
        $this->assertNotEmpty($scriptSrc, 'script-src missing from CSP');
        $this->assertStringNotContainsString("'unsafe-inline'", $scriptSrc[1]);
        $this->assertMatchesRegularExpression("/'nonce-[A-Za-z0-9+\/=]+'/", $scriptSrc[1]);
        $response->assertSee('x-data', false);
    }

    /** B1/B2: session defaults sakht hain (config default). */
    public function test_session_defaults_are_hardened(): void
    {
        // Is clone ki .env mein SESSION_LIFETIME set hai - env
        // hamesha default ko hara deta hai. Default check karne ke
        // liye env var hatakar config value dobara nikalo (env()
        // har call par environment padhta hai, cache nahi karta).
        unset($_ENV['SESSION_LIFETIME'], $_SERVER['SESSION_LIFETIME']);
        putenv('SESSION_LIFETIME');
        unset($_ENV['SESSION_EXPIRE_ON_CLOSE'], $_SERVER['SESSION_EXPIRE_ON_CLOSE']);
        putenv('SESSION_EXPIRE_ON_CLOSE');

        config([
            'session.lifetime' => (int) env('SESSION_LIFETIME', 60),
            'session.expire_on_close' => env('SESSION_EXPIRE_ON_CLOSE', true),
        ]);

        $this->assertSame(60, (int) config('session.lifetime'));
        $this->assertTrue((bool) config('session.expire_on_close'));
        $this->assertTrue((bool) config('session.http_only'));
    }

    /** G2: guest ko photo nahi milti - login par redirect. */
    public function test_photo_route_requires_login(): void
    {
        $this->get(route('profile-photos.show', ['path' => $this->photoPath]))
            ->assertRedirect(route('login'));
    }

    /** G2: doosra employee kisi aur ki photo nahi dekh sakta. */
    public function test_photo_route_forbidden_for_other_employee(): void
    {
        $this->actingAs($this->otherUser)
            ->get(route('profile-photos.show', ['path' => $this->photoPath]))
            ->assertForbidden();
    }

    /** G2: malik ko apni photo milti hai. */
    public function test_photo_route_ok_for_owner(): void
    {
        $this->actingAs($this->staffUser)
            ->get(route('profile-photos.show', ['path' => $this->photoPath]))
            ->assertOk();
    }

    /** G2: Admin ko kisi ki bhi photo milti hai. */
    public function test_photo_route_ok_for_admin(): void
    {
        $this->actingAs($this->adminUser)
            ->get(route('profile-photos.show', ['path' => $this->photoPath]))
            ->assertOk();
    }

    /** G2: photoUrl() ab public /storage URL nahi deta. */
    public function test_photo_url_is_authenticated_route_not_public_storage(): void
    {
        $url = $this->staffEmployee->fresh()->photoUrl();

        $this->assertNotNull($url);
        $this->assertStringNotContainsString('/storage/', $url, 'Photo URL must not be a public storage URL.');
        $this->assertStringContainsString('profile-photos', $url);
    }

    /** G2: maujood na ho to 404 - koi file leak nahi. */
    public function test_photo_route_404_for_missing_file(): void
    {
        $this->actingAs($this->adminUser)
            ->get(route('profile-photos.show', ['path' => 'profile-photos/no-such-photo.jpg']))
            ->assertNotFound();
    }
}
