<?php

// Yeh file: ek employee ki ek saal ki leave encashment ka record — unused
// earned dinon ki payment ka marker. LeaveBalance aur LeaveEncashmentSetting
// se judi hai; rollover isay kabhi nahi banata, sirf HR/Admin haath se Paid mark karta hai.

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * LeaveEncashment — ek employee ki ek (year, type) ki encashment ka record.
 *
 * Sirf tab banta hai jab HR/Admin Year-End Encashment report se us employee
 * ko Paid (ya wapas Unpaid) mark karta hai. Year-end rollover, koi cron /
 * schedule ya report page kholne se kabhi NAHI banta — encashment kabhi
 * automatically nahi chalti. Yeh row payment marker + snapshot hai:
 * encashable_days / rate_per_day / amount marking ke waqt freeze ho jate
 * hain, taake baad mein settings badalne se jo asal mein pay hua woh dobara
 * na likha ja sake.
 *
 * status sirf 'unpaid' ya 'paid' hota hai (plain string, bilkul leaves.status
 * ki tarah — naya status aaye to enum rebuild ki zaroorat nahi).
 * paid_by / paid_at sirf Paid par set hote hain, Unpaid par clear ho jate hain.
 */
class LeaveEncashment extends Model
{
    // 'status' / 'paid_by' / 'paid_at' mass-assignable NAHI hain — payment
    // marker sirf explicit assignment se badal sakta hai, LeaveEncashmentController::markPaid() /
    // markUnpaid() mein (wahi rule jo Leave::$fillable mein status /
    // decided_* ke liye hai). Eloquent fill() non-fillable keys ko chup-chap
    // gira deta hai, is liye inhen create()/update() se pass karne par row
    // ghalat state mein save ho jati aur dikhne mein sab theek lagta — is liye
    // controller row banne ke baad inhen explicit assign karta hai.
    protected $fillable = [
        'employee_id',
        'year',
        'type',
        'encashable_days',
        'rate_per_day',
        'amount',
    ];

    protected $casts = [
        'employee_id' => 'integer',
        'year' => 'integer',
        'encashable_days' => 'float',
        'rate_per_day' => 'float',
        'amount' => 'float',
        'paid_at' => 'datetime',
    ];

    /** Is encashment ka employee. */
    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    /** Woh Admin/HR user jis ne isay Paid mark kiya. */
    public function paidBy()
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    /** Kya yeh encashment pay ho chuki hai? */
    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }
}
