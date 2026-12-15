<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Session version check (Team 2 adversarial review, 2026-12-15).
 *
 * Har login session apne andar users.session_version ka number
 * rakhti hai (login par likha jata hai). Password, role ya email
 * badle to User::invalidateAllSessions() number barha deta hai,
 * aur purani session agli request par yahan logout ho jati hai.
 *
 * Yeh is liye lazmi hai ke sessions table ki rows delete karna
 * sirf SESSION_DRIVER=database par kaam karta hai. Production
 * template redis hai, wahan woh delete kuch NAHI karti thi aur
 * chori session password reset ke baad bhi zinda rehti thi
 * (live HTTP se sabit kiya gaya tha). Yeh middleware driver se
 * azad hai: session jahan bhi store ho, number match na ho to
 * session khatam.
 *
 * WHAT THIS IS NOT FOR: yeh login NAHI karata aur role NAHI
 * deta. Jis session mein number hi na ho (is feature se pehle
 * ki session, ya remember-me se bani nayi session) woh maujooda
 * number apna leti hai, warna deploy par sab ek saath logout
 * ho jate. Login ke baad bani har session mein number lazmi
 * hota hai, is liye us ke baad ki chori session number purana
 * honay par marti hai.
 */
class EnsureSessionVersion
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        $current = (int) ($user->session_version ?? 0);
        $inSession = $request->session()->get('session_version');

        if ($inSession === null) {
            $request->session()->put('session_version', $current);

            return $next($request);
        }

        if ((int) $inSession !== $current) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->withErrors(['email' => 'Your session has ended because your account security changed. Please log in again.']);
        }

        return $next($request);
    }
}
