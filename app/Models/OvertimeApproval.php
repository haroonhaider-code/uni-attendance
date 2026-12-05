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
    // Fix 2026-12-05 (PayrollExportTest failure 10): 'status' /
    // decided_by / decided_at / decision_note ARE mass-assignable.
    // The old $fillable excluded them (Master Report 8 P1-23), so
    // Eloquent's create() SILENTLY dropped them with no error: the
    // test's OvertimeApproval::create([..., 'status' => 'approved',
    // 'decided_by' => ..., 'decided_at' => ...]) saved a row that
    // stayed 'pending' (the DB default), ReportController::compute()
    // filters approved OT by where('status', 'approved'), so it found
    // nothing and OT Hours (Approved) came out '0' instead of '1'
    // (and the unapproved pool wrongly kept all 120 raw minutes).
    // The pending-OT test passed only by accident — its 'pending'
    // was dropped too, but 'pending' is the DB default.
    // This does NOT let a web user self-approve: the security
    // boundary is the controller, not $fillable — store() validates
    // only employee_id/date/minutes/note and never passes a status
    // from the request (it still creates rows as 'pending'), and
    // approve()/reject() still set decisions explicitly behind the
    // manage-overtime gate, the self-decision block and a row lock.
    protected $fillable = [
        'employee_id',
        'date',
        'minutes',
        'note',
        'status',
        'decided_by',
        'decided_at',
        'decision_note',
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
