<?php

namespace App\Services;

/**
 * Email sending option (Haroon, 2026-12-04): OPTION abhi hai, asal (live) bhejna BAAD mein aayega.
 * Yeh file AlertMailer ke liye hai — wohi is se poochta hai ke email ja sakti hai ya nahi.
 *
 * - Bhejna OFF hai: MAIL_MAILER=log, system se koi email bahar nahi jati.
 * - Email Settings page sirf PLANNED SMTP settings save karta hai (host, port, username,
 *   sender name/email, encryption) — local JSON file mein (storage/app/email-settings.json,
 *   sirf local, gitignored).
 * - Is class mein, page par, ya app mein kahin bhi password field JAAN-BOOJH kar NAHI hai:
 *   SMTP password Haroon baad mein server ki .env mein khud dalega, app use kabhi store
 *   nahi karti — is liye password leak hone ka rasta hi nahi banta.
 * - Sender email (Haroon, 2026-12-04): attendance.cfd@nu.edu.pk.
 * - isSendingEnabled() aik hi imaandari wala check hai: sirf asal mailer (smtp, ses, ...) ka
 *   matlab hai ke bhejna waqai ON hai — 'log' aur 'array' dono OFF gine jate hain, kabhi
 *   fake "sent" nahi bola jata.
 */
class EmailSettings
{
    /** Sender address jo Haroon ne chuna (2026-12-04). */
    public const SENDER_EMAIL = 'attendance.cfd@nu.edu.pk';

    /** Woh keys jo planned-settings save mein ho sakti hain (whitelist — is se bahar ki key save nahi hoti). */
    public const FIELDS = [
        'mail_host',
        'mail_port',
        'mail_username',
        'mail_encryption',
        'mail_from_address',
        'mail_from_name',
        // Alert emails (2026-12-04): AlertMailer ke liye har alert type ka on/off toggle.
        // 'email_alerts_enabled' master switch hai; har 'email_alerts_<type>' key aik type ko
        // chalati/band karti hai.
        // Naya alert type ALERT_TYPES mein register karna LAZMI hai — register na ho to kabhi
        // email nahi jati (fail closed — typing ki ghalti se kabhi khamoshi se mail on nahi
        // hota).
        'email_alerts_enabled',
        'email_alerts_device_offline',
    ];

    /**
     * Woh alert types jo email bhej sakti hain, apne Email Settings label ke saath.
     * Koi naya alert type AlertMailer::send() bulane se pehle yahan aik row (aur oopar
     * FIELDS mein key) shaamil kare.
     */
    public const ALERT_TYPES = [
        'device_offline' => 'Device offline alert',
    ];

    /**
     * Planned SMTP settings file ka rasta batata hai: storage/app/email-settings.json
     * (local JSON file, gitignored). all() aur save() is ko bulate hain.
     */
    public static function path(): string
    {
        return storage_path('app/email-settings.json');
    }

    /** Default values: live config ki values, sender default Haroon ka address. */
    public static function defaults(): array
    {
        return [
            'mail_host' => config('mail.mailers.smtp.host', '127.0.0.1'),
            'mail_port' => (int) config('mail.mailers.smtp.port', 2525),
            'mail_username' => config('mail.mailers.smtp.username'),
            'mail_encryption' => config('mail.mailers.smtp.encryption'),
            'mail_from_address' => config('mail.from.address', self::SENDER_EMAIL),
            'mail_from_name' => config('mail.from.name', config('app.name')),
            // Alert emails har type ke liye default ON hain — lekin in ka asar sirf tab hota
            // hai jab SMTP waqai on ho (isSendingEnabled() + AlertMailer dekhen); jab tak
            // bhejna OFF hai, email pending ke tor par log hoti hai, "sent" ka jhoot nahi
            // bola jata.
            'email_alerts_enabled' => true,
            'email_alerts_device_offline' => true,
        ];
    }

    /** Planned settings batata hai — saved file ki har key default se oopar hoti hai. */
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

    /** Planned settings save karta hai (sirf whitelist keys, kabhi password nahi).
     * Atomic + locked write — pehle temp file mein likha jata hai (LOCK_EX), phir rename
     * hota hai, taake ek saath do saves ya beech mein crash hone par bhi aadhi-likhi JSON
     * file kabhi na bane. */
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

    /** Sirf tab true jab live mailer waqai bhejta ho (asal mailer) — 'log'/'array' par false. */
    public static function isSendingEnabled(): bool
    {
        // Sirf ASAL mailer live mana jata hai. Purani check ('log' ke ilawa sab) 'array'
        // mailer ko bhi live manti thi — 'array' kuch deliver nahi karta, message sirf test
        // ke liye memory mein rakhta hai, is liye use live manna us mail par "sent" ka jhoot
        // hota jo kahin gayi hi nahi.
        // 'log' aur 'array' dono OFF hain; 'smtp' (aur doosre asal mailers) ON hain.
        // Failover / roundrobin mailer ko uske ANDAR wale mailers se hal karo — agar failover
        // chain ka pehla mailer 'log' ho lekin doosra 'smtp' ho to bhejna waqai ho sakta hai
        // (aur sirf 'log'/'array' wali chain kabhi nahi bhej sakti).
        // Faisla default mailer ki apni config se hota hai, sirf naam se nahi.
        // Neeche code mein asal mailers ki list yeh hai: smtp, ses, sendmail, mailgun,
        // postmark, resend.
        // (Koi mailer is list mein na ho to woh OFF mana jata hai.)
        $default = config('mail.default', 'log');
        if (in_array($default, ['failover', 'roundrobin'], true)) {
            $underlying = (array) (config("mail.mailers.{$default}.mailers") ?? []);
            foreach ($underlying as $mailer) {
                if (in_array($mailer, ['smtp', 'ses', 'sendmail', 'mailgun', 'postmark', 'resend'], true)) {
                    return true;
                }
            }

            return false;
        }

        return in_array($default, ['smtp', 'ses', 'sendmail', 'mailgun', 'postmark', 'resend'], true);
    }

    /**
     * Kya is alert type ki email ja sakti hai? Master switch AUR per-type switch, dono on
     * hone chahiyen. Register na hui type par false milta hai — typing ki ghalti se kabhi
     * khamoshi se mail on nahi hoti.
     * Yeh sirf toggle ka jawab hai; AlertMailer asal send se pehle isSendingEnabled() bhi
     * check karta hai.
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
