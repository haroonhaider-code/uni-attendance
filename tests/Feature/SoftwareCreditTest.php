<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Software credit (Haroon, 2026-12-06): "Developed by Haroon Haider"
 * in the app footer AND on the login page, rendered from ONE central
 * component (x-software-credit) used by both layouts.
 *
 * Tamper-resistance — honest limit: whoever holds the code can remove
 * any line; 100% unremovable is impossible, especially with a public
 * repo. The protection is DETECTION: this test FAILS if the credit is
 * absent from either layout, so the suite goes red and everyone
 * knows. The guard was verified by temporarily removing the credit
 * and confirming this test failed, then restoring it.
 */
class SoftwareCreditTest extends TestCase
{
    use RefreshDatabase;

    public function test_credit_shows_on_pages_using_the_app_layout(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Developed by Haroon Haider');
    }

    public function test_credit_shows_on_the_login_page(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Developed by Haroon Haider');
    }

    public function test_credit_uses_the_central_component_in_both_layouts(): void
    {
        $this->assertStringContainsString(
            '<x-software-credit />',
            file_get_contents(resource_path('views/layouts/app.blade.php'))
        );
        $this->assertStringContainsString(
            '<x-software-credit />',
            file_get_contents(resource_path('views/layouts/guest.blade.php'))
        );
    }
}
