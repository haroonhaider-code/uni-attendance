<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Support\Facades\Crypt;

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
        return self::decryptOrOriginal($value);
    }

    public function set($model, string $key, mixed $value, array $attributes): mixed
    {
        return self::encryptValue($value);
    }

    /**
     * Decrypt when possible, return the original value when it is
     * legacy plaintext (or null / not a string). Never throws on
     * read — a read path must not take down the page.
     */
    public static function decryptOrOriginal(mixed $value): mixed
    {
        if ($value === null || ! is_string($value) || $value === '') {
            return $value;
        }
        try {
            return Crypt::decryptString($value);
        } catch (\Throwable) {
            return $value;
        }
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
