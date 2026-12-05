<?php

namespace App\Listeners;

use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\FailedLoginNotification;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Notification;

/**
 * Failed-login + lockout alerts (2026-12-05).
 *
 * Wired in AppServiceProvider::boot() (the app has no
 * EventServiceProvider). Throttling itself is untouched — the
 * 5-attempt email+IP limit still lives in LoginRequest.
 *
 * On EVERY Failed event: one 'auth.login_failed' audit entry AND
 * one in-app (database) notification to Admin + IT. The audit
 * used to live in LoginRequest::authenticate() — it moved here so
 * the entry is written exactly once, in one place. On a Lockout
 * event (5 failed attempts): one 'auth.lockout' audit entry AND
 * one notification. NEVER a password or token: the Failed event
 * carries the attempted credentials (email + password) and only
 * the email is ever read; the Lockout event carries the request
 * and only its email + IP are read.
 *
 * Notification noise note: a brute-force probe fires one
 * notification per failed attempt (5 + 1 lockout per run). That
 * is deliberate — each attempt is evidence — but if the bell gets
 * noisy, the next step is to notify on lockout only (see the
 * report question for Haroon).
 */
class LoginSecurityListener
{
    public function handleFailed(Failed $event): void
    {
        $email = $this->attemptedEmail($event->credentials);

        AuditLog::record('auth.login_failed', $event->user, null, ['email' => $email]);

        $this->notifyAdmins('failed', $email);
    }

    public function handleLockout(Lockout $event): void
    {
        $request = $event->request;
        $email = (string) ($request->input('email') ?? '');
        $user = $email !== '' ? User::where('email', $email)->first() : null;

        AuditLog::record('auth.lockout', $user, null, ['email' => $email]);

        $this->notifyAdmins('lockout', $email);
    }

    /**
     * The attempted email, and nothing else — the credentials array
     * also carries the attempted password, which must never be
     * read, logged, or stored anywhere.
     */
    protected function attemptedEmail(array $credentials): string
    {
        return (string) ($credentials['email'] ?? '');
    }

    protected function notifyAdmins(string $type, string $email): void
    {
        $recipients = $this->alertRecipients();
        if ($recipients->isEmpty()) {
            return;
        }

        Notification::send(
            $recipients,
            new FailedLoginNotification($type, $email, (string) (request()?->ip() ?? ''))
        );
    }

    /**
     * Alert recipients: Admin (admin + super_admin) + IT logins
     * with an email, active accounts only — the same rule as
     * CheckDeviceOffline::alertRecipients() (roles on either the
     * login or its linked employee record; active when there is no
     * linked employee record or that record is active). HR is NOT
     * included: a login attack is an Admin/IT matter.
     */
    protected function alertRecipients(): \Illuminate\Support\Collection
    {
        $roles = ['admin', 'super_admin', 'it'];

        return User::query()
            ->whereNotNull('email')
            ->where('email', '<>', '')
            ->where(function ($q) use ($roles) {
                $q->whereIn('role', $roles)
                    ->orWhereHas('employee', fn ($e) => $e->whereIn('role', $roles));
            })
            ->where(function ($q) {
                $q->whereDoesntHave('employee')
                    ->orWhereHas('employee', fn ($e) => $e->where('is_active', true));
            })
            ->with('employee')
            ->get();
    }
}
