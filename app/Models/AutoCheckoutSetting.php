<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Auto check-out ki global settings — ek hi row, Admin only.
 * (AutoCheckoutService aur Shift se judi hai.)
 *
 * DEFAULT OFF hai: row na ho (ya is_enabled = false) to auto check-out kabhi
 * kahin nahi chalta — yahi locked default hai. ON karna sirf aadha switch hai:
 * har shift ko bhi opt-in karna hota hai (shifts.auto_checkout_enabled), taake
 * kisi shift ka auto check-out achanak na ho jaye. Dono switches ON hon to hi
 * auto check-out chalta hai.
 *
 * - grace_minutes: global grace jo us shift par lagti hai jis ki apni grace
 *   set nahi (shifts.auto_checkout_grace_minutes NULL). Default 0 — check-out
 *   shift end time par hi hota hai.
 *
 * READ-ONLY lookup: effective() kabhi row nahi banata (GET kabhi write na
 * kare). singleton() hi likhne ka ek rasta hai, admin settings page se.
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

    /** Default grace (shift end ke baad kitne minute) jab kuch set na ho. */
    public const DEFAULT_GRACE_MINUTES = 0;

    /** Effective global settings: stored row jeetti hai, row na ho to OFF defaults. */
    public static function effective(): array
    {
        $row = static::query()->first();

        return [
            'is_enabled' => (bool) ($row?->is_enabled ?? false),
            'grace_minutes' => (int) ($row?->grace_minutes ?? static::DEFAULT_GRACE_MINUTES),
        ];
    }

    /** Kya auto check-out globally ON hai? Row na ho to OFF. */
    public static function isEnabled(): bool
    {
        return static::effective()['is_enabled'];
    }

    /** Global grace, minutes mein (0 = shift end par). */
    public static function graceMinutes(): int
    {
        return static::effective()['grace_minutes'];
    }

    /**
     * Single settings row laata hai ya banata hai (sirf admin settings page).
     * Row apne constant singleton_key se dhoondi jati hai (unique index) —
     * database khud doosri row banne se rokta hai, is liye effective()
     * kabhi ghalat row nahi parh sakta. Sirf ek hi row hoti hai — doosri
     * kabhi nahi banti.
     */
    public static function singleton(): self
    {
        // firstOrCreate() check-then-act hai — do concurrent calls dono "row
        // nahi hai" parhte hain, dono insert karte hain, aur ek unique index
        // par marr jata hai (ya us driver par do rows ban jati hain jis ne
        // kabhi enforce hi nahi kiya). Is liye transaction ke andar singleton
        // row par lock lagta hai, aur unique violation par ek dafa retry hota
        // hai: haarne wala dobara parhta hai woh row jo jeetne wale ne abhi
        // banayi, 500 ki bajaye. (SQLite par lockForUpdate() no-op hai, is
        // liye wahan retry hi asal hifazat hai.)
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
