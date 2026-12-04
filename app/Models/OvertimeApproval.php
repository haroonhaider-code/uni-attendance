<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Overtime approval (Payroll Export, Haroon 2026-12-04).
 *
 * One row = one employee + one date + minutes of overtime. Only
 * status = 'approved' counts in the payroll export; pending and
 * rejected rows are shown in the export as unapproved (not counted).
 * The minutes are what Admin/HR approved — never the raw after-shift
 * hours from punches, which the report shows separately.
 */
class OvertimeApproval extends Model
{
    protected $fillable = [
        'employee_id',
        'date',
        'minutes',
        'status',
        'note',
        'decision_note',
        'decided_by',
        'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'decided_at' => 'datetime',
        ];
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function decider()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function hours(): float
    {
        return round($this->minutes / 60, 1);
    }
}
