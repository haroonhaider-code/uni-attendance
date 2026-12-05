<?php

// Yeh file: shift ka record — naam, start/end time, late time, night shift ya
// nahi, aur auto check-out opt-in. Employee se judi hai: har employee ek shift
// par hota hai. Night shift ki pairing (raat ko start, subah end) reports aur
// auto check-out mein isi shift se tay hoti hai.

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Shift — kaam ki shift (masalan Morning 9-5, Night).
 * start_time, late_time, min_exit_time aur end_time yahan se aate hain;
 * is_night_shift batata hai ke shift aadhi raat ke paar jati hai ya nahi.
 */
class Shift extends Model
{
    protected $fillable = [
        'name',
        'start_time',
        'late_time',
        'min_exit_time',
        'end_time',
        'grace_minutes',
        'is_night_shift',
        // Auto check-out (2026-12-04): shift ko opt-in karna hota hai
        // (default false); NULL grace ka matlab hai global grace lagti hai,
        // jo AutoCheckoutSetting se aati hai.
        'auto_checkout_enabled',
        'auto_checkout_grace_minutes',
        // Schedule (2026-12-05): weekly off days (JSON, ISO 1-7;
        // NULL = Sat+Sun default, [] = 7 din kaam) aur rotating
        // pattern (cycle + anchor + off positions).
        'off_days',
        'pattern_type',
        'rotation_cycle_days',
        'rotation_anchor_date',
        'rotation_off_positions',
    ];

    protected $casts = [
        'is_night_shift' => 'boolean',
        'grace_minutes' => 'integer',
        'auto_checkout_enabled' => 'boolean',
        'auto_checkout_grace_minutes' => 'integer',
        'off_days' => 'array',
        'rotation_cycle_days' => 'integer',
        'rotation_off_positions' => 'array',
    ];

    /**
     * Is shift ki effective auto check-out grace: shift ki apni grace jeetti
     * hai, NULL ho to global grace lagti hai (default 0).
     * $globalGrace AutoCheckoutSetting se aata hai; return minutes mein hota hai.
     */
    public function autoCheckoutGraceMinutes(int $globalGrace): int
    {
        return $this->auto_checkout_grace_minutes ?? $globalGrace;
    }

    /**
     * Schedule (2026-12-05): is shift rotating pattern par hai?
     * 'weekly' default hai; sirf 'rotating' likha ho to rotating.
     */
    public function isRotating(): bool
    {
        return ($this->pattern_type ?? 'weekly') === 'rotating';
    }

    /**
     * Shift ke weekly off days (ISO 1-7, sorted). NULL column ka
     * matlab default Sat+Sun — purane shifts ka hisaab nahi badalta.
     * Khali list [] matlab 7 din kaam (Security jaisi shift).
     */
    public function offDays(): array
    {
        return \App\Services\WorkSchedule::normaliseOffDays(
            is_array($this->off_days) ? $this->off_days : \App\Services\WorkSchedule::DEFAULT_OFF_DAYS
        );
    }

    /**
     * Rotating cycle ki off positions (1-based, cycle ke andar).
     * Masalan cycle 6 aur positions [5, 6] = 4 din kaam, 2 din off.
     * Galat position (cycle se bahar) ignore hoti hai.
     */
    public function rotationOffPositions(): array
    {
        $cycle = (int) ($this->rotation_cycle_days ?? 0);
        $positions = is_array($this->rotation_off_positions) ? $this->rotation_off_positions : [];
        $clean = [];
        foreach ($positions as $p) {
            $p = (int) $p;
            if ($p >= 1 && ($cycle <= 0 || $p <= $cycle)) {
                $clean[] = $p;
            }
        }
        $clean = array_values(array_unique($clean));
        sort($clean);

        return $clean;
    }

    /** Is shift par kaam karne wale tamam employees. */
    public function employees()
    {
        return $this->hasMany(Employee::class);
    }
}
