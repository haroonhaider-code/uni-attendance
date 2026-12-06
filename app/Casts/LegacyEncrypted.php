<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

/**
 * Encrypted cast that reads OLD PLAINTEXT values without crashing
 * (2026-12-05).
 *
 * Laravel's built-in 'encrypted' cast throws DecryptException on
 * any value that is not a valid encrypted payload — so switching a
 * column to it would break every row written before the switch
 * (Haroon's laptop SQLite already holds plaintext date_of_birth
 * and leave reason values). This cast instead:
 * - GET: tries to decrypt; when the value is not a valid payload
 *   (legacy plaintext) it returns the value AS-IS. No crash, no
 *   data loss. The next SAVE of that row re-encrypts it.
 * - SET: always encrypts (Crypt::encryptString, APP_KEY, AES-256).
 *   An encrypt failure throws loudly — a failed encrypt must
 *   never silently store a plaintext value that the app believes
 *   is encrypted.
 *
 * The data migration 2026_12_05_000001 encrypts all existing
 * plaintext values in place, so the fallback is a safety net for
 * rows the migration missed (or a database restored from an old
 * plaintext backup) — not the normal path.
 *
 * Static helpers are shared with Employee::dateOfBirth(), which
 * cannot use this cast directly: the Attribute mutator takes
 * precedence over $casts, so the mutator calls decryptOrOriginal()
 * / encryptValue() itself.
 */
class LegacyEncrypted implements CastsAttributes
{
    public function get($model, string $key, mixed $value, array $attributes): mixed
    {
        return self::decryptOrOriginal($value, $model, $key);
    }

    public function set($model, string $key, mixed $value, array $attributes): mixed
    {
        return self::encryptValue($value);
    }

    /**
     * Decrypt when possible, return the original value when it is
     * legacy plaintext (or null / not a string). Never throws on
     * read — a read path must not take down the page.
     *
     * Security fix (Haroon, 2026-12-06 — D6): pehle HAR failure
     * chupke original return karta tha — kharab APP_KEY (rotation
     * ke baad APP_PREVIOUS_KEYS bhool gaye) ya corrupt row ka pata
     * hi nahi chalta tha, aur aage Carbon::parse(ciphertext) se
     * page 500 hota tha. Ab farq kiya jata hai:
     * - legacy plaintext (encrypted payload ki shakal hi nahi) —
     *   waise hi as-is, khamoshi se (purani rows ka normal path);
     * - payload ki shakal hai lekin decrypt nahi hota — Log::error
     *   (LOUD: model + column + preview ke saath), phir bhi
     *   original return taake page na gire. Log dekh kar key
     *   rotation ya corrupt row theek ki ja sakti hai.
     */
    public static function decryptOrOriginal(mixed $value, mixed $model = null, ?string $key = null): mixed
    {
        if ($value === null || ! is_string($value) || $value === '') {
            return $value;
        }
        try {
            return Crypt::decryptString($value);
        } catch (\Throwable $e) {
            if (self::isPayloadShape($value)) {
                Log::error('LegacyEncrypted: stored value looks like an encrypted payload but decryption FAILED — APP_KEY may have rotated without APP_PREVIOUS_KEYS, or the row is corrupt. The raw value was returned as-is; fix the key (see DEPLOY.md §4) or re-save the row.', [
                    'model' => is_object($model) ? $model::class : $model,
                    'key' => $key,
                    'value_preview' => substr($value, 0, 24).'...',
                    'error' => $e->getMessage(),
                ]);
            }

            return $value;
        }
    }

    /**
     * Kya yeh value Laravel encrypted payload ki shakal rakhti hai
     * (base64 JSON jis mein iv + value hon)? Sirf shakal check —
     * decrypt nahi karta.
     */
    public static function isPayloadShape(mixed $value): bool
    {
        if (! is_string($value) || $value === '') {
            return false;
        }
        $decoded = base64_decode($value, true);
        if ($decoded === false) {
            return false;
        }
        $payload = json_decode($decoded, true);

        return is_array($payload)
            && isset($payload['iv'], $payload['value'])
            && is_string($payload['iv'])
            && is_string($payload['value']);
    }

    /** True when the value is a valid encrypted payload (already encrypted). */
    public static function isEncrypted(mixed $value): bool
    {
        if ($value === null || ! is_string($value) || $value === '') {
            return false;
        }
        try {
            Crypt::decryptString($value);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /** Encrypt a value (null stays null). Throws when encryption fails. */
    public static function encryptValue(mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        return Crypt::encryptString((string) $value);
    }
}
