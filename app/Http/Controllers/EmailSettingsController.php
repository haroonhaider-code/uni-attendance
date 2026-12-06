<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\EmailSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Email Settings (Haroon, 2026-12-04): the email OPTION exists now,
 * live sending comes later.
 *
 * - Admin-only page (gate `manage-email-settings`).
 * - Shows the honest status: sending is OFF while MAIL_MAILER=log.
 * - update() saves PLANNED SMTP settings only (no password field
 *   exists anywhere — the SMTP password goes in the server .env
 *   later, by Haroon). Saving changes nothing live.
 * - test() NEVER sends an email: it refuses with a clear message
 *   and audit-logs the attempt, so a "sent" email is never faked.
 * - In-app (database) notifications are untouched by this page.
 */
class EmailSettingsController extends Controller
{
    public function index(): View
    {
        Gate::authorize('manage-email-settings');

        return view('email-settings.index', [
            'sendingEnabled' => EmailSettings::isSendingEnabled(),
            'mailer' => config('mail.default', 'log'),
            'live' => [
                'host' => config('mail.mailers.smtp.host'),
                'port' => config('mail.mailers.smtp.port'),
                'encryption' => config('mail.mailers.smtp.encryption'),
                'username' => config('mail.mailers.smtp.username'),
                'from_address' => config('mail.from.address'),
                'from_name' => config('mail.from.name'),
            ],
            'planned' => EmailSettings::all(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('manage-email-settings');

        $validated = $request->validate([
            // F67: planned SMTP fields ab optional hain — pehle alert toggle badalne ke liye bhi SMTP host/port bharna parta tha, warna validation fail hoti thi. Sender email locked hai, woh hamesha hota hai.
            'mail_host' => ['nullable', 'string', 'max:255'],
            'mail_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'mail_username' => ['nullable', 'string', 'max:255'],
            'mail_encryption' => ['nullable', 'in:tls,ssl'],
            'mail_from_address' => ['required', 'email', 'max:255'],
            'mail_from_name' => ['nullable', 'string', 'max:255'],
            // Alert emails (2026-12-04): per-alert-type on/off toggles
            // for AlertMailer. These only take effect once SMTP is
            // actually enabled — while sending is OFF the email is
            // logged as pending, never faked as sent.
            'email_alerts_enabled' => ['nullable', 'boolean'],
            'email_alerts_device_offline' => ['nullable', 'boolean'],
            'email_alerts_missed_checkin' => ['nullable', 'boolean'],
            'email_alerts_missed_checkout' => ['nullable', 'boolean'],
        ]);

        // Checkboxes do not submit when unchecked — the form sends a
        // hidden 0, but boolean() is the safe read either way.
        $validated['email_alerts_enabled'] = $request->boolean('email_alerts_enabled');
        $validated['email_alerts_device_offline'] = $request->boolean('email_alerts_device_offline');
        $validated['email_alerts_missed_checkin'] = $request->boolean('email_alerts_missed_checkin');
        $validated['email_alerts_missed_checkout'] = $request->boolean('email_alerts_missed_checkout');

        // Round 6 P2: the sender is locked to Haroon's address — the
        // form field is read-only, and a tampered POST is forced back
        // here too, so the saved sender can never drift.
        $validated['mail_from_address'] = EmailSettings::SENDER_EMAIL;

        $old = EmailSettings::all();
        EmailSettings::save($validated);

        AuditLog::record('email-settings.updated', $request->user(), $old, EmailSettings::all());

        return back()->with('success', 'Planned email settings saved. Email sending is still OFF — SMTP will be enabled later.');
    }

    /**
     * "Send test email" — Master Report 8 P1-14: refuse ONLY while
     * sending is actually OFF. When sending is ON (a real mailer —
     * see EmailSettings::isSendingEnabled()), send a REAL test
     * email to the admin who clicked it (their own login email),
     * from the locked sender, and audit the outcome. Never fake
     * a send, never claim success when nothing left the server.
     */
    public function test(Request $request): RedirectResponse
    {
        Gate::authorize('manage-email-settings');

        if (! EmailSettings::isSendingEnabled()) {
            AuditLog::record('email.test_blocked', $request->user(), null, ['mailer' => config('mail.default', 'log')]);

            return back()->withErrors([
                'email_test' => 'Email sending is not enabled yet — SMTP will be configured later. No email was sent.',
            ]);
        }

        $admin = $request->user();
        try {
            \Illuminate\Support\Facades\Mail::to($admin->email)->send(new \App\Mail\AlertMail(
                'Test email — Biometric Attendance',
                [
                    'This is a test email from the Biometric Attendance system (FAST NUCES CFD).',
                    'If you received this, SMTP sending works. Sender: '.\App\Services\EmailSettings::SENDER_EMAIL.'.',
                ],
                null,
                null
            ));
        } catch (\Throwable $e) {
            AuditLog::record('email.test_failed', $admin, null, ['mailer' => config('mail.default', 'log'), 'error' => $e->getMessage()]);

            return back()->withErrors([
                'email_test' => 'Test email could not be sent: '.$e->getMessage(),
            ]);
        }

        AuditLog::record('email.test_sent', $admin, null, ['mailer' => config('mail.default', 'log'), 'to' => $admin->email]);

        return back()->with('success', 'Test email sent to '.$admin->email.'.');
    }
}
