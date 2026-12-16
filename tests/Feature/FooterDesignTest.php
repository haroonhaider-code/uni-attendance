<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Footer (Haroon, 2026-12-15 aur 2026-12-16): pehle kaali
 * patti, phir bhaari navy footer; Haroon ne kaha website ki
 * look bakwaas hai. Ab footer halka, compact, safed hai aur
 * is ki CSS component ke andar hai taake purani compiled
 * build par bhi footer na toote. Yeh test wohi tartib pin
 * karta hai taake footer dobara bhaari ya toota na bane.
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

        // Apni CSS wala halka footer: Tailwind class par
        // bharosa NAHI, warna purani build par toot jata hai.
        $this->assertStringContainsString('sf-footer', $html);
        $this->assertStringContainsString('.sf-accent', $html);
        $this->assertStringNotContainsString('bg-slate-900 text-slate-300', $html);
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
