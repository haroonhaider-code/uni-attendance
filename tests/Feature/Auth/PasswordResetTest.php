<?php
// Yeh file password reset (bhoola hua password) ki jaanch karti hai — sirf asli user hi naya password bana sake.
namespace Tests\Feature\Auth;
// Reset link mangna, link se form khulna, aur sahi token se naya password lagna — yeh sab yahan cover hai.
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;
    // Yeh test check karta hai ke /forgot-password page khul kar 200 status deta hai.
    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertStatus(200);
    }
    // Yeh test check karta hai ke apni email dene par user ko ResetPassword notification milti hai.
    public function test_reset_password_link_can_be_requested(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
    }
    // Yeh test check karta hai ke reset link mein mile token se /reset-password form khulta hai (200 status).
    public function test_reset_password_screen_can_be_rendered(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
            $response = $this->get('/reset-password/'.$notification->token);

            $response->assertStatus(200);

            return true;
        });
    }
    // Yeh test check karta hai ke sahi token se naya password lag jaye aur user login page par chala jaye.
    public function test_password_can_be_reset_with_valid_token(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $response = $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'new-password1', // Naya password app ke rule ke mutabiq hai: kam se kam 12 harf + ek number — taake kamzor password se account hack na ho.
                'password_confirmation' => 'new-password1',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login'));

            return true;
        });
    }
}
