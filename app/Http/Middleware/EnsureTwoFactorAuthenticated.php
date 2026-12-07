<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Two-factor challenge (Haroon, 2026-12-06 - A1).
 *
 * Jis user ne 2FA confirm kiya hai (two_factor_confirmed_at set),
 * woh har login ke baad authenticator app ka 6-digit code (ya
 * recovery code) diye baghair aage nahi ja sakta - session mein
 * 'two_factor_authenticated' flag lagta hai challenge pass karne
 * par. Bina confirm ke (sirf secret, enrolment adhoori) koi
 * challenge nahi - warna enrolment ke doran lockout ho jata.
 *
 * Challenge page + logout is se guzarte hain (warna loop), aur
 * guest ko auth middleware sambhalta hai.
 *
 * Yeh enrolment force NAHI karta - jisne confirm nahi kiya, woh
 * aise hi guzar jata hai. Mandatory-for-admins alag step hai
 * (Haroon ke enroll karne ke baad).
 */
class EnsureTwoFactorAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->two_factor_confirmed_at) {
            return $next($request);
        }

        if ($request->session()->get('two_factor_authenticated')) {
            return $next($request);
        }

        if ($request->routeIs('two-factor-challenge.*') || $request->routeIs('logout')) {
            return $next($request);
        }

        return redirect()->route('two-factor-challenge.show');
    }
}
