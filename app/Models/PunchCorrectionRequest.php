<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class PunchCorrectionRequest extends Model
{
    // Item 7: 'status' / decided_* are NOT mass-assignable any more
    // (mirror of Leave::$fillable, Round 3) — decisions are set by
    // explicit assignment in approve()/reject() only, NEVER by
    // update()/create() (Master Report 7, Team 2 P0-1: update()
    // silently drops non-fillable keys, so the old approve()/reject()
    // calls left every decision unpersisted while flashing success).
    // store() sets status='pending' explicitly AFTER create().
    protected $fillable = [
        'employee_id',
        'date',
        'punch_type',
        'claimed_in',
        'claimed_out',
        'reason',
    ];

    // Regularisation Flow (2026-12-04, two-step): head_decided_*
    // are NOT mass-assignable either (same rule as status /
    // decided_*) — headApprove() sets them by explicit assignment
    // only, never by update()/create().
    protected $casts = [
        'employee_id' => 'integer',
        'decided_at' => 'datetime',
        'head_decided_at' => 'datetime',
        // Round 5 fix (Team 2 P2-18): claimed_in / claimed_out are TIME
        // columns — without a cast they came back as raw strings and every
        // consumer had to Carbon::parse() them by hand (the same missing-cast
        // class already fixed for punch_time and leave dates). 'datetime:H:i'
        // keeps only the time of day; consumers use ->format('H:i').
        'claimed_in' => 'datetime:H:i',
        'claimed_out' => 'datetime:H:i',
    ];

    /**
     * Live-test fix #2 (2026-12-04, LeaveBusinessLogicTest #6 —
     * REGRESSION, real root cause): the old 'date' => 'date'
     * Eloquent cast stored the value as a DATETIME string
     * ('2026-12-03 00:00:00') in SQLite — Laravel binds Carbon
     * values as 'Y-m-d H:i:s' and SQLite's DATE column is just
     * TEXT, so the time part survives the write. Every
     * exact-match comparison then compared '2026-12-03' against
     * '2026-12-03 00:00:00' and never matched: the app-level
     * re-file check missed the APPROVED row (only the DB unique
     * index caught the re-file, so the 'date' session error
     * appeared but the count query found 0 rows). The column now
     * always stores a plain 'Y-m-d' string; the accessor still
     * hands callers a Carbon, so
     * $correction->date->toDateString() keeps working everywhere.
     */
    protected function date(): Attribute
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

    /**
     * punch_type (Master Report 8 P1-7): which punch this request
     * corrects — 'in', 'out' or 'both' (default 'both', migration
     * 2026_12_04_000010). The dedup rule is one live
     * (pending/approved) correction per employee + date +
     * punch_type: an In-only correction and an Out-only correction
     * for the same day are different corrections and may both live;
     * a second 'both' (or a second of the same type) is refused.
     * Existing rows (filed before the column existed) default to
     * 'both', so their dedup behaviour is unchanged.
     *
     * Live requests: pending OR approved (Master Report 7, Team 2
     * P2-10). A re-file is blocked while a live request covers the
     * same employee + date + punch_type; only a REJECTED request
     * frees the date for re-filing. Every caller used to hand-roll
     * this whereIn — the hand-rolled check is exactly what missed
     * the approved row in live test #6 — so the rule lives here
     * now, next to the partial unique index (migration
     * 2026_12_04_000002, extended by punch_type in 000010).
     */
    public function scopeLive($query)
    {
        return $query->whereIn('status', ['pending', 'approved']);
    }

    /** Pending requests only. */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /** Approved requests only. */
    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    /** The admin who approved/rejected this request. */
    public function decidedBy()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** The department head who approved (step 1) and forwarded this request to HR. */
    public function headDecidedBy()
    {
        return $this->belongsTo(User::class, 'head_decided_by');
    }

    /**
     * Forwarded to HR: still 'pending' (no punches created yet)
     * but the department head already approved it — the head
     * decision lives in head_decided_*, so the status enum never
     * needed a fourth value (SQLite/PG-safe, no enum alter).
     */
    public function isForwardedToHr(): bool
    {
        return $this->status === 'pending' && $this->head_decided_at !== null;
    }

    /** Pending requests already forwarded to HR (awaiting final approval). */
    public function scopeForwarded($query)
    {
        return $query->where('status', 'pending')->whereNotNull('head_decided_at');
    }

    /** Pending requests still awaiting the department head. */
    public function scopeAwaitingHead($query)
    {
        return $query->where('status', 'pending')->whereNull('head_decided_at');
    }
}
