<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use App\Services\EmployeeCsvService;
use App\Services\TwoFactorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Team 2 adversarial review 2026-12-15 ke regression tests.
 *
 * Yeh tests un raston ko band karte hain jahan ek kam-privilege
 * wala actor (HR / plain admin / chori session) woh kaam kar sakta
 * tha jo seedha form ya gate mana karta hai: CSV update se admin
 * record chherna, bulk photo se admin ki photo badalna, bina
 * password 2FA enroll / recovery codes regenerate karna, aur
 * TOTP code ko alternate karke replay karna.
 */
class SecurityAdversarial20261215Test extends TestCase
{
    use RefreshDatabase;

    protected function makeUser(string $role, ?Employee $employee = null): User
    {
        $user = User::factory()->create([
            'employee_id' => $employee?->id,
        ]);
        $user->role = $role;
        $user->save();

        return $user->fresh();
    }

    protected function makeEmployee(string $code, string $role, ?string $email = null): Employee
    {
        $employee = Employee::create([
            'employee_id' => $code,
            'name' => 'Employee '.$code,
            'email' => $email ?? ('emp'.$code.'@uni.local'),
            'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $employee->role = $role;
        $employee->save();

        return $employee->fresh();
    }

    protected function csvRow(array $data): array
    {
        return [['line' => 2, 'data' => array_merge([
            'employee_id' => '', 'name' => '', 'email' => '', 'designation' => '',
            'department' => '', 'shift' => '', 'role' => '', 'joining_date' => '',
            'date_of_birth' => '', 'category' => '', 'campus' => '',
            'specialization' => '', 'is_active' => '',
        ], $data), 'errors' => []]];
    }

    /** HR CSV update se super_admin employee ka email NAHI badal sakta - form wala hi rule. */
    public function test_hr_csv_update_cannot_touch_admin_employee_record(): void
    {
        $hrEmployee = $this->makeEmployee('8001', 'hr');
        $hr = $this->makeUser('hr', $hrEmployee);
        $boss = $this->makeEmployee('8002', 'super_admin');

        $result = EmployeeCsvService::validateUpdateRows(
            $this->csvRow(['employee_id' => '8002', 'email' => 'attacker@evil.local']),
            false,
            $hr
        );

        $this->assertCount(0, $result['valid']);
        $this->assertCount(1, $result['invalid']);
        $this->assertSame('emp8002@uni.local', $boss->fresh()->email);
    }

    /** Plain admin CSV update se super_admin ko demote NAHI kar sakta, doosra super ho tab bhi. */
    public function test_plain_admin_csv_update_cannot_demote_super_admin(): void
    {
        $admin = $this->makeUser('admin');
        $boss = $this->makeEmployee('8003', 'super_admin');
        $this->makeEmployee('8004', 'super_admin');

        $result = EmployeeCsvService::validateUpdateRows(
            $this->csvRow(['employee_id' => '8003', 'role' => 'employee']),
            false,
            $admin
        );

        $this->assertCount(0, $result['valid']);
        $this->assertCount(1, $result['invalid']);
        $this->assertSame('super_admin', $boss->fresh()->role);
    }

    /** HR bulk photo se admin employee ki photo NAHI badal sakta. */
    public function test_hr_bulk_photo_cannot_replace_admin_photo(): void
    {
        Storage::fake('local');
        $hrEmployee = $this->makeEmployee('8005', 'hr');
        $hr = $this->makeUser('hr', $hrEmployee);
        $boss = $this->makeEmployee('8006', 'super_admin');

        $this->actingAs($hr)
            ->post(route('employees.import.photos'), [
                'photos' => [UploadedFile::fake()->image('8006.jpg', 100, 100)],
            ])
            ->assertRedirect();

        $this->assertNull($boss->fresh()->photo_path);
    }

    /** Bina current password ke 2FA confirm NAHI hota - chori password enrolment hijack na kare. */
    public function test_two_factor_confirm_requires_current_password(): void
    {
        $user = $this->makeUser('employee');
        $this->actingAs($user)->get(route('profile.two-factor.show'))->assertOk();
        $code = (new Google2FA())->getCurrentOtp($user->fresh()->two_factor_secret);

        $this->actingAs($user)
            ->post(route('profile.two-factor.confirm'), ['code' => $code])
            ->assertSessionHasErrors('current_password');

        $this->assertNull($user->fresh()->two_factor_confirmed_at);
    }

    /** Bina current password ke recovery codes regenerate NAHI hote. */
    public function test_two_factor_regenerate_requires_current_password(): void
    {
        $user = $this->makeUser('employee');
        $user->two_factor_secret = (new TwoFactorService())->generateSecret();
        $user->two_factor_confirmed_at = now();
        $user->two_factor_recovery_codes = [TwoFactorService::hashRecoveryCode('AAAAA-BBBBB')];
        $user->save();

        $this->actingAs($user)
            ->withSession(['two_factor_authenticated' => true])
            ->post(route('profile.two-factor.recovery-codes.regenerate'))
            ->assertSessionHasErrors('current_password');

        $this->assertSame(
            [TwoFactorService::hashRecoveryCode('AAAAA-BBBBB')],
            $user->fresh()->two_factor_recovery_codes
        );
    }

    /** TOTP replay: current code ke baad pichla code, phir current dobara - dono reject. */
    public function test_totp_alternating_replay_is_rejected(): void
    {
        $user = $this->makeUser('employee');
        $service = new TwoFactorService();
        $user->two_factor_secret = $service->generateSecret();
        $user->two_factor_confirmed_at = now();
        $user->save();

        $google2fa = new Google2FA();
        $secret = $user->fresh()->two_factor_secret;
        $timestamp = $google2fa->getTimestamp();
        $current = $google2fa->oathTotp($secret, $timestamp);
        $previous = $google2fa->oathTotp($secret, $timestamp - 1);

        $this->assertTrue($service->verifyCode($user->fresh(), $current));
        $this->assertFalse($service->verifyCode($user->fresh(), $previous));
        $this->assertFalse($service->verifyCode($user->fresh(), $current));
    }

    /** Purana session_version wali session dashboard NAHI khol sakti, driver jo bhi ho. */
    public function test_stale_session_version_is_logged_out(): void
    {
        $user = $this->makeUser('employee');
        $user->invalidateAllSessions();

        $this->actingAs($user->fresh())
            ->withSession(['session_version' => 0])
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));
    }

    /** Login session mein maujooda version likhta hai, taake baad ka bump pehchana jaye. */
    public function test_login_stamps_session_version(): void
    {
        $user = $this->makeUser('employee');
        $user->invalidateAllSessions();

        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard'));

        $this->assertSame(1, (int) session('session_version'));
    }

    /** Audit scrub nested credential keys bhi mask karta hai. */
    public function test_audit_scrub_masks_nested_credentials(): void
    {
        $log = \App\Models\AuditLog::record('test.probe', null, null, [
            'outer' => ['password' => 'should-not-appear', 'name' => 'ok'],
        ]);

        $this->assertSame('[redacted]', $log->new_values['outer']['password']);
        $this->assertSame('ok', $log->new_values['outer']['name']);
    }
}
