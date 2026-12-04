<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttendancePunch extends Model
{
    protected $fillable = [
        'employee_id',
        'punch_time',
        'punch_type',
        'source',
        'device_serial',
        'verification_factors',
        'verification_status',
        'note',
    ];

    // TEAM 2 FIX (full retest 2026-12-03): punch_time had no datetime
    // cast — DashboardController::mySummary()/todayStats() call
    // Carbon::parse() on it everywhere as a workaround. Cast added so
    // $punch->punch_time is a Carbon instance directly.
    protected $casts = [
        'punch_time' => 'datetime',
    ];

    /**
     * Factors the device actually reported for this punch, as an
     * array (stored comma-separated, e.g. "fingerprint,card").
     */
    public function verificationFactorsArray(): array
    {
        $raw = trim((string) ($this->verification_factors ?? ''));

        return $raw === [] ? [] : array_values(array_filter(array_map('trim', explode(',', $raw))));
    }

    /** Human label for verification_status (see migration 000006). */
    public function verificationStatusLabel(): string
    {
        return match ($this->verification_status) {
            'verified' => 'Verified',
            'incomplete' => 'Incomplete — dual verification required',
            'not_applicable' => 'Not applicable (manual punch)',
            default => '—',
        };
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'employee_id');
    }

    /**
     * Round 3 (Team 2 P2): the device that recorded the punch, matched
     * on its serial (punches.device_serial -> devices.serial). Null
     * for manual / correction / CSV punches, which carry no serial.
     */
    public function device()
    {
        return $this->belongsTo(Device::class, 'device_serial', 'serial');
    }
}
