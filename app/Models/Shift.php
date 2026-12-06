<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

use App\Models\Employee;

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
        // Auto check-out (Haroon, 2026-12-04): the shift must opt in
        // (default false); a NULL grace falls back to the global
        // grace from AutoCheckoutSetting.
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
     * Guard roster (2026-12-06): employees.alternate_shift_id par
     * koi DB FK nahi hai — SQLite par existing table mein FK add
     * karna table rebuild mangta hai jo employees.employee_id ke
     * UNIQUE autoindex par fail hota hai (migration 000001).
     * Is liye shift delete par alternate yahin NULL hota hai
     * (pehle wale nullOnDelete ka app-level barabar): guard base
     * shift par rehta hai, kabhi orphan nahi. Base shift
     * (shift_id) wale employees par ShiftController::destroy ka
     * block waisa hi rehta hai — woh yahan nahi badla.
     */
    protected static function booted(): void
    {
        static::deleting(function (Shift $shift) {
            Employee::where('alternate_shift_id', $shift->id)
                ->update(['alternate_shift_id' => null]);
        });
    }

    /**
     * Effective auto check-out grace for this shift: its own grace
     * wins, NULL falls back to the global grace (default 0).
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

    public function employees()
    {
        return $this->hasMany(Employee::class);
    }
}
