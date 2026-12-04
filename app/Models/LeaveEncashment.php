<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One employee's encashment record for one (year, type).
 *
 * Created ONLY when HR/Admin marks that employee Paid (or back to
 * Unpaid) from the Year-End Encashment report. It is NEVER created by
 * the year-end rollover, by any cron/schedule, or by opening the
 * report page — encashment never runs automatically. The row is a
 * payment marker + snapshot: encashable_days / rate_per_day / amount
 * are frozen at marking time, so a later settings change cannot
 * rewrite what was actually paid.
 *
 * status is 'unpaid' or 'paid' only (plain string, like leaves.status
 * handling — no enum rebuild needed if a status is ever added).
 * paid_by / paid_at are set only on Paid, cleared on Unpaid.
 */
class LeaveEncashment extends Model
{
    protected $fillable = [
        'employee_id',
        'year',
        'type',
        'encashable_days',
        'rate_per_day',
        'amount',
        'status',
        'paid_by',
        'paid_at',
    ];

    protected $casts = [
        'employee_id' => 'integer',
        'year' => 'integer',
        'encashable_days' => 'float',
        'rate_per_day' => 'float',
        'amount' => 'float',
        'paid_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    /** The Admin/HR user who marked this Paid. */
    public function paidBy()
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }
}
