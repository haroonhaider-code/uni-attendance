<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MustChangePasswordTest extends TestCase
{
    use RefreshDatabase;

    // Flag fillable NAHI hai (role ki tarah) — is liye test mein bhi
    // explicit assignment se set hota hai, bilkul production code ki tarah.
    private function flaggedUser(): User
    {
        $user = User::factory()->create();
        $user->must_change_password = true;
        $user->save();

        return $user;
    }

    public function test_admin_created_user_has_must_change_password_flag(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'New Employee',
            'email' => 'new.employee@nu.edu.pk',
            'password' => 'TempPassword123',
            'password_confirmation' => 'TempPassword123',
            'role' => 'employee',
        ]);

        $response->assertRedirect(route('users.index'));

        // Admin ka banaya hua user pehli login par password badlay ga.
        $this->assertDatabaseHas('users', [
            'email' => 'new.employee@nu.edu.pk',
            'must_change_password' => true,
        ]);
    }

    public function test_flagged_user_is_redirected_to_profile_on_login(): void
    {
        $user = $this->flaggedUser();

        // Asli login (actingAs nahi) — session ke saath.
        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect('/dashboard');

        $this->get('/dashboard')
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('must_change_password', true);
    }

    public function test_password_update_works_while_flagged_and_clears_flag(): void
    {
        $user = $this->flaggedUser();

        // Flag ke bawajood password.update khula rehta hai (warna
        // user password badal hi na sakay).
        $response = $this->actingAs($user)->put(route('password.update'), [
            'current_password' => 'password',
            'password' => 'NewPassword1234',
            'password_confirmation' => 'NewPassword1234',
        ]);

        $response->assertSessionHasNoErrors('updatePassword');
        $response->assertSessionHas('status', 'password-updated');

        $this->assertTrue(Hash::check('NewPassword1234', $user->fresh()->password));
        $this->assertFalse($user->fresh()->must_change_password);

        // Flag clear honay ke baad dashboard khul jata hai.
        $this->actingAs($user)->get('/dashboard')->assertOk();
    }

    public function test_existing_user_without_flag_is_never_redirected(): void
    {
        // Puranay accounts (flag false, migration default) par koi
        // pabandi nahi — dashboard seedha khulta hai.
        $user = User::factory()->create();

        // fresh() lazmi hai — factory yeh column nahi likhta, is liye
        // in-memory model par attribute NULL hota hai (DB default false
        // sirf fresh read par milta hai). Upar wala test bhi isi liye
        // fresh() use karta hai.
        $this->assertFalse($user->fresh()->must_change_password);

        $this->actingAs($user)->get('/dashboard')->assertOk();
    }
}
