<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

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
    ];

    protected $casts = [
        'is_night_shift' => 'boolean',
        'grace_minutes' => 'integer',
        'auto_checkout_enabled' => 'boolean',
        'auto_checkout_grace_minutes' => 'integer',
    ];

    /**
     * Effective auto check-out grace for this shift: its own grace
     * wins, NULL falls back to the global grace (default 0).
     */
    public function autoCheckoutGraceMinutes(int $globalGrace): int
    {
        return $this->auto_checkout_grace_minutes ?? $globalGrace;
    }

    public function employees()
    {
        return $this->hasMany(Employee::class);
    }
}
