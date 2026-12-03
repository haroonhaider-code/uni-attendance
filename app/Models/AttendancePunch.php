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
        'note',
    ];

    // TEAM 2 FIX (full retest 2026-12-03): punch_time had no datetime
    // cast — DashboardController::mySummary()/todayStats() call
    // Carbon::parse() on it everywhere as a workaround. Cast added so
    // $punch->punch_time is a Carbon instance directly.
    protected $casts = [
        'punch_time' => 'datetime',
    ];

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
