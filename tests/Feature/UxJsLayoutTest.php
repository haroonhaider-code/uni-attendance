<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * UX review Group A (2026-12-12): JS handler, layout, footer,
 * semantics. Report: ui-ux-review-2026-12-12.md.
 *
 * Yeh test sirf woh cheezein pakarta hai jo server se dikh sakti
 * hain (flash ek dafa, error page, skip link, h1, footer rang,
 * modal attributes, app.js ka ek handler). Asal click/confirm ka
 * bartao browser mein hai, woh yahan NAHI parkha ja sakta - us ke
 * liye app.js ke andar tartib (pehle confirm, phir band) pin ki
 * hai, taake koi ulta kar de to test laal ho jaye.
 */
class UxJsLayoutTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        return User::factory()->create(['role' => 'super_admin']);
    }

    /**
     * Must-fix 2: success message har page par sirf EK dafa.
     * Pehle yeh 6 pages apna block bhi dikhate thay aur layout
     * wala bhi, to wohi message do dafa aata tha.
     */
    public function test_success_flash_shows_once_on_the_six_pages(): void
    {
        $admin = $this->superAdmin();
        $pages = [
            route('approvals.index'),
            route('auto-checkout-settings.index'),
            route('overtime-approvals.index'),
            route('role-rights.index'),
            route('profile.two-factor.show'),
        ];

        foreach ($pages as $url) {
            $response = $this->actingAs($admin)
                ->withSession(['success' => 'UXFLASHONCE'])
                ->get($url);

            $response->assertOk();
            $this->assertSame(
                1,
                substr_count($response->getContent(), 'UXFLASHONCE'),
                "Success message ek se zyada dafa aaya: {$url}"
            );
        }

        // Recovery codes page sirf codes ke saath khulta hai.
        $response = $this->actingAs($admin)
            ->withSession([
                'success' => 'UXFLASHONCE',
                'recovery_codes' => ['AAAA-BBBB', 'CCCC-DDDD'],
            ])
            ->get(route('profile.two-factor.recovery-codes'));

        $response->assertOk();
        $this->assertSame(1, substr_count($response->getContent(), 'UXFLASHONCE'));
    }

    /**
     * Must-fix 2: session error ke liye layout mein global
     * role=alert jagah - pehle sirf 2 pages error dikhate thay.
     */
    public function test_layout_shows_session_error_once_with_alert_role(): void
    {
        $response = $this->actingAs($this->superAdmin())
            ->withSession(['error' => 'UXERRORONCE'])
            ->get(route('approvals.index'));

        $response->assertOk()
            ->assertSee('role="alert"', false)
            ->assertSee('UXERRORONCE');
        $this->assertSame(1, substr_count($response->getContent(), 'UXERRORONCE'));
    }

    /**
     * Should-fix 24: branded error pages, wapas jaane ke link ke
     * saath. 403/404 asal response se, 419/500 view se (419 ke
     * liye CSRF token kharab karna aur 500 ke liye jaan boojh kar
     * crash karna test mein NAHI karna chahiye).
     */
    public function test_error_pages_are_branded_with_back_link(): void
    {
        $this->get('/no-such-page-ux-test')
            ->assertNotFound()
            ->assertSee('FAST NUCES')
            ->assertSee('Page not found')
            ->assertSee('Back to Dashboard')
            ->assertSee(url('/dashboard'), false);

        $staff = User::factory()->create(['role' => 'employee']);
        $this->actingAs($staff)->get(route('role-rights.index'))
            ->assertForbidden()
            ->assertSee('FAST NUCES')
            ->assertSee('Access denied')
            ->assertSee('Back to Dashboard');

        foreach (['403', '404', '419', '500'] as $code) {
            $html = view("errors.{$code}")->render();
            $this->assertStringContainsString($code, $html);
            $this->assertStringContainsString('FAST NUCES', $html);
            $this->assertStringContainsString('Back to Dashboard', $html);
            $this->assertStringContainsString('Developed by Haroon Haider', $html);
        }
    }

    /**
     * Should-fix 12 + must-fix 4 + should-fix 25: skip link, h1,
     * aria-current, mobile menu ki unchai, halka compact footer
     (2026-12-16: bhaari navy footer Haroon ko pasand nahi aaya).
     * Header patti ka rang waisa hi safed hai (NAHI badla).
     */
    public function test_app_layout_semantics_and_light_footer(): void
    {
        $response = $this->actingAs($this->superAdmin())->get(route('dashboard'));

        $response->assertOk()
            ->assertSee('Skip to main content')
            ->assertSee('href="#main-content"', false)
            ->assertSee('id="main-content"', false)
            ->assertSee('<h1', false)
            ->assertSee('aria-current="page"', false)
            ->assertSee('max-h-[calc(100dvh-4rem)]', false)
            ->assertSee('overflow-y-auto', false)
            ->assertSee('sf-footer', false)
            ->assertDontSee('bg-slate-900 text-slate-300', false)
            ->assertSee('sf-link', false)
            ->assertSee('Developed by Haroon Haider')
            // Header ka rang NAHI badla (Haroon ki shart).
            ->assertSee('bg-white/95', false);
    }

    /**
     * Guest page ki asal kharabiyan: title h1, card ke kinaron par
     * jagah, halka footer, forgot-password par autocomplete.
     * Login ka design NAHI badla gaya.
     */
    public function test_guest_pages_h1_margin_footer_and_autocomplete(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('<h1 class="text-center text-lg font-bold text-slate-900">Biometric Attendance System</h1>', false)
            ->assertSee('sf-footer', false)
            ->assertDontSee('bg-slate-900 text-slate-300', false)
            ->assertSee('Developed by Haroon Haider');

        // Card wala hissa px-4 ke andar hai, taake phone par card
        // screen ke kinaron ko na chhooye.
        $guest = file_get_contents(resource_path('views/layouts/guest.blade.php'));
        $this->assertStringContainsString('flex flex-1 flex-col items-center justify-center px-4', $guest);

        $this->get('/forgot-password')
            ->assertOk()
            ->assertSee('autocomplete="email"', false);
    }

    /** Welcome page ka footer bhi wohi halka compact footer hai. */
    public function test_welcome_footer_is_light(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('sf-footer', false)
            ->assertSee('sf-link', false)
            ->assertSee('Developed by Haroon Haider');
    }

    /**
     * Should-fix 18: modal dialog semantics + password par
     * autocomplete. Focus wapas bhejna app.js/Alpine mein hai,
     * yahan sirf attributes pin hain.
     */
    public function test_modal_has_dialog_semantics_and_autocomplete(): void
    {
        $this->actingAs($this->superAdmin())->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('role="dialog"', false)
            ->assertSee('aria-modal="true"', false)
            ->assertSee('aria-labelledby="modal-title-confirm-user-deletion"', false)
            ->assertSee('id="modal-title-confirm-user-deletion"', false)
            ->assertSee('autocomplete="current-password"', false);

        // Live review 2026-12-15: modal ki focus logic Alpine CSP ki
        // wajah se Blade se app.js ke registered component mein gayi -
        // opener wali lines ab wahan pin hain, Blade mein sirf naam hai.
        $modal = file_get_contents(resource_path('js/app.js'));
        $this->assertStringContainsString('this.opener = document.activeElement', $modal);
        $this->assertStringContainsString('this.opener.focus()', $modal);
    }

    /**
     * Must-fix 1 + should-fix 14: ek hi submit handler app.js
     * mein - pehle confirm, phir SAARE submit buttons band,
     * aria-busy aur "Saving...". Layout mein inline disable
     * script NAHI bachi (woh confirm se pehle chalti thi aur
     * cancel par button hamesha ke liye band reh jata tha).
     */
    public function test_single_confirm_then_disable_handler_in_app_js(): void
    {
        $js = file_get_contents(resource_path('js/app.js'));

        $this->assertSame(1, substr_count($js, "addEventListener('submit'"));
        $this->assertLessThan(
            strpos($js, 'button.disabled = true'),
            strpos($js, 'window.confirm'),
            'Confirm band karne se PEHLE hona chahiye, warna cancel par button band reh jayega.'
        );
        $this->assertStringContainsString("form.setAttribute('aria-busy', 'true')", $js);
        $this->assertStringContainsString("'Saving...'", $js);
        $this->assertStringContainsString('button[type="submit"]', $js);
        $this->assertStringContainsString('opacity-50', $js);

        foreach (['layouts/app.blade.php', 'layouts/guest.blade.php'] as $layout) {
            $html = file_get_contents(resource_path('views/'.$layout));
            $this->assertStringNotContainsString('<script', $html, "{$layout} mein inline script NAHI honi chahiye.");
            $this->assertStringNotContainsString('button.disabled', $html);
        }
    }

    /**
     * Should-fix 27: encashment saal auto-submit NAHI hota,
     * Show button hamesha dikhta hai.
     */
    public function test_encashment_year_has_no_auto_submit_and_shows_button(): void
    {
        $this->actingAs($this->superAdmin())->get(route('year-end-encashment.settings'))
            ->assertOk()
            ->assertDontSee('data-submit-on-change', false)
            // Merge note: button hamesha dikhta hai (Group A), label ab har
            // filter form jaisa "Filter" hai (Group C), "Show" nahi.
            ->assertSee('>Filter</button>', false);

        $js = file_get_contents(resource_path('js/app.js'));
        $this->assertStringNotContainsString('submitOnChange', $js);
    }

    /** Should-fix 20 + 21: app.css mein dono qawaid maujood hain. */
    public function test_app_css_reduced_motion_and_scroll_padding(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertStringContainsString('scroll-padding-top: 5rem', $css);
        $this->assertStringContainsString('@media (prefers-reduced-motion: reduce)', $css);
        $this->assertStringContainsString('transition-duration: 0.01ms', $css);
    }
}
