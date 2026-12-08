<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\RedirectResponse;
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
 * Enforcement (security audit Q6, 2026-12-08): jab
 * TWO_FACTOR_ENFORCE_ROLES mein user ka role ho aur usne 2FA
 * confirm NAHI kiya ho, to woh setup page (profile.two-factor)
 * par bheja jata hai - enroll kar sakta hai, lockout NAHI hota.
 * Default OFF hai (flag khali), is liye pehle wala behavior
 * badalta NAHI jab tak Haroon enroll karke flag na lagaye. Yeh
 * enrolment force NAHI karta ke password band ho jaye - sirf
 * app ke pages band hote hain jab tak 2FA confirm na ho.
 * 'admin' likhne par super_admin bhi enforced hota hai.
 */
class EnsureTwoFactorAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        // Enforced role, 2FA confirm nahi hua: setup page par bhejo,
        // taake enroll kar sake. Setup / confirm / recovery-codes /
        // challenge / logout / profile / password-change khule rakho,
        // warna user enroll hi na kar sake ya password badal na sake
        // (redirect loop). Baaki har page band hai jab tak 2FA
        // confirm na ho.
        if (! $user->two_factor_confirmed_at && $this->roleEnforced($user)) {
            if ($request->routeIs(
                'profile.two-factor.*',
                'two-factor-challenge.*',
                'profile.edit',
                'profile.update',
                'password.update',
                'password.confirm',
                'verification.*',
                'logout'
            ) || $request->is('confirm-password')) {
                return $next($request);
            }

            return redirect()->route('profile.two-factor.show');
        }

        if (! $user->two_factor_confirmed_at) {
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

    /**
     * R14 (red team, 2026-12-09): binding se pehle 404 aana record
     * ke hone ya na hone ka pata deta hai. Yeh method exception
     * handler (bootstrap/app.php) ke liye hai: ModelNotFoundException
     * par jo user challenge pass kiye baghair hai, usay 404 ki jagah
     * challenge (ya enforced unenrolled ko setup) par bhejo. Jo user
     * challenge pass kar chuka hai, ya jis ki 2FA hi nahi, usay null
     * milta hai - us ka 404 pehle jaisa hi rehta hai.
     */
    public function redirectForUnchallengedUser(Request $request): ?RedirectResponse
    {
        $user = $request->user();

        if (! $user) {
            return null;
        }

        if (! $user->two_factor_confirmed_at) {
            return $this->roleEnforced($user)
                ? redirect()->route('profile.two-factor.show')
                : null;
        }

        if ($request->session()->get('two_factor_authenticated')) {
            return null;
        }

        return redirect()->route('two-factor-challenge.show');
    }

    /**
     * Kya is user ka role enforced list mein hai? Flag khali ho to
     * koi role enforced NAHI hai (default OFF). 'admin' super_admin
     * ko bhi cover karta hai, kyunke super_admin bhi admin hai.
     */
    protected function roleEnforced(User $user): bool
    {
        $enforced = config('two_factor.enforce_roles', []);

        if (! is_array($enforced) || $enforced === []) {
            return false;
        }

        $role = mb_strtolower($user->effectiveRole());

        if (in_array($role, $enforced, true)) {
            return true;
        }

        return $role === 'super_admin' && in_array('admin', $enforced, true);
    }
}

