<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    // Append-only log: no updated_at, no update/delete routes, no model
    // events that rewrite rows. created_at is set manually in record().
    public $timestamps = false;

    // Round 3 (Team 2 P2): 'user_id' and 'created_at' are NOT
    // mass-assignable - they are the audit trail's own provenance, set
    // only by explicit assignment in record() below. A mass-assignment
    // write must never be able to forge who logged an entry or when.
    protected $fillable = [
        'action',
        'auditable_type',
        'auditable_id',
        'old_values',
        'new_values',
        'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Write one audit entry. $model may be null (e.g. profile deletion
     * after the row is gone - pass the model before deleting it).
     */
    public static function record(string $action, $model = null, $old = null, $new = null): self
    {
        // Health-data safeguard (Panel Round 2, P4 #5; Round 4 P1 #18;
        // Round 5: decision_note added): Leave.reason AND decision_note
        // are health information - they must never be copied into the
        // audit table in plain text (a reject/cancel note can carry
        // health detail). The keys stay (so an auditor can see a reason
        // / note existed) but their values are masked.
        // Team 2 (2026-12-15): scrub ab recursive hai aur credential
        // keys bhi band hain. Pehle sirf top-level health keys
        // mask hoti thin, nested array mein password/secret/token
        // aa jaye to woh audit table mein saaf likha jata tha.
        // Call sites pehle hi exclude karte hain, yeh doosri parat
        // hai taake ek bhool credential leak na banay.
        $scrub = function ($values) use (&$scrub) {
            if (! is_array($values)) {
                return $values;
            }
            foreach ($values as $key => $value) {
                if (is_string($key) && in_array($key, [
                    'reason', 'decision_note', 'head_decision_note',
                    'password', 'current_password', 'new_password',
                    'password_confirmation', 'token', 'remember_token',
                    'two_factor_secret', 'two_factor_recovery_codes',
                    'comm_key', 'comm_key_hash', 'secret',
                ], true)) {
                    $values[$key] = '[redacted]';
                } elseif (is_array($value)) {
                    $values[$key] = $scrub($value);
                }
            }

            return $values;
        };
        $old = $scrub($old);
        $new = $scrub($new);

        // Round 3 (Team 2 P2): explicit assignment - user_id and
        // created_at are not mass-assignable any more (see $fillable).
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
