<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\ViteManifestNotFoundException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // ADMS push (2026-12-06): /iclock/* is called by the K40 Pro
        // itself, which cannot send a CSRF token — exempt it. The
        // endpoints authenticate the DEVICE instead (serial allowlist
        // + IP/comm-key checks in AdmsPushController), so CSRF
        // exemption here does not open a browser attack: a browser
        // POST to /iclock/cdata without a known device serial is
        // dropped by the controller.
        $middleware->validateCsrfTokens(except: [
            'iclock/*',
        ]);
        // Round 6 (Panel Round 5 backlog — stale-session is_active):
        // log out a logged-in user the moment their linked employee
        // record is deactivated, instead of letting the old session
        // linger until the gates deny it page by page.
        $middleware->web(append: [
            \App\Http\Middleware\EnsureActiveAccount::class,
            // Must-change-password (audit Q3, 2026-12-05): Admin ke
            // banaye hue naye user ko pehli login par password badalna
            // lazmi hai — yeh middleware usay Profile page par bhejta
            // hai jab tak woh password na badal lay.
            \App\Http\Middleware\EnsurePasswordChanged::class,
            // Security headers (Haroon, 2026-12-06 — G1): har web
            // response par OWASP headers (nosniff, SAMEORIGIN, CSP,
            // HSTS sirf HTTPS par).
            \App\Http\Middleware\SecurityHeaders::class,
            // Two-factor challenge (Haroon, 2026-12-06 — A1):
            // confirmed 2FA wala user har login ke baad code diye
            // baghair aage nahi ja sakta.
            \App\Http\Middleware\EnsureTwoFactorAuthenticated::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // IT fix (Role Testing): a missing Vite manifest (public/build is
        // gitignored, so a fresh clone has no build) used to be an HTTP 500
        // with a stack trace / blank page, because every layout calls
        // @vite(). Render a friendly 503 instead — the error view uses
        // plain HTML only (no @vite, no app layout) so it cannot throw
        // the same exception again.
        $exceptions->render(function (ViteManifestNotFoundException $e, Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'CSS build missing - run npm run build'], 503);
            }

            return response()->view('errors.build-missing', [], 503);
        });
        // Round 5 fix (Technical P2-14): a STALE public/hot file (left
        // behind by a dead `npm run dev` server) makes Vite throw a
        // "hot file / connection refused to 127.0.0.1:5173" exception
        // instead of the manifest error above — same blank page, different
        // cause, and the fix is different too (delete public/hot, do NOT
        // rebuild). Render the same friendly 503 with the hot-file cause
        // spelled out, so the operator stops re-running npm run build.
        // (ViteException is the base class; the message check keeps this
        // handler from swallowing unrelated Vite errors, which still get
        // the default handling.)
        $exceptions->render(function (\Illuminate\Foundation\ViteException $e, Request $request) {
            $message = $e->getMessage();
            if (! str_contains($message, 'hot') && ! str_contains($message, '5173')) {
                return null;
            }
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Vite dev server is not running (stale public/hot file) - delete public/hot or start npm run dev'], 503);
            }

            return response()->view('errors.build-missing', ['hot' => true], 503);
        });
    })->create();
