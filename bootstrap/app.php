<?php

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\ViteManifestNotFoundException;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Illuminate\Support\Facades\RateLimiter;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // ADMS push (2026-12-06): /iclock/* is called by the K40 Pro
        // itself, which cannot send a CSRF token - exempt it. The
        // endpoints authenticate the DEVICE instead (serial allowlist
        // + IP/comm-key checks in AdmsPushController), so CSRF
        // exemption here does not open a browser attack: a browser
        // POST to /iclock/cdata without a known device serial is
        // dropped by the controller.
        $middleware->validateCsrfTokens(except: [
            'iclock/*',
        ]);
        // Security headers (Haroon, 2026-12-06 - G1): har web
        // response par OWASP headers (nosniff, SAMEORIGIN, CSP,
        // HSTS sirf HTTPS par). Team 1 fix (2026-12-12): yeh web
        // group se global par aa gaya hai, taake /up aur bina web
        // group wale responses par bhi lage; exception wale
        // responses (404/403/419/500) neeche respond() callback se
        // cover hote hain, kyun ke woh middleware pipeline se
        // bahar render hote hain.
        $middleware->append([
            \App\Http\Middleware\SecurityHeaders::class,
        ]);
        // Round 6 (Panel Round 5 backlog - stale-session is_active):
        // log out a logged-in user the moment their linked employee
        // record is deactivated, instead of letting the old session
        // linger until the gates deny it page by page.
        $middleware->web(append: [
            \App\Http\Middleware\EnsureActiveAccount::class,
            // Session version (Team 2, 2026-12-15): password/role/
            // email badle to purani session har driver par marti
            // hai, sirf database driver par nahi.
            \App\Http\Middleware\EnsureSessionVersion::class,
            // Must-change-password (audit Q3, 2026-12-05): Admin ke
            // banaye hue naye user ko pehli login par password badalna
            // lazmi hai - yeh middleware usay Profile page par bhejta
            // hai jab tak woh password na badal lay.
            \App\Http\Middleware\EnsurePasswordChanged::class,
            // Same-origin check (red-team R22, 2026-12-09): CSRF
            // token ke saath foreign Origin wali POST bhi chal gayi
            // thi. Yeh doosri parat hai - token check waisa hi
            // chalta hai. Sirf Origin/Referer bhejne wali likhne
            // wali requests check hoti hain; /iclock/* exempt hai
            // (device Origin nahi bhejta), aur bina header wali
            // requests (curl, device) nahi rokti.
            \App\Http\Middleware\ValidateSameOrigin::class,
            // Two-factor challenge (Haroon, 2026-12-06 - A1):
            // confirmed 2FA wala user har login ke baad code diye
            // baghair aage nahi ja sakta.
            \App\Http\Middleware\EnsureTwoFactorAuthenticated::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // R14 (red team, 2026-12-09): SubstituteBindings 2FA
        // middleware se PEHLE chalta hai, is liye maujood ID par
        // challenge redirect aur na-maujood ID par 404 aata tha -
        // record ke hone ya na hone ka pata chal jata tha. Jo user
        // challenge pass kiye baghair hai, usay 404 ki jagah
        // challenge (ya enforced unenrolled ko setup) par bhejo.
        // Challenge pass kar chuke user ka 404 pehle jaisa hi hai.
        // JSON / device (iclock) requests pe yeh nahi lagta. Note:
        // handler ModelNotFoundException ko pehle se hi
        // NotFoundHttpException bana deta hai, is liye yahi class
        // pakro - aur sirf tab jab koi route match hua ho (warna
        // galat URL ka 404 bhi challenge ban jata).
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->expectsJson() || $request->is('iclock/*') || $request->route() === null) {
                return null;
            }

            return app(\App\Http\Middleware\EnsureTwoFactorAuthenticated::class)
                ->redirectForUnchallengedUser($request);
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // IT fix (Role Testing): a missing Vite manifest (public/build is
        // gitignored, so a fresh clone has no build) used to be an HTTP 500
        // with a stack trace / blank page, because every layout calls
        // @vite(). Render a friendly 503 instead - the error view uses
        // plain HTML only (no @vite, no app layout) so it cannot throw
        // the same exception again.
        // Team 1 fix (2026-12-12): @vite() layout ke andar chalta hai,
        // is liye asal exception Blade ViewException mein lapeta hua
        // aata hai aur sirf ViteManifestNotFoundException wala handler
        // kabhi match hi nahi hota tha - fresh clone par phir bhi 500
        // aata tha. Ab teeno raste (seedha exception, hot-file wala
        // ViteException, aur ViewException mein lapeta hua) ek hi
        // jawab dete hain. Round 5 (Technical P2-14) wala hot-file
        // farq waisa hi hai: stale public/hot par fix build nahi,
        // hot file delete karna hai, is liye message alag hai.
        $buildMissing = function (Request $request, bool $hot) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => $hot
                    ? 'Vite dev server is not running (stale public/hot file) - delete public/hot or start npm run dev'
                    : 'CSS build missing - run npm run build'], 503);
            }

            return response()->view('errors.build-missing', $hot ? ['hot' => true] : [], 503);
        };
        $viteCause = function (\Throwable $e): ?bool {
            // true = hot-file, false = manifest missing, null = Vite ka masla nahi.
            for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
                if ($cause instanceof ViteManifestNotFoundException) {
                    return false;
                }
                if ($cause instanceof \Illuminate\Foundation\ViteException
                    && (str_contains($cause->getMessage(), 'hot') || str_contains($cause->getMessage(), '5173'))) {
                    return true;
                }
            }

            return null;
        };
        $exceptions->render(function (ViteManifestNotFoundException $e, Request $request) use ($buildMissing) {
            return $buildMissing($request, false);
        });
        $exceptions->render(function (\Illuminate\Foundation\ViteException $e, Request $request) use ($buildMissing, $viteCause) {
            $hot = $viteCause($e);

            return $hot === null ? null : $buildMissing($request, $hot);
        });
        $exceptions->render(function (\Illuminate\View\ViewException $e, Request $request) use ($buildMissing, $viteCause) {
            $hot = $viteCause($e);

            return $hot === null ? null : $buildMissing($request, $hot);
        });
        // Team 1 fix (2026-12-12): exception wale responses middleware
        // pipeline se bahar render hote hain, is liye 404/403/419/500
        // par security headers ghayab thay. Yeh callback har rendered
        // exception response par wohi headers jodta hai jo
        // SecurityHeaders middleware aam page par lagata hai - status
        // ya body nahi badalta, maujood header overwrite nahi karta.
        $exceptions->respond(function ($response, \Throwable $e, Request $request) {
            return \App\Http\Middleware\SecurityHeaders::apply($request, $response);
        });
    })
    ->booted(function (): void {
        // Security audit Q4 (2026-12-09): guest limiters per
        // account, IP par nahi. Campus NAT ke peeche sab users ki
        // ek hi IP hoti hai, IP-only limiter par ek shakhs ki 5
        // ghalat login se poora campus lock ho jata tha. Ab har
        // limiter email + IP par hai, to ek account ki koshish
        // doosray account ko nahi rokti. LoginRequest ka per-email
        // + IP counter waisa hi hai, yeh doosri parat hai. Yeh
        // booted callback mein hain, seedha file mein nahi, kyun
        // ke RateLimiter facade tab tak ready nahi hota jab tak
        // app boot na ho. Yeh limiter sirf key banatay hain, koi
        // password ya token save nahi kartay, aur koi naya route
        // nahi kholtay.
        $emailKey = function (Request $request): string {
            $email = $request->input('email');

            return (is_string($email) ? strtolower(trim($email)) : '').'|'.$request->ip();
        };

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by($emailKey($request)));

        RateLimiter::for('forgot-password', fn (Request $request) => Limit::perMinute(5)->by($emailKey($request)));

        RateLimiter::for('reset-password', fn (Request $request) => Limit::perMinute(5)->by($emailKey($request)));

        RateLimiter::for('two-factor-challenge', fn (Request $request) => Limit::perMinute(5)->by(
            strtolower(trim((string) ($request->user()?->email ?? ''))).'|'.$request->ip()
        ));

        // Authenticated writes: har user 60/minute, normal use
        // par koi asar nahi. Sirf likhne wali requests (POST, PUT,
        // PATCH, DELETE) aur ?search= wali list pages ginay jati
        // hain. Saada GET pages (dashboard, list, show) par koi
        // cap nahi, warna ek hi page par bohot si cheezein kholnay
        // wala user bhi ruk jata. Yeh auth group ki sab routes par
        // lagta hai, is liye ?search= wali list pages bhi is mein
        // aa jati hain.
        RateLimiter::for('authenticated-writes', function (Request $request) {
            if ($request->isMethod('get') && ! $request->has('search')) {
                return Limit::none();
            }

            return Limit::perMinute(60)->by(
                'user:'.($request->user()?->id ?? $request->ip())
            );
        });
    })
    ->create();

return $app;
