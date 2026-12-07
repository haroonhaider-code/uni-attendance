<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Round 6 (Panel Round 5 backlog - stale-session is_active): login
 * is blocked for a deactivated employee (LoginRequest) and every
 * Gate requires isActiveAccount(), but a session that was already
 * logged in when HR deactivated the employee stayed alive - the
 * dashboard itself has no Gate, so the stale session could still
 * read it. This middleware closes that hole on every web request:
 * a logged-in user whose linked employee record is now inactive is
 * logged out immediately and sent back to the login page. Unlinked
 * logins count as active (isActiveAccount() - there is nothing to
 * deactivate), and guest requests pass through untouched.
 */
class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if ($user && ! $user->isActiveAccount()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->withErrors(['email' => 'Your account has been deactivated - please contact HR/Admin to reactivate it.']);
        }

        return $next($request);
    }
}
