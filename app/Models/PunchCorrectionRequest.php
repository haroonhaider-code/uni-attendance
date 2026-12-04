<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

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
        'date' => 'date',
        'decided_at' => 'datetime',
    ];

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
