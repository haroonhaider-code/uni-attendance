<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Auto check-out global settings - ONE row, Admin only.
 *
 * DEFAULT IS OFF: no row at all (or is_enabled = false) means
 * auto check-out never runs, anywhere - the locked default.
 * Turning it ON here is only half the switch: each shift must ALSO
 * opt in (shifts.auto_checkout_enabled), so no shift is ever
 * auto-checked-out by surprise.
 *
 * - grace_minutes: global grace applied to a shift that does not
 *   set its own grace (shifts.auto_checkout_grace_minutes NULL).
 *   Default 0 - the check-out happens at the shift end time itself.
 *
 * READ-ONLY lookup: effective() never creates a row (a GET must
 * never write). singleton() is the only writer path, used by the
 * admin settings page.
 */
class AutoCheckoutSetting extends Model
{
    protected $fillable = [
        'singleton_key',
        'is_enabled',
        'grace_minutes',
    ];

    protected $casts = [
        'is_enabled' => 'boolean',
        'grace_minutes' => 'integer',
    ];

    /** Default grace (minutes after shift end) when nothing is configured. */
    public const DEFAULT_GRACE_MINUTES = 0;

    /**
     * In-request cache - effective() har call par query NAHI chalata
     * (DeviceSettings jaisa pattern). Yeh sirf is request ki cache
     * hai, doosri request ke liye NAHI; row save/delete par
     * forgetCache() chalti hai.
     */
    protected static ?array $effectiveCache = null;

    /** Forget the in-request cache (used on save/delete, and by tests). */
    public static function forgetCache(): void
    {
        static::$effectiveCache = null;
    }

    /** Clear the cache whenever the single row is written or removed. */
    protected static function booted(): void
    {
        static::saved(fn () => static::forgetCache());
        static::deleted(fn () => static::forgetCache());
    }

    /** Effective global settings: stored row wins, missing row = OFF defaults. */
    public static function effective(): array
    {
        if (static::$effectiveCache !== null) {
            return static::$effectiveCache;
        }

        $row = static::query()->first();

        static::$effectiveCache = [
            'is_enabled' => (bool) ($row?->is_enabled ?? false),
            'grace_minutes' => (int) ($row?->grace_minutes ?? static::DEFAULT_GRACE_MINUTES),
        ];

        return static::$effectiveCache;
    }

    /** Is auto check-out switched ON globally? Missing row = OFF. */
    public static function isEnabled(): bool
    {
        return static::effective()['is_enabled'];
    }

    /** Global grace in minutes (0 = at shift end). */
    public static function graceMinutes(): int
    {
        return static::effective()['grace_minutes'];
    }

    /**
     * Get-or-create the single settings row (admin settings page only).
     * Master Report 8 P2: the row is looked up by its constant
     * singleton_key (unique index, migration 2026_12_04_000009) -
     * the database itself now refuses a second row, so effective()
     * can never read the wrong one.
     */
    public static function singleton(): self
    {
        // Master Report 10: firstOrCreate() is check-then-act - two
        // concurrent calls both read "no row", both insert, and one
        // dies on the unique index (or, worse, two rows exist on a
        // driver that never enforced it). Run inside a transaction
        // behind a lock on the singleton row, and retry once on a
        // unique violation: the loser re-reads the row the winner
        // just created instead of 500ing. (On SQLite lockForUpdate()
        // is a no-op, so the retry is the real protection there.)
        try {
            return \Illuminate\Support\Facades\DB::transaction(function () {
                $existing = static::query()->lockForUpdate()->first();
                if ($existing) {
                    return $existing;
                }

                return static::query()->create([
                    'singleton_key' => 1,
                    'is_enabled' => false,
                    'grace_minutes' => static::DEFAULT_GRACE_MINUTES,
                ]);
            });
        } catch (\Illuminate\Database\QueryException $e) {
            if (str_starts_with((string) $e->getCode(), '23')) {
                $existing = static::query()->first();
                if ($existing) {
                    return $existing;
                }
            }
            throw $e;
        }
    }
}
