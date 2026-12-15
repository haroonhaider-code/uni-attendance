<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use App\Models\UserPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Flow issues (2026-12-08) - teen masle ek jagah:
 *
 * 1. Backup restore pehli click par 405: password confirm ke
 *    baad intended() GET-redirect POST restore URL par jata tha.
 *    Ab confirm GET page (backups.restore.confirm) par lagta hai,
 *    aur uska form POST karta hai.
 * 2. IT user (view-reports toggle ke saath) ka Reports link
 *    monthly par 403 deta tha - ab woh Daily Report kholta hai.
 * 3. 2FA challenge page bina confirm ke user ko bhi code form
 *    dikhata tha - ab woh dashboard par jata hai.
 *
 * NOTE: yeh tests PHP 8.4 ke baghair likhe gaye hain (VM par
 * sirf php8.3 hai, suite chal nahi sakta) - UNRUN hain, pehle
 * run par green hone chahiye.
 */
class FlowIssues20261208Test extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected User $itUser;

    protected string $backupFile = 'flowfix-test-backup.sql';

    protected function setUp(): void
    {
        parent::setUp();

        $dept = Department::create(['name' => 'Computing Labs']);
        $shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);
        $adminEmployee = Employee::create([
            'employee_id' => '7001',
            'name' => 'Admin User',
            'designation' => 'Assistant',
            'department_id' => $dept->id,
            'shift_id' => $shift->id,
            'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $adminEmployee->role = 'employee';
        $adminEmployee->save();

        $itEmployee = Employee::create([
            'employee_id' => '7006',
            'name' => 'IT User',
            'designation' => 'Assistant',
            'department_id' => $dept->id,
            'shift_id' => $shift->id,
            'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $itEmployee->role = 'employee';
        $itEmployee->save();

        $this->adminUser = User::factory()->create([
            'name' => 'Admin User',
            'email' => 'admin@uni.local',
            'employee_id' => $adminEmployee->id,
        ]);
        $this->adminUser->role = 'admin';
        $this->adminUser->save();

        $this->itUser = User::factory()->create([
            'name' => 'IT User',
            'email' => 'it@uni.local',
            'employee_id' => $itEmployee->id,
        ]);
        $this->itUser->role = 'it';
        $this->itUser->save();

        // IT ko view-reports toggle do - bina is ke Reports link
        // dikhta hi nahi, aur yahi woh user hai jisko 403 milta tha.
        UserPermission::setGrants((int) $this->itUser->id, 'it', ['view-reports' => true]);
    }

    protected function tearDown(): void
    {
        Storage::disk('backups')->delete($this->backupFile);

        parent::tearDown();
    }

    protected function currentCode(User $user): string
    {
        return (new Google2FA())->getCurrentOtp($user->fresh()->two_factor_secret);
    }

    protected function confirmTwoFactor(User $user): void
    {
        $this->actingAs($user)->get(route('profile.two-factor.show'))->assertOk();
        $this->actingAs($user)
            ->post(route('profile.two-factor.confirm'), ['code' => $this->currentCode($user), 'current_password' => 'password'])
            ->assertRedirect(route('profile.two-factor.recovery-codes'));
    }

    /** Confirm page bina confirmed password ke confirm screen par bhejta hai. */
    public function test_restore_confirm_page_redirects_to_password_confirm_without_confirmation(): void
    {
        $this->actingAs($this->adminUser)
            ->get(route('backups.restore.confirm', $this->backupFile))
            ->assertRedirect(route('password.confirm'));
    }

    /** Confirm page confirmed password ke saath khulta hai, POST form ke saath. */
    public function test_restore_confirm_page_renders_with_confirmed_password(): void
    {
        Storage::disk('backups')->put($this->backupFile, '-- test backup, never a real restore target');

        $this->actingAs($this->adminUser)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('backups.restore.confirm', $this->backupFile))
            ->assertOk()
            ->assertSee($this->backupFile)
            ->assertSee(route('backups.restore', $this->backupFile), false);
    }

    /** Poora flow: confirm ke baad GET confirm page khulta hai, 405 nahi, phir restore request banti hai. */
    public function test_restore_flow_after_password_confirm_lands_on_get_page_not_405(): void
    {
        Storage::disk('backups')->put($this->backupFile, '-- test backup, never a real restore target');

        $confirmUrl = route('backups.restore.confirm', $this->backupFile);

        // Pehli click: confirm page confirm screen par bhejta hai.
        $this->actingAs($this->adminUser)
            ->get($confirmUrl)
            ->assertRedirect(route('password.confirm'));

        // Password confirm ke baad intended URL GET confirm page hai,
        // POST restore URL nahi - is liye 405 nahi aata.
        $this->actingAs($this->adminUser)
            ->post('/confirm-password', ['password' => 'password'])
            ->assertRedirect($confirmUrl);

        // Confirm page khulta hai (200, 405 nahi).
        $this->actingAs($this->adminUser)
            ->get($confirmUrl)
            ->assertOk()
            ->assertSee($this->backupFile);

        // Uska form POST karta hai - darkhwast banti hai.
        $this->actingAs($this->adminUser)
            ->post(route('backups.restore', $this->backupFile))
            ->assertRedirect(route('approvals.index'));

        $this->assertDatabaseHas('approval_requests', [
            'action' => 'backup.restore',
            'requester_id' => $this->adminUser->id,
            'status' => 'pending',
        ]);
    }

    /** Seedha POST ab bhi pehle password confirm mangta hai (purana gate test lock). */
    public function test_restore_post_still_requires_confirmed_password(): void
    {
        $this->actingAs($this->adminUser)
            ->post(route('backups.restore', ['file' => 'missing.enc']))
            ->assertRedirect(route('password.confirm'));
    }

    /** IT ka Reports link Daily Report ki taraf jata hai, monthly ki taraf nahi. */
    public function test_it_reports_link_points_to_daily_report(): void
    {
        $response = $this->actingAs($this->itUser)->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee(route('reports.daily'), false);
        $response->assertDontSee(route('reports.monthly'), false);
    }

    /** IT Daily Report khol sakta hai, monthly par 403 milta hai. */
    public function test_it_user_can_open_daily_report_but_not_monthly(): void
    {
        $this->actingAs($this->itUser)
            ->get(route('reports.daily'))
            ->assertOk();

        $this->actingAs($this->itUser)
            ->get(route('reports.monthly'))
            ->assertForbidden();
    }

    /** Admin ka Reports link pehle jaisa monthly par hi rehta hai. */
    public function test_admin_reports_link_still_points_to_monthly(): void
    {
        $this->actingAs($this->adminUser)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('reports.monthly'), false);
    }

    /** Bina 2FA wala user challenge page par nahi, dashboard par jata hai. */
    public function test_two_factor_challenge_redirects_user_without_any_two_factor(): void
    {
        $this->assertNull($this->adminUser->fresh()->two_factor_confirmed_at);

        $this->actingAs($this->adminUser)
            ->get(route('two-factor-challenge.show'))
            ->assertRedirect(route('dashboard'));
    }

    /** Secret bana hua par confirm na hua ho, tab bhi challenge nahi khulta. */
    public function test_two_factor_challenge_redirects_user_with_unconfirmed_secret(): void
    {
        $this->actingAs($this->adminUser)->get(route('profile.two-factor.show'))->assertOk();

        $user = $this->adminUser->fresh();
        $this->assertNotNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_confirmed_at);

        $this->actingAs($this->adminUser)
            ->get(route('two-factor-challenge.show'))
            ->assertRedirect(route('dashboard'));
    }

    /** Confirmed user ke liye challenge page pehle jaisa khulta hai. */
    public function test_two_factor_challenge_still_renders_for_confirmed_user(): void
    {
        $this->confirmTwoFactor($this->adminUser);

        $this->assertNotNull($this->adminUser->fresh()->two_factor_confirmed_at);

        $this->actingAs($this->adminUser)
            ->get(route('two-factor-challenge.show'))
            ->assertOk()
            ->assertSee('Authentication code');
    }
}
