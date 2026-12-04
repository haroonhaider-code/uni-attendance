<?php

namespace App\Services;

/**
 * Email sending option (Haroon, 2026-12-04): the OPTION exists now,
 * live sending comes LATER.
 *
 * - Sending is OFF: MAIL_MAILER=log, no email leaves the system.
 * - The Email Settings page saves PLANNED SMTP settings only (host,
 *   port, username, sender name/email, encryption) into a local JSON
 *   file (storage/app/email-settings.json — local only, gitignored).
 * - There is deliberately NO password field anywhere in this class,
 *   the page, or the app: the SMTP password is entered in the server
 *   .env by Haroon later, never stored by the app.
 * - Sender email (Haroon, 2026-12-04): attendance.cfd@nu.edu.pk.
 * - isSendingEnabled() is the single honest check: anything other
 *   than the `log` mailer means real sending is on.
 */
class EmailSettings
{
    /** Sender address Haroon chose (2026-12-04). */
    public const SENDER_EMAIL = 'attendance.cfd@nu.edu.pk';

    /** Keys a planned-settings save may contain (whitelist). */
    public const FIELDS = [
        'mail_host',
        'mail_port',
        'mail_username',
        'mail_encryption',
        'mail_from_address',
        'mail_from_name',
        // Alert emails (2026-12-04): per-alert-type on/off toggles for
        // AlertMailer. 'email_alerts_enabled' is the master switch;
        // each 'email_alerts_<type>' key switches one alert type.
        // New alert types MUST register in ALERT_TYPES below — an
        // unregistered type never sends (fail closed, never a typo
        // silently enabling mail).
        'email_alerts_enabled',
        'email_alerts_device_offline',
    ];

    /**
     * Alert types that may send email, with their Email Settings
     * label. Add a row here (and a FIELDS key above) before any new
     * alert type calls AlertMailer::send().
     */
    public const ALERT_TYPES = [
        'device_offline' => 'Device offline alert',
    ];

    public static function path(): string
    {
        return storage_path('app/email-settings.json');
    }

    /** Defaults: live config values, sender defaulting to Haroon's address. */
    public static function defaults(): array
    {
        return [
            'mail_host' => config('mail.mailers.smtp.host', '127.0.0.1'),
            'mail_port' => (int) config('mail.mailers.smtp.port', 2525),
            'mail_username' => config('mail.mailers.smtp.username'),
            'mail_encryption' => config('mail.mailers.smtp.encryption'),
            'mail_from_address' => config('mail.from.address', self::SENDER_EMAIL),
            'mail_from_name' => config('mail.from.name', config('app.name')),
            // Alert emails are ON by default per type — but they only
            // take effect once SMTP is actually enabled (see
            // isSendingEnabled() + AlertMailer); while sending is OFF
            // the email is logged as pending, never faked as sent.
            'email_alerts_enabled' => true,
            'email_alerts_device_offline' => true,
        ];
    }

    /** Planned settings: stored file wins over defaults, per key. */
    public static function all(): array
    {
        $stored = [];
        if (is_file(static::path())) {
            $decoded = json_decode((string) file_get_contents(static::path()), true);
            if (is_array($decoded)) {
                $stored = $decoded;
            }
        }

        return array_merge(static::defaults(), array_intersect_key($stored, array_flip(static::FIELDS)));
    }

    /** Save planned settings (whitelisted keys only, never a password).
     * Round 6 P2: atomic + locked write — temp file + LOCK_EX + rename,
     * so a concurrent save or a crash mid-write can never leave a
     * half-written JSON file behind. */
    public static function save(array $data): void
    {
        $clean = array_intersect_key($data, array_flip(static::FIELDS));
        $clean['mail_port'] = (int) ($clean['mail_port'] ?? 2525);
        $clean['email_alerts_enabled'] = (bool) ($clean['email_alerts_enabled'] ?? true);
        $clean['email_alerts_device_offline'] = (bool) ($clean['email_alerts_device_offline'] ?? true);

        $tmp = static::path().'.tmp.'.getmypid();
        try {
            file_put_contents(
                $tmp,
                json_encode($clean, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL,
                LOCK_EX
            );
            rename($tmp, static::path());
        } catch (\Throwable $e) {
            @unlink($tmp);
            throw $e;
        }
    }

    /** True only when the live mailer actually sends (anything but log). */
    public static function isSendingEnabled(): bool
    {
        return config('mail.default', 'log') !== 'log';
    }

    /**
     * May this alert type send an email? Master switch AND the
     * per-type switch must both be on. An unregistered type returns
     * false — a typo must never silently enable mail. This answers
     * only the toggle; AlertMailer also checks isSendingEnabled()
     * before any real send.
     */
    public static function alertEmailEnabled(string $type): bool
    {
        if (! array_key_exists($type, static::ALERT_TYPES)) {
            return false;
        }

        $all = static::all();

        return (bool) ($all['email_alerts_enabled'] ?? true)
            && (bool) ($all['email_alerts_'.$type] ?? true);
    }
}
