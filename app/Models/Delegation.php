<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Acting Head / temporary delegation (Haroon, 2026-12-06, Phase 3).
 *
 * A delegation gives ONE user a Department Head's rights for ONE
 * department until `expires_at` (a date — active through that day,
 * inert the day after) or until super_admin revokes it early.
 * Expiry is enforced at the gate check (isActive / the User
 * helpers), never by display alone and never by a cleanup job.
 */
class Delegation extends Model
{
    protected $fillable = [
        'user_id',
        'department_id',
        'expires_at',
        'granted_by',
        'revoked_at',
    ];

    protected $casts = [
        'expires_at' => 'date',
        'revoked_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }

    /** Active = not revoked and expiry date not passed. */
    public function isActive(): bool
    {
        return $this->revoked_at === null
            && $this->expires_at !== null
            && $this->expires_at->gte(Carbon::today());
    }

    /** Active delegation department ids for a user (one query). */
    public static function activeDepartmentIdsFor(int $userId): array
    {
        try {
            if (! Schema::hasTable('delegations')) {
                return [];
            }

            return static::query()
                ->where('user_id', $userId)
                ->whereNull('revoked_at')
                ->whereDate('expires_at', '>=', Carbon::today()->toDateString())
                ->pluck('department_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /** Every active delegation, newest first (Role Rights page list). */
    public static function activeList()
    {
        return static::query()
            ->with(['user.employee', 'department', 'grantedBy'])
            ->whereNull('revoked_at')
            ->whereDate('expires_at', '>=', Carbon::today()->toDateString())
            ->orderBy('expires_at')
            ->get();
    }

    /**
     * Grant a delegation (super_admin only — the controller enforces
     * the gate). Refuses when an active delegation already covers
     * this user + department (extend by revoking the old one first).
     * Returns the delegation, or null with $error set on refusal.
     */
    public static function grant(User $user, Department $department, string $expiresAt, User $grantedBy, ?string &$error = null): ?self
    {
        if (static::query()
            ->where('user_id', $user->id)
            ->where('department_id', $department->id)
            ->whereNull('revoked_at')
            ->whereDate('expires_at', '>=', Carbon::today()->toDateString())
            ->exists()
        ) {
            $error = 'This user already has an active delegation for '.$department->name.' — revoke it first to change the expiry.';

            return null;
        }

        $delegation = static::create([
            'user_id' => $user->id,
            'department_id' => $department->id,
            'expires_at' => $expiresAt,
            'granted_by' => $grantedBy->id,
        ]);
        self::forgetUserCache((int) $user->id);

        AuditLog::record('delegation.granted', $delegation, null, [
            'user_id' => (int) $user->id,
            'user_email' => $user->email,
            'department_id' => (int) $department->id,
            'department' => $department->name,
            'expires_at' => $expiresAt,
            'granted_by' => $grantedBy->email,
        ]);

        return $delegation;
    }

    /** Revoke before expiry (super_admin only — controller gates it). */
    public function revoke(User $actor): void
    {
        $this->revoked_at = now();
        $this->save();
        self::forgetUserCache((int) $this->user_id);

        AuditLog::record('delegation.revoked', $this, [
            'user_id' => (int) $this->user_id,
            'department_id' => (int) $this->department_id,
            'expires_at' => $this->expires_at?->toDateString(),
        ], [
            'revoked_by' => $actor->email,
            'revoked_at' => now()->toDateTimeString(),
        ]);
    }

    /**
     * Per-request cache for the gate path (same pattern as
     * RolePermission/UserPermission): the nav checks gates on every
     * page, so one query per request per user is enough. Tests clear
     * it in TestCase::setUp (a delegation granted in one test must
     * not leak into the next — same leak as the security-department
     * id cache, fixed 2026-12-06).
     *
     * @var array<int, array<int>>
     */
    protected static array $activeDeptCache = [];

    public static function activeDepartmentIdsCached(int $userId): array
    {
        if (! array_key_exists($userId, self::$activeDeptCache)) {
            self::$activeDeptCache[$userId] = self::activeDepartmentIdsFor($userId);
        }

        return self::$activeDeptCache[$userId];
    }

    public static function forgetUserCache(int $userId): void
    {
        unset(self::$activeDeptCache[$userId]);
    }

    public static function forgetCache(): void
    {
        self::$activeDeptCache = [];
    }
}
