<?php

// Yeh file: saal ke end ki leave encashment ki setting — har saal ke liye ek row.
// LeaveEncashment aur LeaveBalance se judi hai; default OFF hai, sirf Admin/HR
// ek saal ke liye ON kar sakta hai.

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * LeaveEncashmentSetting — year-end leave encashment setting, har saal ke liye ek row.
 *
 * DEFAULT OFF hai: row na ho (ya is_enabled = false) to locked default lagta
 * hai — casual/sick lapse, earned max 5 carry, koi encashment NAHI, kahin kuch
 * nahi badalta. Encashment sirf us saal ke liye hoti hai jis ke liye Admin/HR
 * isay yahan ON kare.
 *
 * - encashable_types: kaunsi leave types encash ho sakti hain. Default sirf
 *   ['earned']. Casual/sick Admin/HR add kar sakta hai, lekin un ka carry 0
 *   hai (woh lapse hote hain), is liye un ke encashable din sirf un ke unused
 *   din hote hain, max_encashable_days se capped.
 * - max_encashable_days: har employee ke liye us saal ke tamam encashable
 *   types par TOTAL cap (default 5). Half days allowed (0.5 steps).
 * - rate_per_day: har din ki raqam (Rs), HR/Admin likhta hai. NULL ka matlab
 *   hai "abhi set nahi hua" — report phir din dikhati hai lekin amount nahi,
 *   aur rate set hone tak Paid mark nahi ho sakta. Yeh kabhi salary se nahi
 *   nikali jati: is app mein salary hai hi nahi, aur kahin salary lookup
 *   add nahi ki jati.
 *
 * READ-ONLY lookup: forYear() kabhi row nahi banata (GET kabhi write na kare).
 * effectiveFor() jis saal ki row na ho us ke liye merged defaults deta hai,
 * taake har caller ko wahi OFF-by-default jawab mile.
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

    /** Default encashable types jab kuch set na ho: sirf earned. */
    public const DEFAULT_TYPES = ['earned'];

    /** Default per-employee cap (din mein) jab kuch set na ho. */
    public const DEFAULT_MAX_DAYS = 5;

    /** Us saal ki stored setting, ya null — kabhi row nahi banata. */
    public static function forYear(int $year): ?self
    {
        return static::where('year', $year)->first();
    }

    /** Kya is saal ke liye encashment ON hai? Row na ho to OFF. */
    public static function isEnabledFor(int $year): bool
    {
        return (bool) (static::forYear($year)?->is_enabled ?? false);
    }

    /**
     * Ek saal ki effective settings: stored row jeetti hai, missing keys OFF
     * defaults se bhar jati hain. Hamesha wahi shape return karta hai, taake
     * callers ko kabhi setting null-check na karni pare.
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
