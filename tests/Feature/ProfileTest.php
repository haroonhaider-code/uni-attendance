<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();
        $originalName = $user->name;
        $originalEmail = $user->email;

        // Round 8 fix (Panel + Role), locked in by Round 3 (Role
        // re-test): PATCH /profile can NO LONGER change your own login
        // name/email - the server (ProfileUpdateRequest +
        // ProfileController) forces the stored values back for every
        // role. The only change allowed here is the
        // email_notifications preference, and changing it must NOT
        // clear email_verified_at (the email itself never changes).
        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
                'email_notifications' => 1,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame($originalName, $user->name);
        $this->assertSame($originalEmail, $user->email);
        $this->assertNotSame('Test User', $user->name);
        $this->assertNotSame('test@example.com', $user->email);
        $this->assertTrue($user->email_notifications);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_profile_update_cannot_change_own_name_or_email_for_admin_and_employee(): void
    {
        // Round 3 (Role re-test): the bypass was role-shaped - an
        // Admin / HR / IT / Department Manager could once change
        // their own login name/email here while a plain employee
        // could not. The server lock now applies to EVERY role, so
        // assert both ends: a privileged admin AND a plain employee
        // both keep their stored name/email after a crafted PATCH.
        $admin = User::factory()->create(['role' => 'admin']);
        $employee = User::factory()->create();

        foreach ([$admin, $employee] as $user) {
            $originalName = $user->name;
            $originalEmail = $user->email;

            $response = $this
                ->actingAs($user)
                ->patch('/profile', [
                    'name' => 'Hacked Name',
                    'email' => 'hacked@example.com',
                    'email_notifications' => 1,
                ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect('/profile');

            $user->refresh();

            $this->assertSame($originalName, $user->name);
            $this->assertSame($originalEmail, $user->email);
            $this->assertNotSame('Hacked Name', $user->name);
            $this->assertNotSame('hacked@example.com', $user->email);
            // The allowed change still works for both roles.
            $this->assertTrue($user->email_notifications);
            // Email never changed, so verification is never cleared.
            $this->assertNotNull($user->email_verified_at);
        }
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        // Last-user protection (ProfileController::destroy): with only one
        // user in the database the delete is blocked, so a second account
        // must exist first for this delete to succeed.
        User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_last_user_cannot_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasErrorsIn('userDeletion', 'password')
            ->assertRedirect('/profile');

        $this->assertAuthenticated();
        $this->assertNotNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrorsIn('userDeletion', 'password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }
}
