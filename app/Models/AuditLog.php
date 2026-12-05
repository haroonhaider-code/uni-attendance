<?php

// Yeh file: audit trail — system mein jo bhi ahem tabdeeli hoti hai, us ka record.
// Sirf likhne ke liye hai, kabhi edit/delete nahi hota; kaun, kab, kya badla,
// yeh sab yahan se pata chalta hai.

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * AuditLog — append-only audit trail.
 * Har ahem tabdeeli ki ek entry: kaun, kab, kis record par, kya badla.
 * Sehat ki maloomat (reason / decision_note) kabhi plain text mein nahi aati.
 */
class AuditLog extends Model
{
    // Append-only log: na updated_at hai, na update/delete routes, na model
    // events jo rows ko dobara likhein. created_at record() mein khud set hota hai.
    public $timestamps = false;

    // 'user_id' aur 'created_at' mass-assignable NAHI hain — yeh audit trail
    // ki apni pehchan hain, sirf record() mein explicit assignment se set
    // hoti hain. Mass-assignment write se kabhi yeh jaal-sazi nahi ho sakti
    // ke entry kis ne aur kab likhi.
    protected $fillable = [
        'action',
        'auditable_type',
        'auditable_id',
        'old_values',
        'new_values',
        'ip_address',
    ];

    /**
     * Casts: old_values / new_values array mein, created_at datetime mein —
     * taake audit ki values seedha array ki tarah parhi ja sakein.
     */
    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** Woh user jis ne yeh tabdeeli ki (audit entry ka author). */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Ek audit entry likhta hai. $model null bhi ho sakta hai (masalan profile
     * delete hone ke baad row hi nahi rehti — is liye model delete karne se pehle pass karein).
     */
    public static function record(string $action, $model = null, $old = null, $new = null): self
    {
        // Health-data hifazat: Leave.reason AUR decision_note sehat ki
        // maloomat hain — inhen kabhi plain text mein audit table mein copy
        // nahi karna (reject/cancel note mein sehat ki detail ho sakti hai).
        // Keys rehti hain (taake auditor dekh sake ke reason/note tha) lekin
        // un ki values mask kar di jati hain.
        // Yeh mask sirf audit log ke liye hai — asal Leave row nahi badalti.
        $scrub = function ($values) {
            if (is_array($values)) {
                // head_decision_note bhi reason / decision_note se milta hai —
                // head note mein bhi sehat ki detail ho sakti hai, is liye
                // usay bhi waise hi mask kiya jata hai.
                foreach (['reason', 'decision_note', 'head_decision_note'] as $key) {
                    if (array_key_exists($key, $values)) {
                        $values[$key] = '[redacted]';
                    }
                }
            }

            return $values;
        };
        $old = $scrub($old);
        $new = $scrub($new);

        // Explicit assignment — user_id aur created_at ab mass-assignable
        // nahi hain (upar $fillable dekhein).
        $log = new static();
        $log->user_id = auth()->id();
        $log->action = $action;
        $log->auditable_type = $model ? get_class($model) : null;
        $log->auditable_id = $model?->getKey();
        $log->old_values = $old;
        $log->new_values = $new;
        $log->ip_address = request()?->ip();
        $log->created_at = now();
        $log->save();

        return $log;
    }
}
