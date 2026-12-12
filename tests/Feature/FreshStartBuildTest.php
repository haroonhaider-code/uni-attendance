<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

/**
 * Fresh-start / build checks (Team 1, 2026-12-12): naya clone pehle
 * din hi chalna chahiye - composer install, key:generate, aur npm
 * build se pehle wali friendly 503 page. Yeh tests sirf wohi teen
 * raste band karte hain jo fresh clone par toote hue mile thay,
 * koi feature ya data nahi badalte.
 */
class FreshStartBuildTest extends TestCase
{
    /**
     * Composer extension ka naam underscore wala hota hai
     * (ext-pdo_sqlite). Hyphen wala naam (ext-pdo-sqlite) Composer
     * kabhi match nahi karta, is liye pdo_sqlite maujood hone ke
     * bawajood fresh `composer install` fail ho jata tha.
     */
    public function test_composer_requires_pdo_sqlite_with_underscore_name(): void
    {
        $composer = json_decode(file_get_contents(base_path('composer.json')), true);

        $this->assertArrayHasKey('ext-pdo_sqlite', $composer['require']);
        $this->assertArrayNotHasKey('ext-pdo-sqlite', $composer['require']);
    }

    /**
     * Fresh .env mein APP_KEY khali hota hai aur pehla command hi
     * `php artisan key:generate` hai - woh khud MissingAppKey par
     * nahi girna chahiye. Asli subprocess chalaya jata hai kyun ke
     * test app ke andar guard pehle se resolve ho chuka hota hai,
     * wahan yeh bug nazar nahi aata.
     */
    public function test_key_generate_boots_without_an_app_key(): void
    {
        $command = 'APP_KEY= '.escapeshellarg(PHP_BINARY).' '
            .escapeshellarg(base_path('artisan')).' key:generate --show 2>&1';

        exec($command, $output, $exitCode);

        $this->assertSame(0, $exitCode, implode("\n", $output));
        $this->assertStringStartsWith('base64:', trim(implode("\n", $output)));
    }

    /**
     * npm build se pehle public/build nahi hota. DEPLOY.md ka waada
     * hai ke page friendly 503 de, 500 nahi. @vite() ka exception
     * Blade ViewException mein lapeta hua aata hai, handler ko woh
     * bhi pakarna hai.
     */
    public function test_missing_vite_build_renders_friendly_503_not_500(): void
    {
        Vite::useBuildDirectory('build-team1-missing');
        Vite::useManifestFilename('manifest.json');

        try {
            $this->get('/login')
                ->assertStatus(503)
                ->assertSee('CSS build missing', false);
        } finally {
            Vite::useBuildDirectory('build');
        }
    }

    /**
     * Security headers har web response par hain - error page bhi
     * page hai. 404 (dotfile / galat URL) aur 419 (CSRF) par bhi
     * CSP aur frame protection aana chahiye, sirf 200 par nahi.
     */
    public function test_error_pages_carry_security_headers(): void
    {
        $this->get('/.env')
            ->assertNotFound()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $csp = $this->get('/nonexistent-team1')->headers->get('Content-Security-Policy');
        $this->assertNotNull($csp);
        $this->assertStringContainsString("default-src 'self'", $csp);
    }

    public function test_aborted_error_page_carries_security_headers(): void
    {
        // Test mein CSRF band hota hai, is liye 419 wala rasta yahan
        // nahi banta - abort(403) wohi exception-response wala rasta
        // hai jis par headers ghayab thay.
        Route::get('/team1-abort', fn () => abort(403));

        $this->get('/team1-abort')
            ->assertForbidden()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}
