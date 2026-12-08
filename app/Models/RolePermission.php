<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Role Rights (Haroon, 2026-12-06, Phase 1 + Phase 2): role-level
 * permission overrides, edited only by super_admin on the Role
 * Rights page.
 *
 * How the two layers combine (plan §2 - read it before changing
 * this): a row here is Layer 1. The DEFAULTS below are today's
 * hard-coded gate behaviour, so with no rows nothing changes.
 * `allowsForUser()` is the combined answer:
 *   - a row with granted=false (super_admin explicitly turned the
 *     right OFF for the whole role) wins over EVERYTHING - even a
 *     per-user grant for the same permission cannot re-grant it;
 *   - otherwise the role value (row, else default) OR the per-user
 *     grant (Layer 2, user_permissions) decides.
 * A missing row is NOT an explicit OFF - it is just the default -
 * so per-user grants keep working for roles whose default is OFF.
 *
 * `permission` stores the Role Rights toggle key. Most keys are
 * also the gate name; 'security-roster' is the one exception - one
 * checkbox drives BOTH the view-security-roster and the
 * manage-security-roster gates (manage implies view), mapped via
 * GATE_TO_TOGGLE below.
 *
 * Pre-migration safety: the nav checks gates on every page, so a
 * missing table (migration not run yet) must NEVER 500 - the
 * Schema guard + try/catch fall back to the defaults.
 */
class RolePermission extends Model
{
    protected $fillable = ['role', 'permission', 'granted'];

    protected function casts(): array
    {
        return ['granted' => 'boolean'];
    }

    /**
     * Toggleable permissions per role. `default` is today's
     * hard-coded behaviour. `group` is the page section; `label`
     * is the checkbox text and `description` says what the toggle
     * REALLY does - including where its effect stops (a hidden
     * link is not a removed action, and vice versa).
     *
     * hr holds ONE toggle (Haroon, 2026-12-07): HR adds, removes
     * and imports employee records (manage-employee-records,
     * default ON). Everything else HR holds is hard-coded in the
     * gates and cannot be turned off here - Employees list, Leave
     * Balances, Reports, Audit Log. Turning this toggle OFF leaves
     * HR with read-only directory access plus editing existing
     * records; Role and Status stay admin-only either way, and a
     * delete still needs a second admin's approval.
     */
    public const TOGGLES = [
        'department_manager' => [
            'view-department-employees' => [
                'default' => true,
                'group' => 'Main menu',
                'label' => 'Employees directory',
                'description' => 'Own department\'s Employees list only. No creating or deleting.',
            ],
            'view-reports' => [
                'default' => false,
                'group' => 'Main menu',
                'label' => 'Reports - daily only',
                'description' => 'Daily Report for their own department only. Monthly report stays Admin/HR only.',
            ],
            'security-roster' => [
                'default' => true,
                'group' => 'Main menu',
                'label' => 'Security Roster (Security Head only)',
                'description' => 'Guard roster for the Security Head only. OFF leaves only their own row.',
            ],
            'view-leave-balances' => [
                'default' => false,
                'group' => 'More menu',
                'label' => 'Leave Balances (read-only)',
                'description' => 'Own department\'s leave balances. Entitlements stay Admin/HR only.',
            ],
            'view-audit-log' => [
                'default' => false,
                'group' => 'More menu',
                'label' => 'Audit Trail (read-only)',
                'description' => 'Read-only audit log. Entries cannot be changed.',
            ],
            'file-overtime' => [
                'default' => true,
                'group' => 'More menu',
                'label' => 'Overtime - file own entries',
                'description' => 'File own overtime entries. Approval stays Admin/HR only.',
            ],
            'view-leave-encashment' => [
                'default' => true,
                'group' => 'More menu',
                'label' => 'Year-End Encashment (view)',
                'description' => 'Own department\'s encashment report. Settings and Paid stay Admin/HR only.',
            ],
            'approve-leaves' => [
                'default' => true,
                'group' => 'Actions',
                'label' => 'Approve / reject leaves (final)',
                'description' => 'Own department\'s leaves, approval is final. Only the Approve / Reject buttons are removed.',
            ],
            'manage-punch-corrections' => [
                'default' => true,
                'group' => 'Actions',
                'label' => 'Decide punch corrections (step 1)',
                'description' => 'Own department\'s corrections, step 1 only. HR/Admin decide finally.',
            ],
            'manage-shift-changes' => [
                'default' => true,
                'group' => 'Actions',
                'label' => 'Decide shift changes (step 1)',
                'description' => 'Own department\'s shift changes, step 1 only. HR/Admin decide finally.',
            ],
            // Department directory (Haroon, 2026-12-06): the accordion
            // of photo cards. A Head sees ONLY their own department.
            // Creating / editing / deleting departments stays admin-only.
            'view-department-cards' => [
                'default' => true,
                'group' => 'Main menu',
                'label' => 'Department directory (photo cards)',
                'description' => 'Department Directory for their own department only. No creating or deleting.',
            ],
        ],
        // hr: one toggle (Haroon, 2026-12-07) - HR adds, removes
        // and imports employee records. OFF = read-only directory
        // plus editing existing records only. Role / Status stay
        // admin-only either way; a delete still needs a second
        // admin to approve it.
        'hr' => [
            'manage-employee-records' => [
                'default' => true,
                'group' => 'Actions',
                'label' => 'Add / remove employees',
                'description' => 'Add, import and request deletes. A second admin must approve a delete. Role and Status stay admin-only.',
            ],
        ],
        'it' => [
            'view-reports' => [
                'default' => false,
                'group' => 'Main menu',
                'label' => 'Reports - daily only',
                'description' => 'Daily Report, own row only. Monthly report stays Admin/HR only. Reports link opens Daily Report.',
            ],
            'view-department-employees' => [
                'default' => false,
                'group' => 'Main menu',
                'label' => 'Employees directory (read-only list)',
                'description' => 'Employees list only. No creating or deleting.',
            ],
            'view-leave-balances' => [
                'default' => false,
                'group' => 'More menu',
                'label' => 'Leave Balances (read-only)',
                'description' => 'Leave balances list. Entitlements stay Admin/HR only.',
            ],
        ],
        'employee' => [
            'view-reports' => [
                'default' => false,
                'group' => 'Main menu',
                'label' => 'Reports - Daily Report + own monthly row',
                'description' => 'Daily Report and monthly report, own row only.',
            ],
            'view-department-employees' => [
                'default' => false,
                'group' => 'Main menu',
                'label' => 'Employees directory (read-only list)',
                'description' => 'Employees list, own record only. No creating or deleting.',
            ],
            'view-leave-balances' => [
                'default' => false,
                'group' => 'More menu',
                'label' => 'Leave Balances (read-only)',
                'description' => 'Leave balances list. Entitlements stay Admin/HR only.',
            ],
            'view-audit-log' => [
                'default' => false,
                'group' => 'More menu',
                'label' => 'Audit Trail (read-only)',
                'description' => 'Read-only audit log. Entries cannot be changed.',
            ],
        ],
    ];

    /** Roles the Role Rights page offers (admin / super_admin never). */
    public const ROLES = ['department_manager', 'hr', 'it', 'employee'];

    /**
     * Gate name → toggle key, for the one checkbox that drives two
     * gates. Every other toggle key IS its gate name.
     */
    public const GATE_TO_TOGGLE = [
        'view-security-roster' => 'security-roster',
        'manage-security-roster' => 'security-roster',
    ];

    /** Per-request cache: "role|key" => bool|null (null = no row). */
    protected static array $cache = [];

    /** Cross-request cache lifetime in seconds (1 hour). */
    public const CACHE_TTL_SECONDS = 3600;

    /** Cross-request cache key for one role's effective values. */
    public static function cacheKey(string $role): string
    {
        return 'role-permissions:effective:'.$role;
    }

    public static function forgetCache(): void
    {
        self::$cache = [];
        // Cross-request cache bhi clear karo - warna Role Rights
        // page save ke baad bhi purani values dikhata rahega. Cache
        // store down ho ya table missing ho to bhi in-request cache
        // clear hai, is liye yeh kabhi throw NAHI karta.
        foreach (self::ROLES as $role) {
            try {
                Cache::forget(self::cacheKey($role));
            } catch (\Throwable) {
            }
        }
    }

    /** Toggle definitions for one role (the page renders these). */
    public static function toggleDefinitions(string $role): array
    {
        return self::TOGGLES[$role] ?? [];
    }

    /** Default (today's hard-coded behaviour) for a role + toggle. */
    public static function defaultFor(string $role, string $key): bool
    {
        return (bool) (self::TOGGLES[$role][$key]['default'] ?? false);
    }

    /**
     * Stored row value for (role, key), or null when no row exists.
     * Missing table / query failure also returns null - the caller
     * then falls back to the default, so a pre-migration install
     * never 500s (the nav checks gates on every page).
     */
    public static function rowValue(string $role, string $key): ?bool
    {
        $cacheKey = $role.'|'.$key;
        if (array_key_exists($cacheKey, self::$cache)) {
            return self::$cache[$cacheKey];
        }

        $value = null;
        try {
            if (Schema::hasTable('role_permissions')) {
                $row = static::query()
                    ->where('role', $role)
                    ->where('permission', $key)
                    ->first();
                $value = $row !== null ? (bool) $row->granted : null;
            }
        } catch (\Throwable) {
            $value = null;
        }

        self::$cache[$cacheKey] = $value;

        return $value;
    }

    /**
     * Layer-1 answer only: the stored row, else the default.
     * False when the role has no toggle for this gate at all
     * (fail closed - the gate closure must only call this for
     * roles that own the toggle).
     */
    public static function roleAllows(string $role, string $gate): bool
    {
        $key = self::GATE_TO_TOGGLE[$gate] ?? $gate;
        if (! array_key_exists($key, self::TOGGLES[$role] ?? [])) {
            return false;
        }

        return self::rowValue($role, $key) ?? self::defaultFor($role, $key);
    }

    /**
     * Combined Layer-1 + Layer-2 answer for one user and gate.
     * An explicit Layer-1 OFF row wins over a per-user grant;
     * otherwise role value (row, else default) OR per-user grant.
     * Roles with no toggle for the gate fall through to the
     * per-user grant alone.
     */
    public static function allowsForUser(User $user, string $gate): bool
    {
        $role = $user->effectiveRole();
        $key = self::GATE_TO_TOGGLE[$gate] ?? $gate;

        if (array_key_exists($key, self::TOGGLES[$role] ?? [])) {
            $row = self::rowValue($role, $key);
            if ($row === false) {
                return false;
            }
            if ($row === true || self::defaultFor($role, $key)) {
                return true;
            }
        }

        return UserPermission::isGranted((int) $user->id, $gate);
    }

    /**
     * Current effective values for a role's toggles (what the page
     * shows as checked): stored row, else default.
     *
     * Security audit Q10 (2026-12-08): role ke toggle stable hain,
     * is liye 1 ghante ki cross-request cache mein rakhe jate hain.
     * Yeh cache sirf ROLE ki values ke liye hai, kisi user ke
     * gate result ke liye NAHI (allowsForUser kabhi cache NAHI
     * hota - per-user answer har dafa fresh banta hai). Save par
     * setGrants() -> forgetCache() cache clear karta hai.
     *
     * @return array<string, bool> toggle key => granted
     */
    public static function effectiveValues(string $role): array
    {
        try {
            return Cache::remember(self::cacheKey($role), self::CACHE_TTL_SECONDS, fn () => self::readEffectiveValues($role));
        } catch (\Throwable) {
            // Cache store kharab ho ya cache table abhi migrate na
            // hui ho to seedha parho - Role Rights page kabhi cache
            // ki wajah se 500 NAHI deta.
            return self::readEffectiveValues($role);
        }
    }

    /** Effective values seedha database/defaults se parho (cache ke baghair). */
    protected static function readEffectiveValues(string $role): array
    {
        $values = [];
        foreach (self::toggleDefinitions($role) as $key => $meta) {
            $values[$key] = self::rowValue($role, $key) ?? (bool) $meta['default'];
        }

        return $values;
    }

    /**
     * Save a role's toggles (one row per toggle key). Only keys in
     * the role's definition are written - anything else in $grants
     * is ignored, so a tampered POST cannot invent a toggle.
     */
    public static function setGrants(string $role, array $grants): void
    {
        foreach (self::toggleDefinitions($role) as $key => $meta) {
            static::updateOrCreate(
                ['role' => $role, 'permission' => $key],
                ['granted' => (bool) ($grants[$key] ?? false)]
            );
        }
        self::forgetCache();
    }
}
