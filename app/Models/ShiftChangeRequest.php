<?php

// Yeh file: shift change request — employee apni current shift se doosri shift
// par jana chahta hai, ek date se effective. Employee aur Shift se judi hai.
// Two-step approval (leave flow jaisi): pehle Department Head, phir HR final;
// sirf final approval se employee ki shift badalti hai.

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * ShiftChangeRequest — shift badalne ki darkhwast (2026-12-04).
 *
 * Employee apni current shift se doosri shift par jane ko kehta hai, ek date
 * se effective. Two-step approval, leave flow jaisi: Department Head pehle
 * approve karta hai (sirf apna department) — status 'head_approved' — phir HR
 * (ya admin) FINAL approval deta hai — status 'approved' — aur sirf final
 * approval se employee ki shift badalti hai. HR/Admin 'pending' request ko
 * seedha bhi approve kar sakta hai (woh final authority hain); Department Head
 * kabhi final approval nahi de sakta. Kisi bhi step par rejection final hai.
 */
class ShiftChangeRequest extends Model
{
    // 'status' / decided_* / head_decided_* / applied_at mass-assignable NAHI
    // hain (Leave aur PunchCorrectionRequest wala hi rule): faisle sirf
    // controller mein explicit assignment se set hote hain, kabhi update() /
    // create() se NAHI — update() non-fillable keys ko chup-chap gira deta hai,
    // aur yahi wajah thi ke correction ke faisle kabhi 'pending' hi rehte the
    // jabke UI success dikhata tha. store() status='pending' create() ke BAAD
    // explicit set karta hai.
    protected $fillable = [
        'employee_id',
        'from_shift_id',
        'to_shift_id',
        'effective_from',
        'reason',
    ];

    protected $casts = [
        'employee_id' => 'integer',
        'from_shift_id' => 'integer',
        'to_shift_id' => 'integer',
        'decided_at' => 'datetime',
        'head_decided_at' => 'datetime',
        'applied_at' => 'datetime',
    ];

    /**
     * PunchCorrectionRequest::date() wala hi plain 'Y-m-d' storage rule: 'date'
     * cast SQLite mein DATETIME string ('2026-12-15 00:00:00') store karta hai,
     * is liye '2026-12-15' se har exact-match comparison chup-chap miss ho jati
     * hai. Column hamesha plain 'Y-m-d' string store karta hai; accessor phir
     * bhi callers ko Carbon deta hai, is liye ->toDateString() har jagah chalta
     * rehta hai.
     */
    protected function effectiveFrom(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value !== null ? Carbon::parse($value)->startOfDay() : null,
            set: fn ($value) => $value !== null ? Carbon::parse($value)->toDateString() : null,
        );
    }

    /** Is request ka employee. */
    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    /** Woh shift jis se employee ja raha hai (filing ke waqt capture hui). */
    public function fromShift()
    {
        return $this->belongsTo(Shift::class, 'from_shift_id');
    }

    /** Woh shift jis par employee ja raha hai. */
    public function toShift()
    {
        return $this->belongsTo(Shift::class, 'to_shift_id');
    }

    /** Woh user jis ne FINAL (HR/Admin) faisla diya. */
    public function decidedBy()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** Woh Department Head jis ne pehle step ki approval di. */
    public function headDecidedBy()
    {
        return $this->belongsTo(User::class, 'head_decided_by');
    }

    /**
     * Live requests: pending, head_approved ya approved — aisi request jo
     * employee ki shift par abhi bhi (ya aane wale waqt mein) asar rakhti hai.
     * Duplicate rule par NOTE (store()): APPROVED row sirf USI effective date
     * ko block karti hai — baad ki approved change jaiz hai — is liye store()
     * apne block ke liye yeh scope use NAHI karta; woh in-flight
     * (pending/head_approved) rows aur same-date approved rows ko alag se
     * check karta hai. Sirf REJECTED request employee ko bina kisi pabandi ke
     * dobara file karne ke liye free karti hai.
     */
    public function scopeLive($query)
    {
        return $query->whereIn('status', ['pending', 'head_approved', 'approved']);
    }

    /** Sirf pending requests (Head ne abhi nahi dekhi). */
    public function scopePending($query)
    {
        // where('status', ['pending']) value ke tor par ARRAY pass karta tha —
        // woh kabhi match hi nahi karta tha (aur kuch drivers par error deta
        // tha). whereIn() sahi call hai.
        return $query->whereIn('status', ['pending']);
    }

    /** Head se approved, HR ke final approval ka intezar. */
    public function scopeAwaitingHr($query)
    {
        // where('status', ['head_approved']) value ke tor par ARRAY pass karta
        // tha — woh kabhi match hi nahi karta tha. whereIn() sahi call hai
        // (scopePending() wala hi fix).
        return $query->whereIn('status', ['head_approved']);
    }

    /** Sirf finally approved requests. */
    public function scopeApproved($query)
    {
        // scopeAwaitingHr() wala hi array-form bug — whereIn() sahi call hai.
        return $query->whereIn('status', ['approved']);
    }

    /** Kya shift asal mein employee par lag chuki hai? */
    public function isApplied(): bool
    {
        return $this->applied_at !== null;
    }
}
