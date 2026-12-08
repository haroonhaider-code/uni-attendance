<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Security audit Q3 + Q4 (2026-12-09).
 *
 * Q3: bcrypt sirf pehlay 72 bytes dekhta hai, is liye 72 se lamba
 * password kabhi hash ya check nahi hona chahiye. Har password
 * wali jagah par max:72 hai, yeh test usay prove karta hai.
 * Lamba password validation error deta hai, hash nahi banta.
 *
 * Q4: guest limiter email + IP par hai, IP-only nahi. Campus NAT
 * ke peeche ek account ki 5 ghalat login doosray account ko lock
 * nahi karti.
 */
class SecurityQ3Q4Test extends TestCase
{
    use RefreshDatabase;

    /** 73 chars, letters + numbers, sirf max:72 fail hona chahiye. */
    protected function longPassword(): string
    {
        return str_repeat('Aa1', 24).'A';
    }

    /** Role fillable nahi hai, is liye create ke baad set karo. */
    protected function makeUserWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->role = $role;
        $user->save();

        return $user->fresh();
    }

    public function test_login_rejects_password_longer_than_72_chars(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => $this->longPassword(),
        ]);

        $response->assertSessionHasErrors('password');
        $this->assertGuest();
    }

    public function test_password_change_rejects_password_longer_than_72_chars(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->put('/password', [
                'current_password' => 'password',
                'password' => $this->longPassword(),
                'password_confirmation' => $this->longPassword(),
            ]);

        $response->assertSessionHasErrorsIn('updatePassword', 'password');
        $this->assertTrue(Hash::check('password', $user->refresh()->password));
    }

    public function test_confirm_password_rejects_password_longer_than_72_chars(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/confirm-password', [
            'password' => $this->longPassword(),
        ]);

        $response->assertSessionHasErrors('password');
    }

    public function test_password_reset_rejects_password_longer_than_72_chars(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $response = $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => $this->longPassword(),
            'password_confirmation' => $this->longPassword(),
        ]);

        $response->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('password', $user->refresh()->password));
    }

    public function test_user_create_rejects_password_longer_than_72_chars(): void
    {
        $admin = $this->makeUserWithRole('admin');

        $response = $this->actingAs($admin)->post('/users', [
            'name' => 'New User',
            'email' => 'newuser@uni.local',
            'password' => $this->longPassword(),
            'password_confirmation' => $this->longPassword(),
            'role' => 'employee',
        ]);

        $response->assertSessionHasErrors('password');
        $this->assertDatabaseMissing('users', ['email' => 'newuser@uni.local']);
    }

    public function test_admin_reset_rejects_password_longer_than_72_chars(): void
    {
        $admin = $this->makeUserWithRole('super_admin');
        $target = User::factory()->create(['role' => 'employee']);

        $response = $this->actingAs($admin)->post('/users/'.$target->id.'/reset-password', [
            'password' => $this->longPassword(),
            'password_confirmation' => $this->longPassword(),
        ]);

        $response->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('password', $target->refresh()->password));
    }

    public function test_failed_logins_for_one_email_do_not_lock_out_another_email(): void
    {
        $userA = User::factory()->create(['email' => 'usera@uni.local']);
        $userB = User::factory()->create(['email' => 'userb@uni.local']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'email' => $userA->email,
                'password' => 'wrong-password1',
            ]);
        }

        // User A ab throttled hai, user B ki sahi login chalni chahiye.
        // Dono ki IP ek hi hai (test client), farq sirf email ka hai.
        $response = $this->post('/login', [
            'email' => $userB->email,
            'password' => 'password',
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($userB);
    }

    public function test_bulk_photo_rejects_non_image_file(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $admin = $this->makeUserWithRole('admin');

        $response = $this->actingAs($admin)->post('/employees/import/photos', [
            'photos' => [UploadedFile::fake()->create('notes.txt', 10, 'text/plain')],
        ]);

        $response->assertSessionHasErrors('photos.0');
    }

    public function test_bulk_photo_rejects_image_larger_than_2mb(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $admin = $this->makeUserWithRole('admin');

        // Size construction par lock hoti hai, baad mein append
        // karne se getSize() nahi badalta, is liye bari file
        // pehle se hi bari banao.
        $jpeg1x1 = base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDASIAAhEBAxEB/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/xAAUAQEAAAAAAAAAAAAAAAAAAAAA/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAwDAQACEQMRAD8AvwH/2Q==');
        $big = UploadedFile::fake()->createWithContent('7044.jpg', $jpeg1x1.str_repeat('0', 3 * 1024 * 1024));

        $response = $this->actingAs($admin)->post('/employees/import/photos', [
            'photos' => [$big],
        ]);

        $response->assertSessionHasErrors('photos.0');
    }

    public function test_plain_get_pages_are_not_throttled(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 65; $i++) {
            $response = $this->actingAs($user)->get('/profile');
            $response->assertStatus(200);
        }
    }

    public function test_search_list_gets_are_throttled_after_60_per_minute(): void
    {
        $admin = $this->makeUserWithRole('admin');

        for ($i = 0; $i < 60; $i++) {
            $this->actingAs($admin)->get('/employees?search=x')->assertOk();
        }

        $this->actingAs($admin)->get('/employees?search=x')->assertStatus(429);
    }
}
