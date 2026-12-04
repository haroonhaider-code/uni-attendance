<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class ShiftChangeRequest extends Model
{
    // Shift Change Request (Haroon, 2026-12-04).
    //
    // An employee asks to move from their current shift to another
    // shift, effective from a date. Two-step approval, matching the
    // leave flow Haroon chose: the Department Head approves first
    // (own department only) — status 'head_approved' — then HR (or
    // an admin) gives the FINAL approval — status 'approved' — and
    // only the final approval changes the employee's shift.
    // HR/Admin may also approve a 'pending' request directly (they
    // are the final authority); a Department Head can never give the
    // final approval. Rejection is final at either step.
    //
    // 'status' / decided_* / head_decided_* / applied_at are NOT
    // mass-assignable (same rule as Leave and PunchCorrectionRequest,
    // Round 3 / Master Report 7 P0-1): decisions are set by explicit
    // assignment in the controller only, NEVER by update()/create()
    // — update() silently drops non-fillable keys, which is exactly
    // how correction decisions once stayed 'pending' forever while
    // the UI flashed success. store() sets status='pending'
    // explicitly AFTER create().
    protected $fillable = [
        'employee_id',
        'from_shift_id',
        'to_shift_id',
        'effective_from',
        'reason',
    ];

    protected $casts = [
        'employee_id' => 'integer',
        'from_shift_id' => 'integer',
        'to_shift_id' => 'integer',
        'decided_at' => 'datetime',
        'head_decided_at' => 'datetime',
        'applied_at' => 'datetime',
    ];

    /**
     * Same plain 'Y-m-d' storage rule as PunchCorrectionRequest::date()
     * (live-test fix #2, 2026-12-04): a 'date' cast stores a DATETIME
     * string ('2026-12-15 00:00:00') in SQLite, so every exact-match
     * comparison against '2026-12-15' silently misses. The column
     * always stores a plain 'Y-m-d' string; the accessor still hands
     * callers a Carbon, so ->toDateString() keeps working everywhere.
     */
    protected function effectiveFrom(): Attribute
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

    /** The shift the employee is moving FROM (captured at filing). */
    public function fromShift()
    {
        return $this->belongsTo(Shift::class, 'from_shift_id');
    }

    /** The shift the employee is moving TO. */
    public function toShift()
    {
        return $this->belongsTo(Shift::class, 'to_shift_id');
    }

    /** The user who gave the FINAL (HR/Admin) decision. */
    public function decidedBy()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** The Department Head who gave the first-step approval. */
    public function headDecidedBy()
    {
        return $this->belongsTo(User::class, 'head_decided_by');
    }

    /**
     * Live requests: pending, head_approved or approved — a request
     * that still has (or will have) an effect on the employee's
     * shift. NOTE on the duplicate rule (store()): an APPROVED row
     * blocks only the SAME effective date — a later approved change
     * is legitimate — so store() does NOT use this scope for its
     * block; it checks in-flight (pending/head_approved) rows and
     * same-date approved rows separately. Only a REJECTED request
     * frees the employee to file again without restriction.
     */
    public function scopeLive($query)
    {
        return $query->whereIn('status', ['pending', 'head_approved', 'approved']);
    }

    /** Pending requests only (not yet seen by the Head). */
    public function scopePending($query)
    {
        // Master Report 8 P2: where('status', ['pending']) passed an
        // ARRAY as the value — it never matched anything (and on some
        // drivers errored). whereIn() is the correct call.
        return $query->whereIn('status', ['pending']);
    }

    /** Approved by the Head, waiting for HR's final approval. */
    public function scopeAwaitingHr($query)
    {
        // Master Report 8 P1-5: where('status', ['head_approved'])
        // passed an ARRAY as the value — it never matched anything.
        // whereIn() is the correct call (same fix as scopePending()).
        return $query->whereIn('status', ['head_approved']);
    }

    /** Finally approved requests only. */
    public function scopeApproved($query)
    {
        // Master Report 8 P1-5: same array-form bug as
        // scopeAwaitingHr() — whereIn() is the correct call.
        return $query->whereIn('status', ['approved']);
    }

    /** Has the shift actually been applied to the employee yet? */
    public function isApplied(): bool
    {
        return $this->applied_at !== null;
    }
}
