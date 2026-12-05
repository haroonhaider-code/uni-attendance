<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Yeh middleware purani (stale) session wali khaami band karta hai — LoginRequest se judi hai.
 * Login to deactivated employee ke liye band hai aur har Gate isActiveAccount() mangta hai,
 * lekin jo session HR ke deactivate karne se PEHLE login ho chuka tha, woh zinda rehta tha —
 * dashboard par koi Gate nahi, is liye purana session use parh sakta tha.
 * Yeh middleware har web request par check karta hai: login user ka linked employee record
 * ab inactive ho to foran logout karke login page par bhej deta hai.
 * Jin logins ka koi employee record nahi (unlinked), woh active gine jate hain — unhe
 * deactivate karne ko kuch hai hi nahi — aur guest requests aise hi guzar jati hain.
 * handle() logout ke saath session invalidate karta hai aur token dobara banata hai,
 * taake purana session dobara istemal na ho sake.
 */
class EnsureActiveAccount
{
    /**
     * Har web request par check karta hai: login user ka linked employee record inactive
     * ho to foran logout karke login page par bhej deta hai (purani session ki khaami band
     * karta hai). Guest requests aur unlinked users aise hi guzar jate hain. Wapas karta
     * hai agla response, ya deactivated user ke liye login page par redirect.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if ($user && ! $user->isActiveAccount()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->withErrors(['email' => 'Your account has been deactivated — please contact HR/Admin to reactivate it.']);
        }

        return $next($request);
    }
}
