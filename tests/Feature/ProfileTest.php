<?php
// Yeh file profile page ki jaanch karti hai — profile dikhna, sirf allowed cheezein badalna, aur account delete karna.
namespace Tests\Feature;
// Khaas rule: PATCH /profile se apna login name/email NAHI badla ja sakta — sirf email_notifications badal sakte hain.
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;
    // Yeh test check karta hai ke login user ko /profile page dikhai de (200 status).
    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }
    // Yeh test check karta hai ke PATCH /profile se name/email badalne ki koshish nakam ho — sirf email_notifications badle, verification barkarar rahe.
    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();
        $originalName = $user->name;
        $originalEmail = $user->email;

        // Round 8 fix (Panel + Role), Round 3 (Role re-test) se lock:
        // PATCH /profile se ab apna login name/email NAHI badla ja sakta —
        // server (ProfileUpdateRequest + ProfileController) har role ke liye
        // purani (stored) values wapas rakh deta hai. Yahan sirf
        // email_notifications ki setting badal sakti hai, aur us se
        // email_verified_at clear NAHI hona chahiye, kyunke email
        // khud to badli hi nahi.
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
    // Yeh test check karta hai ke admin ho ya plain employee — koi bhi PATCH /profile se apna name/email na badal sake.
    public function test_profile_update_cannot_change_own_name_or_email_for_admin_and_employee(): void
    {
        // Round 3 (Role re-test): pehle yeh bypass role ke hisab se tha —
        // Admin / HR / IT / Department Manager apna login name/email badal
        // sakte the, plain employee nahi. Ab server lock HAR role par
        // lagta hai, is liye dono taraf check karte hain: ek privileged
        // admin AUR ek plain employee — dono ki stored name/email crafted
        // PATCH ke baad bhi waisi ki waisi rehni chahiye.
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
    // Yeh test check karta hai ke email waisi hi rahe to email_verified_at bhi barkarar rahe — dobara verify karne ki zaroorat na pare.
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
    // Yeh test check karta hai ke sahi password de kar user apna account delete kar sake aur guest ban jaye.
    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        // Aakhri-user ki hifazat (ProfileController::destroy): database mein sirf ek user ho
        // to delete rok di jati hai, is liye pehle doosra account banana zaroori hai
        // taake yeh delete kamyab ho sake.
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
    // Yeh test check karta hai ke database ka aakhri user apna account delete NA kar sake — system mein hamesha kam se kam ek user rehna chahiye.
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
    // Yeh test check karta hai ke ghalat password de kar account delete NA ho — userDeletion error bag mein password ki ghalti aani chahiye.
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
