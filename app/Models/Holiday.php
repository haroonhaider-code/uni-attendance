<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Holiday (HR Fix, Team A, 2026-12-03) — the holiday calendar.
 *
 * A holiday is a non-working day: it is excluded from working-day
 * counts everywhere — LeaveController::leaveDays() /
 * splitWorkingDaysByYear(), the monthly report's working days /
 * absent count (ReportController) and the dashboard month summary
 * (DashboardController). A leave or a half-day that falls only on
 * holidays counts 0 days and is rejected by LeaveController, same
 * as a weekend-only range.
 */
class Holiday extends Model
{
    protected $fillable = [
        'date',
        'name',
    ];

    protected $casts = [
        'date' => 'date',
    ];

    /** True when the given date is a holiday. */
    public static function isHoliday(Carbon|string $date): bool
    {
        $day = $date instanceof Carbon ? $date->toDateString() : Carbon::parse($date)->toDateString();

        // Round 5 fix (Technical P1-3): `date` is a DATE column — the old
        // whereDate('date', $day) compiled to date("date") = ?, which
        // cannot use the unique index on holidays.date. Plain equality
        // is exact for a Y-m-d value (same fix as ReportController).
        return static::where('date', $day)->exists();
    }

    /**
     * All holiday dates in a range, as 'Y-m-d' strings — one query
     * for a whole leave/report range instead of one query per day.
     */
    public static function datesBetween(string $from, string $to): Collection
    {
        return static::whereBetween('date', [$from, $to])
            ->pluck('date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->values();
    }
}
