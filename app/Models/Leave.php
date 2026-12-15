<?php

namespace App\Models;

use App\Casts\LegacyEncrypted;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Leave extends Model
{
    // Round 3 (Team 2/4 P2): 'status' and the decision fields are NOT
    // mass-assignable - a decision (approve/reject/cancel/re-pend) is
    // made only by explicit assignment in LeaveController::approve(),
    // reject(), cancel() and update(). The old $fillable let any
    // $leave->update($request->all())-shaped write decide a leave.
    // store() still creates a pending leave: leaves.status has a DB
    // default of 'pending' (migration 070632), and store() also sets it
    // explicitly after create().
    protected $fillable = [
        'employee_id',
        'type',
        'from_date',
        'to_date',
        'reason',
        'half_day',
        'half_period',
    ];

    // TEAM 2 FIX (full retest 2026-12-03): date casts were missing -
    // from_date/to_date came back as plain strings, decided_at as string.
    // LeaveController does Carbon::parse() on them as a workaround.
    protected $casts = [
        // Round 5 fix (live-test failure #1 root cause): leaves.employee_id
        // is a foreignId integer - cast it so it can never arrive as a
        // string on one side of a strict === owner check and an int on
        // the other (see User::casts() for the same lock).
        'employee_id' => 'integer',
        'decided_at' => 'datetime',
        'head_decided_at' => 'datetime',
        // Round 5 P1 #16: half-day leave flag (consumes 0.5 days).
        'half_day' => 'boolean',
        // Encryption at rest (2026-12-05): leave reason is health
        // information (a sick-leave reason can carry health detail),
        // so it is stored ENCRYPTED (AES-256 via APP_KEY). The
        // LegacyEncrypted cast reads old plaintext rows without
        // crashing (decrypt-or-original) and encrypts on every
        // save; migration 2026_12_05_000001 encrypts the existing
        // rows in place. Callers still get/set a plain string.
        // (AuditLog::record() already masks reason to '[redacted]'
        // in the audit trail - this is the stored value itself.)
        'reason' => LegacyEncrypted::class,
        // Team 4 (2026-12-15): approval par consume hue dinon ka
        // snapshot [year => days]. Fillable NAHI hai - sirf
        // LeaveController approval/release par likhta hai.
        'consumed_days_by_year' => 'array',
    ];

    /**
     * CLOSED-YEAR FREEZE (Haroon ka faisla, 2026-12-05): band saal
     * mein NAYI leave nahi banti. from_date..to_date ke beech ka
     * har calendar year check hota hai - Dec->Jan leave bhi band
     * hai agar us ka December hissa band saal mein hai. Sirf CREATE
     * par lagta hai: pehle se maujood leave ka approve hona (jo
     * band saal ke `used` mein likhta hai) is se nahi rukta, woh
     * update hai, nayi leave nahi.
     */
    protected static function booted(): void
    {
        static::creating(function (Leave $leave) {
            // Tariqen na hon to yahan kuch nahi karna - required /
            // format validation controller par pehle hi hoti hai.
            if (! $leave->from_date || ! $leave->to_date) {
                return;
            }

            $fromYear = (int) Carbon::parse($leave->from_date)->format('Y');
            $toYear = (int) Carbon::parse($leave->to_date)->format('Y');

            for ($year = $fromYear; $year <= $toYear; $year++) {
                LeaveBalance::assertYearOpen($year);
            }
        });
    }

    /**
     * Master Report 8 P1: from_date/to_date are stored as plain
     * 'Y-m-d' - the same Attribute mutator pattern as
     * PunchCorrectionRequest::date(). The old 'date' cast stored a
     * DATETIME string ('2026-12-03 00:00:00') in SQLite (a DATE
     * column there is just TEXT, so the time part survives the
     * write) and every exact-match / overlap comparison against
     * '2026-12-03' silently missed. The accessor still hands
     * callers a Carbon, so ->toDateString() / ->format() keep
     * working everywhere (including LeaveBusinessLogicTest).
     */
    protected function fromDate(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value !== null ? Carbon::parse($value)->startOfDay() : null,
            set: fn ($value) => $value !== null ? Carbon::parse($value)->toDateString() : null,
        );
    }

    protected function toDate(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value !== null ? Carbon::parse($value)->startOfDay() : null,
            set: fn ($value) => $value !== null ? Carbon::parse($value)->toDateString() : null,
        );
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    /** The user who approved/rejected this leave (leaves.decided_by). */
    public function decidedBy()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * Master Report 8 P1: the Department Head who gave the FIRST-step
     * approval (leaves.head_decided_by). finalApprove() overwrites
     * decided_by with the final approver, so without this the head
     * approver's identity was lost the moment HR final-approved.
     */
    public function headDecidedBy()
    {
        return $this->belongsTo(User::class, 'head_decided_by');
    }
}
