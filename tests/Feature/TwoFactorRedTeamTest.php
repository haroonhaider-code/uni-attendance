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
 * Red-team findings (2026-12-09) - Group C scope (2FA files).
 *
 * - R10 MEDIUM: TOTP code dobara istemal hota tha (window ke andar
 *   doosri login bhi pass). Ab ek code sirf ek dafa chalta hai:
 *   aakhri code + waqt users table mein record hota hai, 120 second
 *   ke andar wohi code dobara reject hota hai.
 * - R13 MEDIUM: enrolment ke baad recovery codes dikhte hi nahi the
 *   (middleware challenge par bhej deta tha, flash khatam). Ab
 *   confirm() kamyab hote hi session ko challenge-passed mark karta
 *   hai - user ne abhi code de kar 2FA prove kiya hai.
 * - R14 LOW: binding se pehle 404 aana record ke hone ya na hone ka
 *   pata deta tha. Ab challenge pass kiye baghair user ko 404 ki
 *   jagah challenge (ya enforced unenrolled ko setup) milta hai.
 *
 * Run: php8.4 vendor/bin/phpunit --filter=TwoFactorRedTeamTest
 */
class TwoFactorRedTeamTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;
    protected User $staffUser;
    protected Employee $adminEmployee;

    protected function setUp(): void
    {
        parent::setUp();

        $dept = Department::create(['name' => 'Computing Labs']);
        $shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $this->adminEmployee = Employee::create([
            'employee_id' => '7001',
            'name' => 'Admin User',
            'designation' => 'Assistant',
            'department_id' => $dept->id,
            'shift_id' => $shift->id,
            'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $this->adminEmployee->role = 'employee';
        $this->adminEmployee->save();

        $this->adminUser = User::factory()->create([
            'name' => 'Admin User',
            'email' => 'admin@uni.local',
            'employee_id' => $this->adminEmployee->id,
        ]);
        $this->adminUser->role = 'admin';
        $this->adminUser->save();

        $staffEmployee = Employee::create([
            'employee_id' => '7002',
            'name' => 'Staff User',
            'designation' => 'Assistant',
            'department_id' => $dept->id,
            'shift_id' => $shift->id,
            'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $staffEmployee->role = 'employee';
        $staffEmployee->save();

        $this->staffUser = User::factory()->create([
            'name' => 'Staff User',
            'email' => 'staff@uni.local',
            'employee_id' => $staffEmployee->id,
        ]);
        $this->staffUser->role = 'employee';
        $this->staffUser->save();
    }

    protected function currentCode(User $user): string
    {
        return (new Google2FA())->getCurrentOtp($user->fresh()->two_factor_secret);
    }

    /** Agle time-step ka code (window ±1 step, is liye valid hai). */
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

    /** R10 (service): wohi code dobara reject hota hai, naya code chalta hai. */
    public function test_same_totp_code_cannot_be_verified_twice(): void
    {
        $this->confirmTwoFactor($this->adminUser);

        $service = app(TwoFactorService::class);
        $code = $this->nextCode($this->adminUser);

        $this->assertTrue($service->verifyCode($this->adminUser->fresh(), $code));
        $this->assertFalse($service->verifyCode($this->adminUser->fresh(), $code));
        $this->assertFalse($service->verifyCode($this->adminUser->fresh(), '000000'));
    }

    /** R10 (HTTP): doosri login mein wohi challenge code reject hota hai. */
    public function test_same_challenge_code_rejected_on_second_login(): void
    {
        $this->confirmTwoFactor($this->adminUser);

        $code = $this->nextCode($this->adminUser);

        $this->actingAs($this->adminUser)
            ->post(route('two-factor-challenge.verify'), ['code' => $code])
            ->assertRedirect(route('dashboard'));

        // Fresh login jaisa: flag ke baghair wohi code dobara.
        $this->actingAs($this->adminUser)
            ->withSession(['two_factor_authenticated' => false])
            ->post(route('two-factor-challenge.verify'), ['code' => $code])
            ->assertSessionHasErrors('code');

        $this->actingAs($this->adminUser)
            ->withSession(['two_factor_authenticated' => false])
            ->get(route('dashboard'))
            ->assertRedirect(route('two-factor-challenge.show'));
    }

    /** R13: enrolment ke foran baad recovery codes dikhte hain. */
    public function test_recovery_codes_visible_right_after_enrolment(): void
    {
        $this->actingAs($this->adminUser)->get(route('profile.two-factor.show'))->assertOk();
        $code = $this->currentCode($this->adminUser);

        $response = $this->actingAs($this->adminUser)
            ->post(route('profile.two-factor.confirm'), ['code' => $code, 'current_password' => 'password']);
        $response->assertRedirect(route('profile.two-factor.recovery-codes'));

        $codes = $response->getSession()->get('recovery_codes') ?? [];
        $this->assertCount(8, $codes);

        // Bina withSession flag ke: confirm ne session ko
        // challenge-passed mark kiya hai, is liye page khulta hai
        // aur codes dikhte hain (pehle yahan challenge redirect tha).
        $this->actingAs($this->adminUser)
            ->get(route('profile.two-factor.recovery-codes'))
            ->assertOk()
            ->assertSee($codes[0]);
    }

    /** R14: challenge se pehle na-maujood ID bhi challenge deta hai, 404 nahi. */
    public function test_nonexistent_id_returns_challenge_not_404_before_challenge(): void
    {
        $this->confirmTwoFactor($this->adminUser);

        // R13: confirm ne is session ka flag lagaya hai - fresh
        // login jaisa karne ke liye flag saaf karo.
        $this->actingAs($this->adminUser)
            ->withSession(['two_factor_authenticated' => false])
            ->get('/employees/99999')
            ->assertRedirect(route('two-factor-challenge.show'));

        $this->actingAs($this->adminUser)
            ->withSession(['two_factor_authenticated' => false])
            ->get('/departments/99999')
            ->assertRedirect(route('two-factor-challenge.show'));

        // Maujood ID par bhi challenge hi milta hai (pehle jaisa).
        $this->actingAs($this->adminUser)
            ->withSession(['two_factor_authenticated' => false])
            ->get('/employees/'.$this->adminEmployee->id)
            ->assertRedirect(route('two-factor-challenge.show'));
    }

    /** R14: challenge pass karne ke baad na-maujood ID 404 deta hai. */
    public function test_nonexistent_id_is_404_after_challenge(): void
    {
        $this->confirmTwoFactor($this->adminUser);

        $this->actingAs($this->adminUser)
            ->withSession(['two_factor_authenticated' => true])
            ->get('/employees/99999')
            ->assertNotFound();
    }

    /** R14: bina 2FA wala user pehle jaisa 404 pata hai. */
    public function test_user_without_two_factor_still_gets_404(): void
    {
        $this->actingAs($this->staffUser)
            ->get('/employees/99999')
            ->assertNotFound();
    }

    /** R14: enforced unenrolled admin ko na-maujood ID par setup milta hai. */
    public function test_enforced_unenrolled_admin_gets_setup_for_nonexistent_id(): void
    {
        config(['two_factor.enforce_roles' => ['admin', 'hr', 'it']]);

        $this->actingAs($this->adminUser)
            ->get('/employees/99999')
            ->assertRedirect(route('profile.two-factor.show'));
    }
}
