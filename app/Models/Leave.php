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
