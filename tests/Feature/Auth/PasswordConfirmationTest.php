<?php
// Yeh file password confirmation ki jaanch karti hai — hassas (sensitive) kaam se pehle dobara password mangna.
namespace Tests\Feature\Auth;
// Sahi password se confirm ho, ghalat se na ho — yeh rule yahan lock hai.
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PasswordConfirmationTest extends TestCase
{
    use RefreshDatabase;
    // Yeh test check karta hai ke /confirm-password page khul kar 200 status deta hai.
    public function test_confirm_password_screen_can_be_rendered(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/confirm-password');

        $response->assertStatus(200);
    }
    // Yeh test check karta hai ke sahi password dene par confirmation ho jaye aur koi error na aaye.
    public function test_password_can_be_confirmed(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/confirm-password', [
            'password' => 'password',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();
    }
    // Yeh test check karta hai ke ghalat password se confirmation NA ho — session mein error aana chahiye.
    public function test_password_is_not_confirmed_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/confirm-password', [
            'password' => 'wrong-password',
        ]);

        $response->assertSessionHasErrors();
    }
}
