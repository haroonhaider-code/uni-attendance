<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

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
    // Fix 2026-12-05 (item e): 'status' / decided_by / decided_at /
    // decision_note are NOT mass-assignable — set ONLY by explicit
    // assignment after create()/update() (see
    // OvertimeApprovalController::store()/approve()/reject() and
    // PayrollExportTest). Commit 1ee70997 added them to $fillable
    // because PayrollExportTest's create([... 'status' => 'approved'
    // ...]) silently dropped them and approved OT counted 0; the
    // test now sets them explicitly, so $fillable is restored to
    // the Master Report 8 P1-23 intent: no caller — and no crafted
    // request — can self-approve a row through mass assignment.
    // The security boundary is the controller (store() validates
    // only employee_id/date/minutes/note and creates rows as
    // 'pending'; approve()/reject() set decisions explicitly
    // behind the manage-overtime gate, the self-decision block
    // and a row lock), and $fillable is the second layer.
    protected $fillable = [
        'employee_id',
        'date',
        'minutes',
        'note',
    ];

    // Master Report 8 P1-24: $casts property (not a casts() method)
    // for consistency with the other models.
    protected $casts = [
        // Master Report 8 P1: no 'date' cast — same plain 'Y-m-d'
        // Attribute pattern as PunchCorrectionRequest::date().
        // The old 'date' cast stored '2026-12-03 00:00:00' in
        // SQLite, so the store() Rule::unique check (which
        // compares the plain '2026-12-03' string) never saw the
        // existing row and the dedup unique (employee_id, date)
        // only caught the second entry as a raw DB error.
        'employee_id' => 'integer',
        'minutes' => 'integer',
        'decided_at' => 'datetime',
    ];

    /**
     * Plain 'Y-m-d' storage for the OT date (see $casts above).
     * The accessor still hands callers a Carbon.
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
