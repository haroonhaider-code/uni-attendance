<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Leave extends Model
{
    protected $fillable = [
        'employee_id',
        'type',
        'from_date',
        'to_date',
        'reason',
        'status',
        'decided_by',
        'decided_at',
        'decision_note',
    ];

    // TEAM 2 FIX (full retest 2026-12-03): date casts were missing —
    // from_date/to_date came back as plain strings, decided_at as string.
    // LeaveController does Carbon::parse() on them as a workaround.
    protected $casts = [
        'from_date' => 'date',
        'to_date' => 'date',
        'decided_at' => 'datetime',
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
