<?php

// Yeh file: missed-punch ki correction (regularisation) request — employee kehta
// hai ke us din ka punch ghalat/missing tha, sahi in/out time batata hai.
// AttendancePunch se judi hai: approve hone par asal punch banta hai. Do-step
// approval: pehle Department Head, phir HR. Dedup: ek employee + date +
// punch_type par sirf ek live (pending/approved) correction.

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * PunchCorrectionRequest — missed-punch correction (regularisation) request.
 * Employee ek date ke liye sahi in/out time claim karta hai; approve hone par
 * us se punch banta hai. Two-step: pehle Department Head, phir HR (final).
 */
class PunchCorrectionRequest extends Model
{
    // 'status' / decided_* mass-assignable NAHI hain (Leave::$fillable jaisa
    // hi rule) — faisle sirf approve()/reject() mein explicit assignment se
    // set hote hain, kabhi update()/create() se NAHI (purane approve()/reject()
    // calls har faisla unpersisted chhor dete the jabke UI success dikhata tha,
    // kyunke update() non-fillable keys ko chup-chap gira deta hai).
    // store() status='pending' create() ke BAAD explicit set karta hai.
    protected $fillable = [
        'employee_id',
        'date',
        'punch_type',
        'claimed_in',
        'claimed_out',
        'reason',
    ];

    // Regularisation Flow (2026-12-04, two-step): head_decided_* bhi
    // mass-assignable NAHI hain (status / decided_* wala hi rule) —
    // headApprove() inhen sirf explicit assignment se set karta hai,
    // kabhi update()/create() se nahi.
    protected $casts = [
        'employee_id' => 'integer',
        'decided_at' => 'datetime',
        'head_decided_at' => 'datetime',
        // claimed_in / claimed_out TIME columns hain — cast ke baghair yeh raw
        // strings ki tarah aate the aur har consumer ko haath se Carbon::parse()
        // karna parta tha (wahi missing-cast wali ghalti jo punch_time aur leave
        // dates ke liye pehle fix hui thi). 'datetime:H:i' sirf din ka time
        // rakhta hai; consumers ->format('H:i') use karte hain.
        'claimed_in' => 'datetime:H:i',
        'claimed_out' => 'datetime:H:i',
    ];

    /**
     * 'date' plain 'Y-m-d' mein store hoti hai. Purana 'date' => 'date' Eloquent
     * cast SQLite mein DATETIME string ('2026-12-03 00:00:00') store karta tha —
     * Laravel Carbon values ko 'Y-m-d H:i:s' bind karta hai aur SQLite ki DATE
     * column asal mein TEXT hoti hai, is liye time part write mein bach jata
     * tha. Har exact-match comparison phir '2026-12-03' ko '2026-12-03 00:00:00'
     * se milati thi aur kabhi match nahi hota tha: app-level re-file check
     * APPROVED row ko miss kar deta tha (sirf DB unique index re-file pakarta
     * tha, is liye 'date' session error to aata tha lekin count query ko 0 rows
     * milti thin). Column ab hamesha plain 'Y-m-d' string store karta hai;
     * accessor phir bhi callers ko Carbon deta hai, is liye
     * $correction->date->toDateString() har jagah chalta rehta hai.
     */
    protected function date(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value !== null ? Carbon::parse($value)->startOfDay() : null,
            set: fn ($value) => $value !== null ? Carbon::parse($value)->toDateString() : null,
        );
    }

    /** Is correction request ka employee. */
    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * punch_type: yeh request kis punch ko correct karti hai — 'in', 'out' ya
     * 'both' (default 'both'). Dedup rule: ek live (pending/approved)
     * correction per employee + date + punch_type: ek hi din ki In-only aur
     * Out-only correction alag corrections hain aur dono reh sakti hain;
     * doosri 'both' (ya usi type ki doosri) refuse hoti hai. Purani rows (jo
     * column aane se pehle file hui thin) default 'both' hain, is liye un ka
     * dedup behaviour wahi rehta hai.
     *
     * Live requests: pending YA approved. Jab tak ek live request usi employee
     * + date + punch_type ko cover karti hai, dobara file nahi ho sakta; sirf
     * REJECTED request date ko dobara file karne ke liye free karti hai. Har
     * caller pehle yeh whereIn haath se likhta tha — haath se likha check hi
     * woh tha jo live test mein approved row miss kar gaya tha — is liye rule
     * ab yahin hai, partial unique index ke saath.
     */
    public function scopeLive($query)
    {
        return $query->whereIn('status', ['pending', 'approved']);
    }

    /** Sirf pending requests. */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /** Sirf approved requests. */
    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    /** Woh admin jis ne is request ko approve/reject kiya. */
    public function decidedBy()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** Woh department head jis ne step 1 mein approve karke is request ko HR ko forward kiya. */
    public function headDecidedBy()
    {
        return $this->belongsTo(User::class, 'head_decided_by');
    }

    /**
     * HR ko forwarded: status abhi bhi 'pending' hai (abhi koi punch nahi bana)
     * lekin department head approve kar chuka hai — head decision head_decided_*
     * mein hai, is liye status enum ko chauthe value ki zaroorat kabhi nahi pari
     * (SQLite/PG-safe, enum alter nahi chahiye).
     */
    public function isForwardedToHr(): bool
    {
        return $this->status === 'pending' && $this->head_decided_at !== null;
    }

    /** Pending requests jo HR ko forward ho chuki hain (final approval ka intezar). */
    public function scopeForwarded($query)
    {
        return $query->where('status', 'pending')->whereNotNull('head_decided_at');
    }

    /** Pending requests jo abhi department head ka intezar kar rahi hain. */
    public function scopeAwaitingHead($query)
    {
        return $query->where('status', 'pending')->whereNull('head_decided_at');
    }
}
