<?php

namespace App\Services;

use App\Mail\AlertMail;
use App\Models\AuditLog;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * AlertMailer (2026-12-04): alerts ki email bhejne ki EK hi jagah hai.
 * Har alert (aaj device offline; baad mein leave faisle, backup failures, ...) seedha
 * Mail bulane ke bajaye AlertMailer::send() bulata hai, taake email se mutalliq
 * imaandari wale rules ek hi jagah rahen (EmailSettings se judi hai):
 *
 * - Har alert type ka apna email toggle (Email Settings): off ho to email ki koshish hi
 *   nahi hoti — 'disabled' milta hai.
 * - Email bhejna aaj OFF hai (MAIL_MAILER=log, SMTP abhi set nahi — Haroon ne SMTP baad
 *   ke liye rakha hai): email bheji NAHI jati aur bhejne ka JHOOT bhi nahi bola jata.
 *   Koshish log + audit log mein 'alert.email_pending' ke tor par darj hoti hai, aur
 *   bulane wala phir bhi in-app notification dikhata hai — 'smtp_off' milta hai.
 * - Jab SMTP live hoga to asal email sender attendance.cfd@nu.edu.pk se jayegi — 'sent'
 *   milta hai.
 * - Mail fail ho bhi jaye to exception nahi phenkta: log + audit log mein darj karke
 *   'failed' milta hai, taake kharab SMTP setting alert uthane wale command/controller
 *   ko kabhi na mare.
 *
 * Wapas milne wali values: 'sent' | 'disabled' | 'smtp_off' |
 * 'no_recipients' | 'failed'. Bulane wala is value ko notification data mein save karta
 * hai, taake user ko saaf nazar aaye ke email ka kya bana — kabhi khamoshi se "sent"
 * nahi.
 *
 */
class AlertMailer
{
    /**
     * Ek alert email bhejta hai (ya uski koshish log/audit karta hai). Har alert type
     * (device offline, ...) is ko bulata hai; poora rule class docblock mein hai — opt-out
     * filter, per-type toggle, SMTP OFF par 'smtp_off', fail par 'failed'.
     * Wapas karta hai: 'sent' | 'disabled' | 'smtp_off' | 'no_recipients' | 'failed'.
     */
    public static function send(string $type, array $recipients, string $subject, array $lines, ?string $actionUrl = null, ?string $actionLabel = null): string
    {
        // Har user ki email_notifications pasand (default false) ka ehtram hota hai — jis
        // user ne opt-out kiya ho use kabhi alert email nahi jati.
        // Seedhi string email ka koi user record nahi hota, is liye woh guzar jati hai
        // (bulane wale ne use khaas tor par chuna hai).
        // Pehle opted-out users ko filter kiya jata hai, phir emails ko valid, unique aur
        // sort karke list banayi jati hai.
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

    /** Email status ka insani lafzon mein matlab, notification messages ke liye. */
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
