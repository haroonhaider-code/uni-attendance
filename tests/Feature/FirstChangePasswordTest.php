<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * First-change-password + live password checklist (Haroon, 2026-12-06).
 *
 * (a) First-change: admin create already set must_change_password
 * (MustChangePasswordTest). An admin/IT RESET now sets it too - the
 * reset password is temporary, the user sets their own on next
 * login. The EnsurePasswordChanged middleware redirects a flagged
 * user to the Profile page on ANY page until they change it.
 * (b) Live checklist: one shared component (x-password-checklist)
 * under every password field where a password is set - create user,
 * reset password, update password (+ the email reset-password form).
 * Its three rules are EXACTLY the server rule - min 12 characters,
 * at least one letter, at least one number. NO uppercase / special
 * (Haroon confirmed 2026-12-06 17:47, rule stays as-is).
 */
class FirstChangePasswordTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;
    protected User $staffUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminUser = User::factory()->create(['role' => 'admin']);
        $this->staffUser = User::factory()->create(['role' => 'employee']);
    }

    public function test_admin_reset_sets_must_change_password(): void
    {
        $this->assertFalse($this->staffUser->fresh()->must_change_password);

        $this->actingAs($this->adminUser)
            ->post(route('users.reset-password.update', $this->staffUser), [
                'password' => 'ResetPassword123',
                'password_confirmation' => 'ResetPassword123',
            ])
            ->assertRedirect(route('users.index'));

        $this->assertTrue($this->staffUser->fresh()->must_change_password);
        $this->assertTrue(Hash::check('ResetPassword123', $this->staffUser->fresh()->password));
    }

    public function test_flagged_user_cannot_reach_other_pages_until_changed(): void
    {
        $user = User::factory()->create();
        $user->must_change_password = true;
        $user->save();

        $this->actingAs($user)->get(route('employees.index'))->assertRedirect(route('profile.edit'));
        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('profile.edit'));
        // The change-password page itself stays open.
        $this->actingAs($user)->get(route('profile.edit'))->assertOk();
    }

    public function test_checklist_shows_on_create_user_reset_and_update_password_forms(): void
    {
        // Create user form (admin).
        $this->actingAs($this->adminUser)->get(route('users.create'))
            ->assertOk()
            ->assertSee('password-checklist-password', false)
            ->assertSee('At least 12 characters')
            ->assertSee('At least one letter')
            ->assertSee('At least one number');

        // Reset password form (admin resetting an employee).
        $this->actingAs($this->adminUser)->get(route('users.reset-password', $this->staffUser))
            ->assertOk()
            ->assertSee('password-checklist-password', false)
            ->assertSee('At least 12 characters')
            ->assertSee('At least one letter')
            ->assertSee('At least one number');

        // Update password form (own profile).
        $this->actingAs($this->staffUser)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('password-checklist-update_password_password', false)
            ->assertSee('At least 12 characters')
            ->assertSee('At least one letter')
            ->assertSee('At least one number');
    }

    public function test_checklist_has_no_uppercase_or_special_character_rule(): void
    {
        // The rule stays as-is (Haroon, 2026-12-06 17:47) - the
        // checklist must not invent extra requirements. (The bare
        // word 'uppercase' is a Tailwind class all over the layout,
        // so check the rule sentences, not the word.)
        $this->actingAs($this->adminUser)->get(route('users.create'))
            ->assertOk()
            ->assertDontSee('At least one uppercase')
            ->assertDontSee('special character');
    }

    public function test_checklist_script_checks_the_same_three_rules(): void
    {
        // Server-side: 12+ letters+numbers passes; letters-only and
        // short passwords fail - the checklist mirrors exactly this.
        $content = $this->actingAs($this->adminUser)->get(route('users.create'))->getContent();

        $this->assertStringContainsString('value.length >= 12', $content);
        $this->assertStringContainsString('/[A-Za-z]/', $content);
        $this->assertStringContainsString('/[0-9]/', $content);
        $this->assertStringNotContainsString('[A-Z]', $content);
    }
}
