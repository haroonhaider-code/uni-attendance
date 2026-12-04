<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class PunchCorrectionRequest extends Model
{
    // Item 7: 'status' / decided_* are NOT mass-assignable any more
    // (mirror of Leave::$fillable, Round 3) — decisions are set by
    // explicit assignment in approve()/reject() only. store() sets
    // status='pending' explicitly before create().
    protected $fillable = [
        'employee_id',
        'date',
        'claimed_in',
        'claimed_out',
        'reason',
    ];

    protected $casts = [
        'decided_at' => 'datetime',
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

    /** The admin who approved/rejected this request. */
    public function decidedBy()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
