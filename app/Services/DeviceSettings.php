<?php

namespace App\Services;

/**
 * Device Settings (2026-12-04): Device Offline Alert ke global defaults rakhti hai.
 * Local JSON file mein save hoti hai (storage/app/device-settings.json, sirf local,
 * gitignored) — EmailSettings jaisa hi tareeqa hai. Har device ki apni setting devices
 * table mein hoti hai (offline_threshold_minutes / offline_alerts_enabled) aur woh global
 * se oopar hoti hai.
 *
 * - offline_threshold_minutes (default 15): kitne minute tak rabta (last_seen_at) na aaye
 *   to device OFFLINE mana jata hai.
 * - offline_alerts_enabled (default true): offline alert ka master on/off. Device ka apna
 *   switch bhi on hona zaroori hai.
 * - offline_alert_include_hr (default false): device offline ho to HR ko bhi bataya jaye
 *   (Admin + IT ko hamesha alert milta hai).
 * (all() saved file ko defaults ke oopar rakhta hai; save() sirf whitelist keys likhta hai.)
 */
class DeviceSettings
{
    /** Woh keys jo settings save mein ho sakti hain (whitelist — is se bahar ki key save nahi hoti). */
    public const FIELDS = [
        'offline_threshold_minutes',
        'offline_alerts_enabled',
        'offline_alert_include_hr',
    ];

    /** Request ke andar ka cache — file aik request/command run mein sirf ek dafa parhi jati hai. */
    protected static ?array $cache = null;

    /**
     * Settings file ka rasta batata hai: storage/app/device-settings.json (local JSON
     * file, gitignored). all() aur save() is ko bulate hain.
     */
    public static function path(): string
    {
        return storage_path('app/device-settings.json');
    }

    /**
     * Device offline alert ke global defaults batata hai: threshold 15 minute, alerts ON,
     * HR ko include nahi karna. all() is ko saved file ke neeche base ke tor par bulata hai.
     */
    public static function defaults(): array
    {
        return [
            'offline_threshold_minutes' => 15,
            'offline_alerts_enabled' => true,
            'offline_alert_include_hr' => false,
        ];
    }

    /** Saari settings batata hai — saved file ki har key default se oopar hoti hai. */
    public static function all(): array
    {
        if (static::$cache !== null) {
            return static::$cache;
        }

        $stored = [];
        if (is_file(static::path())) {
            $decoded = json_decode((string) file_get_contents(static::path()), true);
            if (is_array($decoded)) {
                $stored = $decoded;
            }
        }

        static::$cache = array_merge(static::defaults(), array_intersect_key($stored, array_flip(static::FIELDS)));

        return static::$cache;
    }

    /** Request wala cache bhool jata hai (save ke baad aur tests mein istemal hota hai). */
    public static function forgetCache(): void
    {
        static::$cache = null;
    }

    /** Settings save karta hai (sirf whitelist keys); atomic + locked write — temp file (LOCK_EX) phir rename, taake aadhi-likhi JSON file kabhi na bane; threshold 1 se 1440 minute ke darmiyan rakha jata hai. */
    public static function save(array $data): void
    {
        $clean = array_intersect_key($data, array_flip(static::FIELDS));
        $clean['offline_threshold_minutes'] = max(1, min(1440, (int) ($clean['offline_threshold_minutes'] ?? 15)));
        $clean['offline_alerts_enabled'] = (bool) ($clean['offline_alerts_enabled'] ?? true);
        $clean['offline_alert_include_hr'] = (bool) ($clean['offline_alert_include_hr'] ?? false);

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

    /** Global offline threshold, minute mein (default 15). */
    public static function threshold(): int
    {
        return (int) (static::all()['offline_threshold_minutes'] ?? 15);
    }

    /** Offline alert ka global on/off (default true). */
    public static function alertsEnabled(): bool
    {
        return (bool) (static::all()['offline_alerts_enabled'] ?? true);
    }

    /** Offline alert par HR ko bhi bataya jaye ya nahi (default false — sirf Admin + IT). */
    public static function includeHr(): bool
    {
        return (bool) (static::all()['offline_alert_include_hr'] ?? false);
    }
}
