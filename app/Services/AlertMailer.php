<?php

namespace App\Services;

use App\Mail\AlertMail;
use App\Models\AuditLog;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * AlertMailer (2026-12-04): the ONE place any alert type sends an
 * email. Every other alert (device offline today; leave decisions,
 * backup failures, ... later) calls AlertMailer::send() instead of
 * calling Mail directly, so the honest-SMTP rules live in one place:
 *
 * - Per-alert-type email toggle (Email Settings): off means no email
 *   is attempted at all — returns 'disabled'.
 * - Email sending is OFF today (MAIL_MAILER=log, SMTP not yet
 *   configured — Haroon deferred SMTP): the email is NOT sent and
 *   NOT faked. The attempt is logged + audit-logged as
 *   'alert.email_pending' and the caller still shows the in-app
 *   notification — returns 'smtp_off'.
 * - When SMTP is live, the real email goes out from the sender
 *   attendance.cfd@nu.edu.pk (EmailSettings) — returns 'sent'.
 * - A mail failure never throws: it is logged + audit-logged and
 *   returns 'failed', so a broken SMTP config can never kill the
 *   command or controller that raised the alert.
 *
 * Returns one of: 'sent' | 'disabled' | 'smtp_off' |
 * 'no_recipients' | 'failed'. Callers store the return in the
 * notification data so the user can see exactly what happened to
 * the email — never a silent "sent".
 */
class AlertMailer
{
    public static function send(string $type, array $recipients, string $subject, array $lines, ?string $actionUrl = null, ?string $actionLabel = null): string
    {
        // Master Report 8 P2: the per-user email_notifications
        // opt-in (users.email_notifications, default false) is
        // respected for every recipient that IS a user record — an
        // opted-out user never gets an alert email. Plain string
        // addresses carry no user record to check, so they pass
        // through (the caller chose them explicitly).
        $emails = collect($recipients)
            ->filter(fn ($r) => ! $r instanceof \App\Models\User || (bool) ($r->email_notifications ?? false))
            ->map(fn ($r) => is_string($r) ? $r : ($r->email ?? null))
            ->filter(fn ($e) => is_string($e) && filter_var($e, FILTER_VALIDATE_EMAIL) !== false)
            ->unique()
            ->sort()
            ->values()
            ->all();

        if ($emails === []) {
            Log::warning('Alert email not sent — no recipients', ['type' => $type, 'subject' => $subject]);

            return 'no_recipients';
        }

        if (! EmailSettings::alertEmailEnabled($type)) {
            Log::info('Alert email skipped — email is off for this alert type', ['type' => $type, 'subject' => $subject]);

            return 'disabled';
        }

        if (! EmailSettings::isSendingEnabled()) {
            Log::warning('Alert email pending — SMTP not configured', [
                'type' => $type,
                'subject' => $subject,
                'recipients' => $emails,
                'note' => 'Email sending is OFF (MAIL_MAILER=log). The in-app notification was still shown; this email will only go out once SMTP is enabled.',
            ]);
            AuditLog::record('alert.email_pending', null, null, [
                'type' => $type,
                'subject' => $subject,
                'recipients' => $emails,
                'reason' => 'SMTP not configured yet — email sending is OFF.',
            ]);

            return 'smtp_off';
        }

        try {
            Mail::to($emails)->send(new AlertMail($subject, $lines, $actionUrl, $actionLabel));
        } catch (\Throwable $e) {
            Log::error('Alert email failed to send', ['type' => $type, 'subject' => $subject, 'error' => $e->getMessage()]);
            AuditLog::record('alert.email_failed', null, null, [
                'type' => $type,
                'subject' => $subject,
                'recipients' => $emails,
                'error' => $e->getMessage(),
            ]);

            return 'failed';
        }

        AuditLog::record('alert.email_sent', null, null, [
            'type' => $type,
            'subject' => $subject,
            'recipients' => $emails,
        ]);

        return 'sent';
    }

    /** Human text for an email status, for notification messages. */
    public static function statusText(string $status): string
    {
        return [
            'sent' => 'email sent',
            'disabled' => 'email off for this alert type',
            'smtp_off' => 'email pending — SMTP is not configured yet',
            'no_recipients' => 'no email recipients found',
            'failed' => 'email failed to send — see the logs',
        ][$status] ?? $status;
    }
}
