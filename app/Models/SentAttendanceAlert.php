<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/**
 * Missed-punch alerts ki dedup (Haroon, 2026-12-06).
 *
 * Ek row = ek employee ko ek shift-day mein ek alert type ek dafa
 * bhej diya gaya. Scheduler har 15 minute chalta hai, is liye
 * "ek dafa" ki guarantee sirf is table ki unique key se hai —
 * claim() insertOrIgnore se likhta hai (race-safe: do concurrent
 * run mein se sirf ek ki row banti hai, doosre ko 0 milta hai).
 *
 * alert_type: 'missed_checkin' | 'missed_checkout'.
 * alert_date: shift-day ki date (night shift ka agle subah wala
 * auto check-out bhi usi shift-day ki date se dedup hota hai).
 * email_status: AlertMailer ka jawab ('sent' | 'smtp_off' | ...),
 * taake baad mein pata chale email ka kya bana — kabhi "sent"
 * nahi likha jata jab tak AlertMailer ne waqai na bheja ho.
 */
class SentAttendanceAlert extends Model
{
    protected $fillable = [
        'employee_id',
        'alert_date',
        'alert_type',
        'email_status',
    ];

    protected $casts = [
        'alert_date' => 'date',
    ];

    /**
     * Is employee / din / type ke liye alert ka haq claim karo.
     * True = pehli dafa (ab alert bhejo); false = pehle hi bhej
     * diya gaya (dobara mat bhejo). DB ki kharabi par bhi false
     * — ek chhoota sa alert kabhi command ko nahi girata, aur
     * warning log mein likhi jati hai taake pata chale.
     */
    public static function claim(string $employeeId, string $date, string $type): bool
    {
        try {
            return static::query()->insertOrIgnore([
                'employee_id' => $employeeId,
                'alert_date' => $date,
                'alert_type' => $type,
                'created_at' => now(),
                'updated_at' => now(),
            ]) > 0;
        } catch (\Throwable $e) {
            Log::warning('SentAttendanceAlert::claim failed — alert skipped, not spammed', [
                'employee_id' => $employeeId,
                'alert_date' => $date,
                'alert_type' => $type,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /** Claim wapas lo (koi recipient hi nahi mila) — agli run phir try kare. */
    public static function release(string $employeeId, string $date, string $type): void
    {
        static::query()
            ->where('employee_id', $employeeId)
            ->whereDate('alert_date', $date)
            ->where('alert_type', $type)
            ->delete();
    }

    /** Bheje gaye alert par email ka jawab darj karo (audit ke liye). */
    public static function markEmailStatus(string $employeeId, string $date, string $type, string $emailStatus): void
    {
        static::query()
            ->where('employee_id', $employeeId)
            ->whereDate('alert_date', $date)
            ->where('alert_type', $type)
            ->update(['email_status' => $emailStatus]);
    }
}
