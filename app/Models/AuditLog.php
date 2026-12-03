<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    // Append-only log: no updated_at, no update/delete routes, no model
    // events that rewrite rows. created_at is set manually in record().
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'action',
        'auditable_type',
        'auditable_id',
        'old_values',
        'new_values',
        'ip_address',
        'created_at',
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
     * after the row is gone — pass the model before deleting it).
     */
    public static function record(string $action, $model = null, $old = null, $new = null): self
    {
        // Health-data safeguard (Panel Round 2, P4 #5; Round 4 P1 #18;
        // Round 5: decision_note added): Leave.reason AND decision_note
        // are health information — they must never be copied into the
        // audit table in plain text (a reject/cancel note can carry
        // health detail). The keys stay (so an auditor can see a reason
        // / note existed) but their values are masked.
        $scrub = function ($values) {
            if (is_array($values)) {
                foreach (['reason', 'decision_note'] as $key) {
                    if (array_key_exists($key, $values)) {
                        $values[$key] = '[redacted]';
                    }
                }
            }

            return $values;
        };
        $old = $scrub($old);
        $new = $scrub($new);

        return static::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'auditable_type' => $model ? get_class($model) : null,
            'auditable_id' => $model?->getKey(),
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => request()?->ip(),
            'created_at' => now(),
        ]);
    }
}
