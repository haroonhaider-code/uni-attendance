<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Year-end leave encashment setting - one row per year.
 *
 * DEFAULT IS OFF: no row at all (or is_enabled = false) means the
 * locked default applies - casual/sick lapse, earned carries max 5,
 * NO encashment, nothing changes anywhere. Encashment only exists
 * for a year when an Admin/HR turns it ON here, for that year.
 *
 * - encashable_types: which leave types may be encashed. Default
 *   ['earned'] only. Casual/sick can be added by Admin/HR, but their
 *   carry is 0 (they lapse), so their encashable days are simply
 *   their unused days, capped by max_encashable_days.
 * - max_encashable_days: per-employee TOTAL cap across all encashable
 *   types for the year (default 5). Half days allowed (0.5 steps).
 * - rate_per_day: per-day amount in Rs, entered by HR/Admin. NULL
 *   means "not set yet" - the report then shows the days but no
 *   amount, and Paid cannot be marked until a rate is set. It is
 *   NEVER derived from salary: this app holds no salary, and no
 *   salary lookup is added anywhere.
 *
 * READ-ONLY lookup: forYear() never creates a row (a GET must never
 * write). effectiveFor() returns the merged defaults for a year with
 * no row, so every caller gets the same OFF-by-default answer.
 */
class LeaveEncashmentSetting extends Model
{
    protected $fillable = [
        'year',
        'is_enabled',
        'encashable_types',
        'max_encashable_days',
        'rate_per_day',
    ];

    protected $casts = [
        'year' => 'integer',
        'is_enabled' => 'boolean',
        'encashable_types' => 'array',
        'max_encashable_days' => 'float',
        'rate_per_day' => 'float',
    ];

    /** Default encashable types when nothing is configured: earned only. */
    public const DEFAULT_TYPES = ['earned'];

    /** Default per-employee cap (days) when nothing is configured. */
    public const DEFAULT_MAX_DAYS = 5;

    /** Stored setting for a year, or null - never creates a row. */
    public static function forYear(int $year): ?self
    {
        return static::where('year', $year)->first();
    }

    /** Is encashment ON for this year? Missing row = OFF. */
    public static function isEnabledFor(int $year): bool
    {
        return (bool) (static::forYear($year)?->is_enabled ?? false);
    }

    /**
     * Effective settings for a year: stored row wins, missing keys fall
     * back to the OFF defaults. Always returns the same shape, so
     * callers never have to null-check a setting.
     */
    public static function effectiveFor(int $year): array
    {
        $row = static::forYear($year);

        return [
            'year' => $year,
            'is_enabled' => (bool) ($row?->is_enabled ?? false),
            'encashable_types' => $row?->encashable_types ?? static::DEFAULT_TYPES,
            'max_encashable_days' => (float) ($row?->max_encashable_days ?? static::DEFAULT_MAX_DAYS),
            'rate_per_day' => $row?->rate_per_day !== null ? (float) $row->rate_per_day : null,
        ];
    }
}
