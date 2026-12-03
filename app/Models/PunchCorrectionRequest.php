<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PunchCorrectionRequest extends Model
{
    protected $fillable = [
        'employee_id',
        'date',
        'claimed_in',
        'claimed_out',
        'reason',
        'status',
        'decided_by',
        'decided_at',
        'decision_note',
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
