<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Must-change-password (audit Q3, 2026-12-05): Admin ne jab naya
 * account banaya ho to user pehli login par apna password badlay
 * baghair aagay nahi ja sakta — har web request usay Profile page
 * par bhej deti hai jab tak flag clear na ho. Guest requests
 * guzarti hain (login page khula rehta hai), aur jin routes par
 * password badla jata hai woh khuli rehti hain, warna user kabhi
 * password badal hi na sakay (redirect loop).
 */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (! $user || ! $user->must_change_password) {
            return $next($request);
        }

        // Redirect loop se bachao: profile.edit (form), password.update
        // (PUT /password), password.confirm (GET+POST) aur logout khulay
        // rakho. POST confirm-password ka koi route name nahi hai, is
        // liye usay path se bhi check kiya gaya hai.
        // Audit fix (2026-12-05): email-verification routes bhi khuli
        // rakho — verification.verify / .send / .notice. In ke baghair
        // must-change user verification link par click karta to yeh
        // middleware usay profile.edit par bhej deta, aur signed link
        // kabhi VerifyEmailController tak pahunchta hi nahi — email
        // verify hi na hoti (password badalne ke baad link dobara
        // click karna parta). Verification sirf user ki apni email
        // verify karti hai (signed URL), is liye koi privilege nahi.
        if ($request->routeIs('profile.edit', 'password.update', 'password.confirm', 'logout', 'verification.notice', 'verification.verify', 'verification.send')
            || $request->is('confirm-password')) {
            return $next($request);
        }

        return redirect()->route('profile.edit')
            ->with('must_change_password', true);
    }
}
