<?php
// Yeh file login/logout ki jaanch karti hai — sahi user andar aa sake, ghalat password wala bahar rahe.
namespace Tests\Feature\Auth;
// Login screen khulna, login karna, ghalat password rokna aur logout — yeh sab yahan cover hai.
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;
    // Yeh test check karta hai ke /login page khul kar 200 status deta hai — login form nazar aana chahiye.
    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }
    // Yeh test check karta hai ke sahi email + password se user login ho kar dashboard par jata hai.
    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }
    // Yeh test check karta hai ke ghalat password se login NA ho — user guest hi rahe, yeh security ka bunyadi rule hai.
    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }
    // Yeh test check karta hai ke login ke baad logout karne par user guest ban jaye aur home page par chala jaye.
    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }
}
