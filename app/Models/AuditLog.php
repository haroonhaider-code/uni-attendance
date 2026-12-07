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
        $scrub = function ($values) {
            if (is_array($values)) {
                // Master Report 8 P1-9: head_decision_note joins
                // reason / decision_note - a head note can carry
                // health detail too, so it is masked the same way.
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
