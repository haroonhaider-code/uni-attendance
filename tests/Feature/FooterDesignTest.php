<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Footer redesign (Haroon, 2026-12-15): pehle wala footer sirf
 * ek kaali patti thi, beech mein chhota text; Haroon ne kaha
 * footer kharab kar diya hai. Ab footer structured hai: sky
 * accent line, logo ke saath brand lockup, authorised note,
 * campus link, divider ke neeche copyright aur credit.
 * Yeh test wohi tartib pin karta hai taake footer dobara
 * khaali patti na ban jaye.
 */
class FooterDesignTest extends TestCase
{
    use RefreshDatabase;

    private function assertStructuredFooter(string $html): void
    {
        // Brand lockup: logo, campus naam, system naam.
        $this->assertStringContainsString('images/fast-nuces-logo.png', $html);
        $this->assertStringContainsString('FAST NUCES - CFD Campus', $html);
        $this->assertStringContainsString('Biometric Attendance System', $html);

        // Authorised note aur asal campus link.
        $this->assertStringContainsString('For authorised staff use only', $html);
        $this->assertStringContainsString('https://cfd.nu.edu.pk/', $html);

        // Neeche wali patti: copyright aur developer credit.
        $this->assertStringContainsString('All rights reserved.', $html);
        $this->assertStringContainsString('Developed by Haroon Haider', $html);

        // Sky accent line aur phone par stack hone wali tartib.
        $this->assertStringContainsString('bg-gradient-to-r from-sky-800 via-sky-500 to-sky-800', $html);
        $this->assertStringContainsString('flex flex-col gap-6 md:flex-row', $html);
    }

    public function test_login_footer_is_structured(): void
    {
        $this->assertStructuredFooter($this->get('/login')->assertOk()->getContent());
    }

    public function test_welcome_footer_is_structured(): void
    {
        $this->assertStructuredFooter($this->get('/')->assertOk()->getContent());
    }

    public function test_dashboard_footer_is_structured(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);

        $this->assertStructuredFooter(
            $this->actingAs($admin)->get(route('dashboard'))->assertOk()->getContent()
        );
    }
}
