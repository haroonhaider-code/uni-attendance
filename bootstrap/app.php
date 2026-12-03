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
        // Round 6 (Panel Round 5 backlog — stale-session is_active):
        // log out a logged-in user the moment their linked employee
        // record is deactivated, instead of letting the old session
        // linger until the gates deny it page by page.
        $middleware->web(append: [
            \App\Http\Middleware\EnsureActiveAccount::class,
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
    })->create();
