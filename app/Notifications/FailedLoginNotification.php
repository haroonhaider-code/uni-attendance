<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Failed-login / lockout alert (2026-12-05).
 *
 * In-app ONLY (database channel) — visible in the nav bell and on
 * the Notifications page, like the other security alerts. No
 * email is sent for login alerts: a brute-force probe must never
 * turn into an email flood to the admins (device alerts are the
 * ones that email, via AlertMailer — a different alert path).
 *
 * Sent by LoginSecurityListener: once per failed login attempt
 * ('failed') and once per lockout ('lockout', after 5 failed
 * attempts). Carries the ATTEMPTED email + the source IP only —
 * never a password, token, or the stored hash.
 */
class FailedLoginNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $type, // failed | lockout
        public string $email,
        public string $ip,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $when = now()->format('d M Y, h:i A');
        $message = $this->type === 'lockout'
            ? "Login LOCKED OUT for {$this->email} — 5 failed attempts from IP {$this->ip} ({$when}). Check the audit log (auth.lockout) — if this is not you, the account is already throttled."
            : "Failed login attempt for {$this->email} from IP {$this->ip} ({$when}). Check the audit log (auth.login_failed) if this repeats.";

        return [
            'type' => $this->type,
            'email' => $this->email,
            'ip' => $this->ip,
            'message' => $message,
        ];
    }

    public function toArray(object $notifiable): array
    {
        return $this->toDatabase($notifiable);
    }
}
