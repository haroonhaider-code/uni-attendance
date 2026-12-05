<?php

// Yeh file: leave application ka record — employee ki chhutti ki darkhwast,
// kis type ki, kab se kab tak, half-day ya full. LeaveBalance se judi hai
// (approved leave balance se din kaat-ti hai) aur do-step approval yahan se
// guzarta hai: pehle Department Head, phir HR.

namespace App\Models;

use App\Casts\LegacyEncrypted;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Leave — ek leave application ka record.
 * Employee ki chhutti ki darkhwast: type, dates, reason, half-day ya full.
 * Do-step approval: pehle Department Head, phir HR (final).
 */
class Leave extends Model
{
    // 'status' aur decision fields mass-assignable NAHI hain — faisla
    // (approve/reject/cancel/re-pend) sirf explicit assignment se hota hai,
    // LeaveController::approve(), reject(), cancel() aur update() mein.
    // Purana $fillable kisi bhi $leave->update($request->all()) jaisi write se
    // leave ka faisla karwa sakta tha. store() phir bhi pending leave banata
    // hai: leaves.status ka DB default 'pending' hai, aur store() usay
    // create() ke baad explicit bhi set karta hai.
    protected $fillable = [
        'employee_id',
        'type',
        'from_date',
        'to_date',
        'reason',
        'half_day',
        'half_period',
    ];

    // TEAM 2 FIX (full retest 2026-12-03): date casts were missing —
    // from_date/to_date came back as plain strings, decided_at as string.
    // LeaveController does Carbon::parse() on them as a workaround.
    protected $casts = [
        // leaves.employee_id foreignId integer hai — cast is liye hai taake
        // yeh ek taraf string aur doosri taraf int banke strict === owner
        // check mein kabhi fail na ho (User::casts() mein wahi lock hai).
        'employee_id' => 'integer',
        'decided_at' => 'datetime',
        'head_decided_at' => 'datetime',
        // Half-day leave flag (0.5 din kharch hota hai).
        'half_day' => 'boolean',
        // Encryption at rest (2026-12-05): leave reason is health
        // information (a sick-leave reason can carry health detail),
        // so it is stored ENCRYPTED (AES-256 via APP_KEY). The
        // LegacyEncrypted cast reads old plaintext rows without
        // crashing (decrypt-or-original) and encrypts on every
        // save; migration 2026_12_05_000001 encrypts the existing
        // rows in place. Callers still get/set a plain string.
        // (AuditLog::record() already masks reason to '[redacted]'
        // in the audit trail — this is the stored value itself.)
        'reason' => LegacyEncrypted::class,
    ];

    /**
     * from_date/to_date plain 'Y-m-d' mein store hote hain — PunchCorrectionRequest::date()
     * wala hi Attribute mutator pattern. Purana 'date' cast SQLite mein
     * DATETIME string ('2026-12-03 00:00:00') store karta tha (SQLite mein DATE
     * column asal mein TEXT hoti hai, is liye time part write mein bach jata
     * tha) aur '2026-12-03' se har exact-match / overlap comparison chup-chap
     * miss ho jati thi. Accessor phir bhi callers ko Carbon deta hai, is liye
     * ->toDateString() / ->format() har jagah chalte rehte hain.
     */
    protected function fromDate(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value !== null ? Carbon::parse($value)->startOfDay() : null,
            set: fn ($value) => $value !== null ? Carbon::parse($value)->toDateString() : null,
        );
    }

    /**
     * to_date bhi from_date ki tarah plain 'Y-m-d' mein store hoti hai —
     * upar fromDate() wala hi Attribute mutator pattern. Accessor callers
     * ko Carbon deta hai.
     */
    protected function toDate(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value !== null ? Carbon::parse($value)->startOfDay() : null,
            set: fn ($value) => $value !== null ? Carbon::parse($value)->toDateString() : null,
        );
    }

    /** Is leave ka employee. */
    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    /** Woh user jis ne is leave ko approve/reject kiya (leaves.decided_by). */
    public function decidedBy()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * Woh Department Head jis ne PEHLE step ki approval di
     * (leaves.head_decided_by). finalApprove() decided_by ko final approver
     * se overwrite kar deta hai, is liye is relation ke baghair head approver
     * ki pehchan usi waqt kho jati jab HR final approve karta.
     */
    public function headDecidedBy()
    {
        return $this->belongsTo(User::class, 'head_decided_by');
    }
}
