<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttendancePunch extends Model
{
    // Master Report 10: 'verification_factors' /
    // 'verification_status' are NOT mass-assignable - verification
    // is a trust decision, never a form field: the value must be
    // set by explicit assignment at the one place that evaluated
    // it (device ingestion, auto check-out, manual/correction
    // punch), exactly like 'status' on the decision models.
    // Eloquent fill() silently drops non-fillable keys, so every
    // create() site below assigns them explicitly after create().
    protected $fillable = [
        'employee_id',
        'punch_time',
        'punch_type',
        'source',
        'device_serial',
        'note',
    ];

    // TEAM 2 FIX (full retest 2026-12-03): punch_time had no datetime
    // cast - DashboardController::mySummary()/todayStats() call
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

        return $raw === '' ? [] : array_values(array_filter(array_map('trim', explode(',', $raw))));
    }

    /** Human label for verification_status (see migration 000006). */
    public function verificationStatusLabel(): string
    {
        return match ($this->verification_status) {
            'verified' => 'Verified',
            'incomplete' => 'Incomplete - dual verification required',
            'not_applicable' => 'Not applicable (manual punch)',
            default => '-',
        };
    }

    /**
     * Auto check-out punch? source 'auto' (migration 2026_12_04_
     * 000008) - the system checked the employee out at shift end,
     * never a biometric punch.
     */
    public function isAutoCheckout(): bool
    {
        return $this->source === 'auto';
    }

    /**
     * Human label for the punch source. 'auto' reads "Auto
     * check-out" - the label the employee sees on My Record and on
     * the Punches list, so an auto check-out is never mistaken for
     * a fingerprint punch. Each source maps 1:1 to its own label -
     * manual is "Manual", correction is "Correction", csv_import is
     * "CSV Import" - never lumped under one fallback (the admin
     * dashboard used to show every non-biometric/non-mobile punch
     * as "CSV Import"; it now calls this method too).
     */
    public function sourceLabel(): string
    {
        return match ($this->source) {
            'biometric' => 'Biometric',
            // Red-team Group F (R11, 2026-12-09): a keypad password
            // punch is labelled as what it is, never as biometric.
            'password' => 'Password (device keypad)',
            'mobile' => ! empty($this->note) && str_starts_with((string) $this->note, 'Punch correction')
                ? 'Correction'
                : (! empty($this->note) && str_starts_with((string) $this->note, 'HR correction') ? 'Manual' : 'Mobile'),
            'csv_import' => 'CSV Import',
            'manual' => 'Manual',
            'correction' => 'Correction',
            'auto' => 'Auto check-out',
            default => ucfirst(str_replace('_', ' ', (string) $this->source)),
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
