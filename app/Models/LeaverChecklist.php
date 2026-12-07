<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Leaver checklist (Haroon, 2026-12-06 - E2).
 *
 * Jab koi employee deactivate hota hai to EmployeeController ek
 * checklist kholta hai: fingerprint template device se delete hua?
 * Photo delete hui? Login band hua? Photo + login AUTO done hote
 * hain (code karta hai); device template MANUAL hai - koi admin
 * K40 Pro machine par ja kar template delete kar ke tick karta
 * hai. Jab tak device item pending hai, checklist open rehti hai
 * aur employee show page par nazar aati hai.
 *
 * items JSON shape: ['device_template_deleted' => ['done' => bool,
 * 'done_by' => user_id|null, 'done_at' => timestamp|null], ...]
 *
 * Yeh sirf RECORD hai - device se fingerprint template delete
 * NAHI karta; woh on-site manual step hai (K40 Pro par ja kar).
 */
class LeaverChecklist extends Model
{
    public const ITEMS = [
        // On-site, manual: machine par ja kar template delete karna.
        'device_template_deleted' => 'Fingerprint template device (K40 Pro) se delete kiya gaya',
        // Deactivation par auto: photo file delete + path null.
        'photo_deleted' => 'Profile photo delete ki gayi',
        // Deactivation par auto: linked login demote + band.
        'login_deactivated' => 'Login deactivate kiya gaya',
    ];

    protected $fillable = ['employee_id', 'items', 'status', 'completed_at'];

    protected $casts = [
        'items' => 'array',
        'completed_at' => 'datetime',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** Checklist kholo (ya maujooda wapas do) - deactivation par. */
    public static function openFor(Employee $employee): self
    {
        $checklist = self::firstOrCreate(
            ['employee_id' => $employee->id],
            ['items' => self::defaultItems(), 'status' => 'open']
        );

        // Dobara deactivate hone par (reactivate ke baad) checklist
        // dobara khul jati hai - auto items dobara done hote hain,
        // device item dobara pending (template dobara delete karna hai).
        if ($checklist->status === 'completed') {
            $checklist->items = self::defaultItems();
            $checklist->status = 'open';
            $checklist->completed_at = null;
            $checklist->save();
        }

        return $checklist->fresh();
    }

    /** Ek item ko done mark karo (device template - manual tick). */
    public function markDone(string $key, int $byUserId): void
    {
        $items = $this->items ?? self::defaultItems();
        if (! array_key_exists($key, $items)) {
            return;
        }
        $items[$key] = ['done' => true, 'done_by' => $byUserId, 'done_at' => now()->toDateTimeString()];
        $this->items = $items;
        if ($this->isComplete()) {
            $this->status = 'completed';
            $this->completed_at = now();
        }
        $this->save();
    }

    /** Auto items (photo / login) - deactivation ke waqt code karta hai. */
    public function markAutoDone(string $key): void
    {
        $items = $this->items ?? self::defaultItems();
        if (! array_key_exists($key, $items)) {
            return;
        }
        $items[$key] = ['done' => true, 'done_by' => null, 'done_at' => now()->toDateTimeString()];
        $this->items = $items;
        if ($this->isComplete()) {
            $this->status = 'completed';
            $this->completed_at = now();
        }
        $this->save();
    }

    public function isComplete(): bool
    {
        $items = $this->items ?? [];
        foreach (array_keys(self::ITEMS) as $key) {
            if (empty($items[$key]['done'])) {
                return false;
            }
        }

        return true;
    }

    public static function defaultItems(): array
    {
        $items = [];
        foreach (array_keys(self::ITEMS) as $key) {
            $items[$key] = ['done' => false, 'done_by' => null, 'done_at' => null];
        }

        return $items;
    }
}
