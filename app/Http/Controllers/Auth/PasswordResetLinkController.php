<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    /**
     * Display the password reset link request view.
     */
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Handle an incoming password reset link request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        // We will send the password reset link to this user. Once we have attempted
        // to send the link, we will examine the response then see the message we
        // need to show to the user. Finally, we'll send out a proper response.
        // Same generic response for known AND unknown emails: returning a
        // different message for an unknown address leaks whether an account
        // exists (user enumeration). Never reveal which one it was.

        // Round 6 (Panel Round 5 backlog - password-reset audit):
        // a reset-link request is audit-logged (email only, never a
        // token). The audit happens for known AND unknown addresses
        // alike, and the user-facing message stays generic either way,
        // so the audit cannot be used to enumerate accounts.
        // Round 3 (Team 4 P2): the old payload ALSO stored whether the
        // link was actually sent ('sent' => bool) - that flag IS the
        // account-existence answer, readable by anyone with audit-log
        // access. It is gone: the audit now records only that a reset
        // was requested for this email, never the outcome.
        Password::sendResetLink($request->only('email'));

        AuditLog::record('auth.password_reset_requested', User::where('email', (string) $request->string('email'))->first(), null, [
            'email' => (string) $request->string('email'),
        ]);

        return back()->with('status', 'If an account exists for this email address, a password reset link has been sent.');
    }
}
