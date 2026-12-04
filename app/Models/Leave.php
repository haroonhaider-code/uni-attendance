<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Leave extends Model
{
    // Round 3 (Team 2/4 P2): 'status' and the decision fields are NOT
    // mass-assignable — a decision (approve/reject/cancel/re-pend) is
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

    // TEAM 2 FIX (full retest 2026-12-03): date casts were missing —
    // from_date/to_date came back as plain strings, decided_at as string.
    // LeaveController does Carbon::parse() on them as a workaround.
    protected $casts = [
        // Round 5 fix (live-test failure #1 root cause): leaves.employee_id
        // is a foreignId integer — cast it so it can never arrive as a
        // string on one side of a strict === owner check and an int on
        // the other (see User::casts() for the same lock).
        'employee_id' => 'integer',
        'from_date' => 'date',
        'to_date' => 'date',
        'decided_at' => 'datetime',
        // Round 5 P1 #16: half-day leave flag (consumes 0.5 days).
        'half_day' => 'boolean',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    /** The user who approved/rejected this leave (leaves.decided_by). */
    public function decidedBy()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
