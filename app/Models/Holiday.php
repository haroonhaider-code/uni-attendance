<?php

// Yeh file: holiday calendar — chhutti ka din. Leave aur reports se judi hai:
// holiday working-day count se bahar hota hai.

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Holiday — chhuttiyon ka calendar.
 * Yeh file chhuttiyon ka calendar rakhti hai.
 *
 * Holiday non-working day hota hai: har jagah working-day count se bahar
 * hota hai — LeaveController::leaveDays() / splitWorkingDaysByYear(), monthly
 * report ke working days / absent count (ReportController) aur dashboard
 * month summary (DashboardController). Sirf holidays par parne wali leave ya
 * half-day 0 din count hoti hai aur LeaveController usay reject karta hai,
 * bilkul weekend-only range ki tarah.
 */
class Holiday extends Model
{
    protected $fillable = [
        'date',
        'name',
    ];

    // 'date' ka cast NAHI hai — PunchCorrectionRequest::date() wala hi plain
    // 'Y-m-d' Attribute pattern hai. Purana 'date' cast SQLite mein
    // '2026-12-03 00:00:00' store karta tha, is liye isHoliday() ka exact
    // where('date', '2026-12-03') match kabhi row nahi dhoondta tha. Accessor
    // phir bhi callers ko Carbon deta hai.
    protected function date(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value !== null ? Carbon::parse($value)->startOfDay() : null,
            set: fn ($value) => $value !== null ? Carbon::parse($value)->toDateString() : null,
        );
    }

    /** Sach hai jab di gayi date holiday ho. */
    public static function isHoliday(Carbon|string $date): bool
    {
        $day = $date instanceof Carbon ? $date->toDateString() : Carbon::parse($date)->toDateString();

        // `date` DATE column hai — purana whereDate('date', $day) date("date") = ?
        // banata tha, jo holidays.date par unique index use nahi kar sakta.
        // Y-m-d value ke liye plain equality hi exact hai — is se index use
        // hota hai, full scan nahi.
        return static::where('date', $day)->exists();
    }

    /**
     * Ek range ke andar tamam holiday dates, 'Y-m-d' strings ki soorat mein —
     * poori leave/report range ke liye ek query, har din ke liye alag query ki bajaye.
     */
    public static function datesBetween(string $from, string $to): Collection
    {
        return static::whereBetween('date', [$from, $to])
            ->pluck('date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->values();
    }
}
