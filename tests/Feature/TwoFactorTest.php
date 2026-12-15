<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Two-factor authentication (Haroon, 2026-12-06 - A1, TOTP foundation):
 *
 * - Enrolment: setup QR + secret deta hai; sahi code se confirm
 *   hota hai (8 recovery codes ke saath); galat code reject hota hai.
 * - Challenge: confirmed user bina flag ke dashboard nahi khol
 *   sakta - code ya recovery code se khulta hai; recovery code
 *   ONE-TIME hai (dobara nahi chalta).
 * - Unconfirmed user ko challenge nahi lagta (enrolment lockout nahi).
 * - Disable sirf current password se hota hai.
 */
class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        $dept = Department::create(['name' => 'Computing Labs']);
        $shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);
        $employee = Employee::create([
            'employee_id' => '7001',
            'name' => 'Admin User',
            'designation' => 'Assistant',
            'department_id' => $dept->id,
            'shift_id' => $shift->id,
            'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $employee->role = 'employee';
        $employee->save();

        $this->adminUser = User::factory()->create([
            'name' => 'Admin User',
            'email' => 'admin@uni.local',
            'employee_id' => $employee->id,
        ]);
        $this->adminUser->role = 'admin';
        $this->adminUser->save();
    }

    protected function currentCode(User $user): string
    {
        return (new Google2FA())->getCurrentOtp($user->fresh()->two_factor_secret);
    }

    /**
     * Agle time-step ka code - enrolment wala code confirm mein
     * istemal ho chuka hota hai (R10: ek code ek dafa), is liye
     * challenge ke liye naya code chahiye. Window ±1 step hai, to
     * agle step ka code challenge mein valid hai.
     */
    protected function nextCode(User $user): string
    {
        $google2fa = new Google2FA();

        return $google2fa->oathTotp($user->fresh()->two_factor_secret, $google2fa->getTimestamp() + 1);
    }

    protected function confirmTwoFactor(User $user): array
    {
        $this->actingAs($user)->get(route('profile.two-factor.show'))->assertOk();
        $code = $this->currentCode($user);
        $response = $this->actingAs($user)->post(route('profile.two-factor.confirm'), ['code' => $code, 'current_password' => 'password']);
        $response->assertRedirect(route('profile.two-factor.recovery-codes'));

        return $response->getSession()->get('recovery_codes') ?? [];
    }

    /** Setup page secret + QR deti hai, confirm ke baghair challenge nahi lagta. */
    public function test_setup_generates_secret_without_confirming(): void
    {
        $this->actingAs($this->adminUser)
            ->get(route('profile.two-factor.show'))
            ->assertOk()
            ->assertSee('Manual entry secret');

        $user = $this->adminUser->fresh();
        $this->assertNotNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_confirmed_at);

        // Unconfirmed - dashboard khul jata hai, challenge nahi.
        $this->actingAs($this->adminUser)->get(route('dashboard'))->assertOk();
    }

    /** QR code image ki tarah render hota hai, data URI text ki tarah nahi. */
    public function test_setup_page_renders_qr_code_as_image_not_text(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('profile.two-factor.show'));
        $response->assertOk();

        $html = $response->getContent();

        // QR img tag mein aana chahiye, data URI src ke saath.
        $this->assertStringContainsString('<img src="data:image/svg+xml;base64,', $html);

        // Img tag ke bahar kahin bhi data URI text ki tarah nahi hona chahiye.
        $withoutImages = preg_replace('/<img\b[^>]*>/i', '', $html);
        $this->assertStringNotContainsString('data:image/svg+xml;base64,', $withoutImages);
    }

    /** Sahi code se confirm hota hai - 8 recovery codes ke saath. */
    public function test_confirm_with_valid_code_enables_two_factor(): void
    {
        $codes = $this->confirmTwoFactor($this->adminUser);

        $this->assertCount(8, $codes);
        $user = $this->adminUser->fresh();
        $this->assertNotNull($user->two_factor_confirmed_at);
        $this->assertCount(8, $user->two_factor_recovery_codes ?? []);

        // Recovery codes page par codes dikhte hain (ek dafa).
        // (Confirmed user ko challenge flag chahiye - warna
        // middleware challenge par bhej deta hai.)
        $this->actingAs($this->adminUser)
            ->withSession(['recovery_codes' => $codes, 'two_factor_authenticated' => true])
            ->get(route('profile.two-factor.recovery-codes'))
            ->assertOk()
            ->assertSee($codes[0]);
    }

    /** Galat code se confirm nahi hota. */
    public function test_confirm_with_wrong_code_is_rejected(): void
    {
        $this->actingAs($this->adminUser)->get(route('profile.two-factor.show'))->assertOk();

        $this->actingAs($this->adminUser)
            ->post(route('profile.two-factor.confirm'), ['code' => '000000', 'current_password' => 'password'])
            ->assertSessionHasErrors('code');

        $this->assertNull($this->adminUser->fresh()->two_factor_confirmed_at);
    }

    /** Confirmed user bina challenge ke dashboard nahi khol sakta. */
    public function test_confirmed_user_is_challenged_before_dashboard(): void
    {
        $this->confirmTwoFactor($this->adminUser);

        // R13: confirm ne is session ko challenge-passed mark kiya
        // hai, is liye fresh login jaisa karne ke liye flag saaf
        // karo - warna yeh request dashboard khol deti hai.
        $this->actingAs($this->adminUser)
            ->withSession(['two_factor_authenticated' => false])
            ->get(route('dashboard'))
            ->assertRedirect(route('two-factor-challenge.show'));

        $this->actingAs($this->adminUser)
            ->get(route('two-factor-challenge.show'))
            ->assertOk();
    }

    /** Challenge sahi code se pass hota hai. */
    public function test_challenge_with_valid_code_passes(): void
    {
        $this->confirmTwoFactor($this->adminUser);

        // R10: enrolment wala code confirm mein istemal ho chuka
        // hai, is liye challenge agle step ke code se pass hota hai.
        $this->actingAs($this->adminUser)
            ->post(route('two-factor-challenge.verify'), ['code' => $this->nextCode($this->adminUser)])
            ->assertRedirect(route('dashboard'));

        $this->actingAs($this->adminUser)
            ->withSession(['two_factor_authenticated' => true])
            ->get(route('dashboard'))
            ->assertOk();
    }

    /** Challenge galat code se nahi pass hota. */
    public function test_challenge_with_wrong_code_is_rejected(): void
    {
        $this->confirmTwoFactor($this->adminUser);

        $this->actingAs($this->adminUser)
            ->post(route('two-factor-challenge.verify'), ['code' => '000000'])
            ->assertSessionHasErrors('code');
    }

    /** Recovery code ONE-TIME hai - dobara nahi chalta. */
    public function test_recovery_code_works_once_only(): void
    {
        $codes = $this->confirmTwoFactor($this->adminUser);
        $code = $codes[0];

        $this->actingAs($this->adminUser)
            ->post(route('two-factor-challenge.verify'), ['code' => $code])
            ->assertRedirect(route('dashboard'));

        $this->assertCount(7, $this->adminUser->fresh()->two_factor_recovery_codes ?? []);

        $this->actingAs($this->adminUser)
            ->post(route('two-factor-challenge.verify'), ['code' => $code])
            ->assertSessionHasErrors('code');
    }

    /** Disable sirf current password se - secret + confirmed saaf. */
    public function test_disable_requires_current_password_and_clears_secret(): void
    {
        $this->confirmTwoFactor($this->adminUser);

        $this->actingAs($this->adminUser)
            ->withSession(['two_factor_authenticated' => true])
            ->post(route('profile.two-factor.disable'), ['current_password' => 'wrong-password'])
            ->assertSessionHasErrors('current_password');

        $this->actingAs($this->adminUser)
            ->withSession(['two_factor_authenticated' => true])
            ->post(route('profile.two-factor.disable'), ['current_password' => 'password'])
            ->assertRedirect(route('profile.two-factor.show'));

        $user = $this->adminUser->fresh();
        $this->assertNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertNull($user->two_factor_recovery_codes);
    }

    /** Profile page par 2FA setup ka link hai. */
    public function test_profile_page_links_to_two_factor_setup(): void
    {
        $this->actingAs($this->adminUser)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee(route('profile.two-factor.show'));
    }
}
