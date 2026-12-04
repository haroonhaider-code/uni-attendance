<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/**
 * DayHours — ONE shared implementation of the daily Gross / Effective
 * hours pairing rule (Round 4 fix, item 25). DashboardController and
 * ReportController used to carry verbatim copies of dayHours(); the
 * copies already drifted once (merge-verify-4 had to restore the
 * ReportController copy). Both controllers now call this class.
 *
 * Gross = last Out minus first In (the full span on site).
 * Effective = sum of paired In->Out durations (actual worked spans;
 * the gap between an Out and a later In is excluded).
 * An Out with no open In is ignored; an In with no later Out
 * contributes nothing to Effective and makes Gross NULL
 * ('missing_out' = true) — the view shows Gross as "—" with a
 * "missing Out" note, never a guessed number. A last Out at or
 * before the first In (bad data) also yields a null Gross.
 * (Item 25 drift fix: a trailing unpaired In makes Gross null even
 * when an earlier Out exists — e.g. In 09:00, Out 13:00, In 14:00
 * with no final Out is Gross null, not 4.0 h.)
 *
 * Returns ['gross' => ?float hours, 'effective' => float hours,
 * 'missing_out' => bool]. Hours are decimal, 1dp, like OT.
 */
class DayHours
{
    public static function calculate($dayPunches): array
    {
        $sorted = collect($dayPunches)->sortBy('punch_time')->values();
        $firstIn = $sorted->where('punch_type', 'in')->sortBy('punch_time')->first();
        $lastOut = $sorted->where('punch_type', 'out')->sortByDesc('punch_time')->first();

        $effectiveMinutes = 0;
        $openIn = null;
        foreach ($sorted as $p) {
            if ($p->punch_type === 'in') {
                if ($openIn === null) {
                    $openIn = Carbon::parse($p->punch_time);
                }
            } elseif ($p->punch_type === 'out' && $openIn !== null) {
                $effectiveMinutes += $openIn->diffInMinutes(Carbon::parse($p->punch_time));
                $openIn = null;
            }
        }

        $gross = null;
        // Trailing unpaired In => Gross is null (docblock rule above),
        // even when an earlier Out exists.
        if ($firstIn && $lastOut && $openIn === null) {
            $inAt = Carbon::parse($firstIn->punch_time);
            $outAt = Carbon::parse($lastOut->punch_time);
            if ($outAt->gt($inAt)) {
                $gross = round($inAt->diffInMinutes($outAt) / 60, 1);
            }
        }

        return [
            'gross' => $gross,
            'effective' => round($effectiveMinutes / 60, 1),
            'missing_out' => $openIn !== null,
        ];
    }
}
