<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * H-5 (2026-12-07, fix/ingestion-auth): 2FA-enrolled user jiska
 * password admin ne reset kiya ho, redirect loop mein nahi
 * phansta.
 *
 * WHAT THIS COVERS: must_change_password + confirmed 2FA wala
 * user /two-factor-challenge khol sakta hai (200, profile.edit
 * par redirect nahi) - challenge password change se PEHLE aata
 * hai. Profile page usay challenge par bhejta hai, aur challenge
 * se wapas profile par loop nahi banta.
 *
 * WHAT THIS DOES NOT COVER: poora login flow (password reset +
 * login + challenge + password change) - yeh test middleware
 * chain ka loop-torna hissa check karta hai, baaki TwoFactorTest
 * mein hai.
 *
 * Run: php8.4 vendor/bin/phpunit --filter=TwoFactorPasswordChangeLoopTest
 */
class TwoFactorPasswordChangeLoopTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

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
        $employee->role = 'admin';
        $employee->save();

        $this->user = User::factory()->create([
            'name' => 'Admin User',
            'email' => 'admin@uni.local',
            'employee_id' => $employee->id,
        ]);
        $this->user->role = 'admin';
        $this->user->save();

        // 2FA confirm karo (HTTP flow, TwoFactorTest jaisa).
        $this->actingAs($this->user)->get(route('profile.two-factor.show'))->assertOk();
        $code = (new Google2FA())->getCurrentOtp($this->user->fresh()->two_factor_secret);
        $this->actingAs($this->user)
            ->post(route('profile.two-factor.confirm'), ['code' => $code, 'current_password' => 'password'])
            ->assertRedirect(route('profile.two-factor.recovery-codes'));
        $this->assertNotNull($this->user->fresh()->two_factor_confirmed_at);

        // Admin ne password reset kiya - must_change_password on.
        // must_change_password fillable nahi hai, explicit assignment.
        $this->user->must_change_password = true;
        $this->user->save();
    }

    /** Challenge khulta hai (200) - profile.edit par loop nahi banta. */
    public function test_reset_two_factor_user_reaches_the_challenge(): void
    {
        $this->actingAs($this->user)
            ->get(route('two-factor-challenge.show'))
            ->assertOk();
    }

    /** Profile page challenge par bhejta hai - challenge hi chain ka aakhir hai. */
    public function test_profile_page_redirects_to_the_challenge_not_a_loop(): void
    {
        // R13: setUp mein confirm ne is session ka flag lagaya
        // hai - fresh login jaisa karne ke liye flag saaf karo,
        // warna profile.edit seedha khul jata hai.
        $this->actingAs($this->user)
            ->withSession(['two_factor_authenticated' => false])
            ->get(route('profile.edit'))
            ->assertRedirect(route('two-factor-challenge.show'));
    }

    /** Doosre pages par must-change abhi bhi lagta hai (exemption sirf challenge ki hai). */
    public function test_dashboard_still_requires_password_change_first(): void
    {
        $this->actingAs($this->user)
            ->get(route('dashboard'))
            ->assertRedirect(route('profile.edit'));
    }
}
