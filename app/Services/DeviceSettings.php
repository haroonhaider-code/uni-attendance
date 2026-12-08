<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Device Settings (2026-12-04): global defaults for the Device
 * Offline Alert, stored in a local JSON file (same pattern as
 * EmailSettings - storage/app/device-settings.json, local only,
 * gitignored). Per-device overrides live on the devices table
 * (offline_threshold_minutes / offline_alerts_enabled) and win over
 * these globals.
 *
 * - offline_threshold_minutes (default 15): minutes without contact
 *   (last_seen_at) before a device counts as OFFLINE.
 * - offline_alerts_enabled (default true): master on/off for the
 *   offline alert. A per-device switch must also be on.
 * - offline_alert_include_hr (default false): also notify HR when a
 *   device goes offline (Admin + IT always get the alert).
 * - adms_server_ip (default null): the LAN IP the K40 Pro must be
 *   pointed at (Menu → Comm → Cloud Server Setting) - the address
 *   of THIS server on the campus LAN, e.g. 192.168.1.10. Null until
 *   the admin fills it in; shown on the ingestion-status page.
 * - adms_server_port (default 8000): the port the device pushes to
 *   - the port this app's web server listens on (8000 for
 *   `php artisan serve`, 80/443 behind a web server).
 * - adms_punch_window_minutes (default 15): a pushed punch is
 *   accepted only within this many minutes of the server time
 *   (locked design - no hard-coded clock offset). Widen it for a
 *   store-and-forward catch-up after an outage; the default stays 15.
 */
class DeviceSettings
{
    /** Keys a settings save may contain (whitelist). */
    public const FIELDS = [
        'offline_threshold_minutes',
        'offline_alerts_enabled',
        'offline_alert_include_hr',
        // ADMS (2026-12-06): server address the device is pointed at
        // + the punch-time window. No secrets here - the per-device
        // comm key lives hashed on the devices table, not in this file.
        'adms_server_ip',
        'adms_server_port',
        'adms_punch_window_minutes',
    ];

    /** In-request cache - the file is read once per request/command run. */
    protected static ?array $cache = null;

    /** Cross-request cache key for the stable settings (1 hour). */
    public const CACHE_KEY = 'device-settings:all';

    /** Cross-request cache lifetime in seconds (1 hour). */
    public const CACHE_TTL_SECONDS = 3600;

    public static function path(): string
    {
        return storage_path('app/device-settings.json');
    }

    public static function defaults(): array
    {
        return [
            'offline_threshold_minutes' => 15,
            'offline_alerts_enabled' => true,
            'offline_alert_include_hr' => false,
            'adms_server_ip' => null,
            'adms_server_port' => 8000,
            'adms_punch_window_minutes' => 15,
        ];
    }

    /**
     * Stored file wins over defaults, per key.
     *
     * Security audit Q10 (2026-12-08): settings stable hain, is liye
     * file har request par dobara NAHI parhi jati - pehle in-request
     * cache, phir 1 ghante ki cross-request cache. Yeh cache sirf
     * settings ke liye hai, kisi user ke gate/permission result ke
     * liye NAHI. Save par forgetCache() dono cache clear karta hai.
     */
    public static function all(): array
    {
        if (static::$cache !== null) {
            return static::$cache;
        }

        try {
            static::$cache = Cache::remember(static::CACHE_KEY, static::CACHE_TTL_SECONDS, fn () => static::readAll());
        } catch (\Throwable) {
            // Cache store kharab ho ya cache table abhi migrate na
            // hui ho to file se seedha parho - settings page kabhi
            // cache ki wajah se 500 NAHI deti.
            static::$cache = static::readAll();
        }

        return static::$cache;
    }

    /** File se settings parho (defaults ke saath merge) - cache ke baghair. */
    protected static function readAll(): array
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

    /** Forget the in-request cache (used after save, and by tests). */
    public static function forgetCache(): void
    {
        static::$cache = null;
        try {
            Cache::forget(static::CACHE_KEY);
        } catch (\Throwable) {
            // Cache store down ho to bhi in-request cache clear hai -
            // agla all() dobara try karega, purani value NAHI dega.
        }
    }

    /** Save settings (whitelisted keys only). Atomic + locked write - temp file + LOCK_EX + rename, so a concurrent save or a crash mid-write can never leave a half-written JSON file behind. */
    public static function save(array $data): void
    {
        $clean = array_intersect_key($data, array_flip(static::FIELDS));
        $clean['offline_threshold_minutes'] = max(1, min(1440, (int) ($clean['offline_threshold_minutes'] ?? 15)));
        $clean['offline_alerts_enabled'] = (bool) ($clean['offline_alerts_enabled'] ?? true);
        $clean['offline_alert_include_hr'] = (bool) ($clean['offline_alert_include_hr'] ?? false);
        // ADMS: IP khaali ho sakti hai (abhi set nahi hui) - ghalat
        // IP save nahi hoti, null ho jati hai. Port/window range
        // mein clamp hote hain, taake ghalat value se ingestion
        // band na ho.
        $ip = trim((string) ($clean['adms_server_ip'] ?? ''));
        $clean['adms_server_ip'] = $ip === '' ? null : (filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : null);
        $clean['adms_server_port'] = max(1, min(65535, (int) ($clean['adms_server_port'] ?? 8000)));
        $clean['adms_punch_window_minutes'] = max(1, min(1440, (int) ($clean['adms_punch_window_minutes'] ?? 15)));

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

        static::forgetCache();
    }

    /** Global offline threshold in minutes (default 15). */
    public static function threshold(): int
    {
        return (int) (static::all()['offline_threshold_minutes'] ?? 15);
    }

    /** Global on/off for the offline alert (default true). */
    public static function alertsEnabled(): bool
    {
        return (bool) (static::all()['offline_alerts_enabled'] ?? true);
    }

    /** Also notify HR on offline alerts (default false - Admin + IT only). */
    public static function includeHr(): bool
    {
        return (bool) (static::all()['offline_alert_include_hr'] ?? false);
    }

    /** ADMS server LAN IP the device must be pointed at (null = not set yet). */
    public static function admsServerIp(): ?string
    {
        $ip = static::all()['adms_server_ip'] ?? null;

        return $ip !== null && $ip !== '' ? (string) $ip : null;
    }

    /** ADMS server port the device pushes to (default 8000). */
    public static function admsServerPort(): int
    {
        return (int) (static::all()['adms_server_port'] ?? 8000);
    }

    /** Punch window in minutes (default 15) - see AdmsIngestionService. */
    public static function punchWindowMinutes(): int
    {
        return (int) (static::all()['adms_punch_window_minutes'] ?? 15);
    }

    /**
     * The exact URL to enter on the device (Menu → Comm → Cloud
     * Server Setting): http://IP:PORT - null until the admin sets
     * the server IP in Device Settings. The /iclock/cdata path is
     * fixed in the device firmware and is NOT part of the setting.
     */
    public static function admsServerUrl(): ?string
    {
        $ip = static::admsServerIp();

        return $ip === null ? null : 'http://' . $ip . ':' . static::admsServerPort();
    }
}
