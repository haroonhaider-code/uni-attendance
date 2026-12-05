<?php
// Yeh file registration band hone ki jaanch karti hai — bahar se koi bhi khud account na bana sake.
namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    // Public registration jaan boojh kar BAND hai — routes/auth.php mein register routes band hain
    // aur admin account pehle se bana hua hai (haroon@uni.local). Yeh tests us faisle ko lock karte hain:
    // /register par koi bhi aaye to 404 mile — na form dikhe, na naya account bane.
    // Yeh test check karta hai ke /register kholne par 404 mile — registration form dikhai hi na de.
    public function test_registration_screen_is_not_available(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(404);
    }
    // Yeh test check karta hai ke /register par POST karne par bhi 404 mile aur user guest hi rahe — koi naya account na bane.
    public function test_new_users_cannot_register(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertStatus(404);
        $this->assertGuest();
    }
}
