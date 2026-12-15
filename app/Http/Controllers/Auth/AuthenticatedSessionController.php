<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        // Round 5 P1 #12: successful logins are audited (who + when;
        // never the password). Failed logins + lockouts are audited
        // and notified to Admin/IT by LoginSecurityListener
        // (Failed / Lockout events - see AppServiceProvider::boot).
        AuditLog::record('auth.login', $request->user(), null, ['email' => $request->user()->email]);

        $request->session()->regenerate();
        // Session version (Team 2, 2026-12-15): login wali session
        // mein maujooda number lazmi likho, taake baad mein
        // password/role badle to yeh session purani pehchani jaye.
        $request->session()->put('session_version', (int) ($request->user()->session_version ?? 0));

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        // Round 5 P1 #12: logouts are audited - record BEFORE logout,
        // while auth()->id() still resolves for the audit entry.
        if ($request->user()) {
            AuditLog::record('auth.logout', $request->user(), null, ['email' => $request->user()->email]);
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
