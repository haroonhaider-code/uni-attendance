<?php

// Yeh file: overtime approval ka record — ek employee, ek date, kitne minute
// overtime. Payroll Export se judi hai: sirf approved overtime payroll mein
// gina jata hai. Dedup: ek employee ki ek date par sirf ek row.

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * OvertimeApproval — overtime approval (Payroll Export, 2026-12-04).
 *
 * Ek row = ek employee + ek date + overtime ke minutes. Payroll export mein
 * sirf status = 'approved' gina jata hai; pending aur rejected rows export
 * mein unapproved dikhai jati hain (gini nahi jatin). Minutes woh hain jo
 * Admin/HR ne approve kiye — punch se aane wale raw after-shift hours kabhi
 * nahi, woh report mein alag dikhaye jate hain.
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

    // $casts property hai (casts() method nahi) — baaki models se consistency ke liye.
    protected $casts = [
        // 'date' ka cast NAHI hai — PunchCorrectionRequest::date() wala hi plain
        // 'Y-m-d' Attribute pattern. Purana 'date' cast SQLite mein
        // '2026-12-03 00:00:00' store karta tha, is liye store() ka Rule::unique
        // check (jo plain '2026-12-03' string se compare karta hai) maujooda row
        // ko kabhi nahi dekhta tha, aur dedup unique (employee_id, date) doosri
        // entry ko sirf raw DB error ki tarah pakarta tha.
        'employee_id' => 'integer',
        'minutes' => 'integer',
        'decided_at' => 'datetime',
    ];

    /**
     * OT date ki plain 'Y-m-d' storage (upar $casts dekhein).
     * Accessor phir bhi callers ko Carbon deta hai.
     */
    protected function date(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value !== null ? Carbon::parse($value)->startOfDay() : null,
            set: fn ($value) => $value !== null ? Carbon::parse($value)->toDateString() : null,
        );
    }

    /** Is overtime ka employee. */
    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    /** Woh user jis ne is par faisla diya (decided_by). */
    public function decider()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** Kya yeh overtime abhi pending hai (faisla nahi hua)? */
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /** Approved minutes ghanton mein (1 decimal tak round). */
    public function hours(): float
    {
        return round($this->minutes / 60, 1);
    }
}
