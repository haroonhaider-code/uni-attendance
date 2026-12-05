<?php
// Yeh file password badalne (update) ki jaanch karti hai — purana password sahi ho to hi naya lage.
namespace Tests\Feature\Auth;
// Naya password app ke rule ke mutabiq hona chahiye: kam se kam 12 characters aur kam se kam ek number, taake account kamzor password se hack na ho.
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordUpdateTest extends TestCase
{
    use RefreshDatabase;
    // Yeh test check karta hai ke sahi purana password de kar naya password lag jaye aur hash se match kare.
    public function test_password_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->put('/password', [
                'current_password' => 'password',
                'password' => 'new-password1', // Naya password app ke rule ke mutabiq hai: kam se kam 12 harf + ek number — taake kamzor password se account hack na ho.
                'password_confirmation' => 'new-password1',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertTrue(Hash::check('new-password1', $user->refresh()->password));
    }
    // Yeh test check karta hai ke ghalat purana password de kar naya password NA lage — updatePassword error bag mein current_password ki ghalti aani chahiye.
    public function test_correct_password_must_be_provided_to_update_password(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->put('/password', [
                'current_password' => 'wrong-password',
                'password' => 'new-password1', // Naya password app ke rule ke mutabiq hai: kam se kam 12 harf + ek number — taake kamzor password se account hack na ho.
                'password_confirmation' => 'new-password1',
            ]);

        $response
            ->assertSessionHasErrorsIn('updatePassword', 'current_password')
            ->assertRedirect('/profile');
    }
}
