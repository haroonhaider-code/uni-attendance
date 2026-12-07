<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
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
                'description' => 'See the Employees list for their own department. Creating or deleting employees stays admin-only (editing their own department\u2019s records is already part of the Head\u2019s role).',
            ],
            'view-reports' => [
                'default' => false,
                'group' => 'Main menu',
                'label' => 'Reports - daily only',
                'description' => 'Opens the Daily Report for their own department(s) only - other departments are never shown. The Reports menu link appears too, but the monthly payroll report stays Admin/HR only - it will refuse with a message.',
            ],
            'security-roster' => [
                'default' => true,
                'group' => 'Main menu',
                'label' => 'Security Roster (Security Head only)',
                'description' => 'View the guard roster and assign guard shifts. Only applies to the Head of the Security department - Heads of other departments never see the roster. Turning it OFF leaves the Head with only their own row, like a guard, and no assigning.',
            ],
            'view-leave-balances' => [
                'default' => false,
                'group' => 'More menu',
                'label' => 'Leave Balances (read-only)',
                'description' => 'See leave balances for their own department. Changing entitlements stays Admin/HR only.',
            ],
            'view-audit-log' => [
                'default' => false,
                'group' => 'More menu',
                'label' => 'Audit Trail (read-only)',
                'description' => 'See the append-only audit log. Nobody can edit or delete entries.',
            ],
            'file-overtime' => [
                'default' => true,
                'group' => 'More menu',
                'label' => 'Overtime - file own entries',
                'description' => 'File and view their own overtime entries. Approving or rejecting overtime stays Admin/HR only.',
            ],
            'view-leave-encashment' => [
                'default' => true,
                'group' => 'More menu',
                'label' => 'Year-End Encashment (view)',
                'description' => 'See the encashment report for their own department. Changing settings or marking Paid stays Admin/HR only.',
            ],
            'approve-leaves' => [
                'default' => true,
                'group' => 'Actions',
                'label' => 'Approve / reject leaves (final)',
                'description' => 'Decide leaves of their own department - the manager\'s approval is final, the leave does not go to HR afterwards. The Leaves menu link itself is always visible; this removes only the Approve / Reject buttons.',
            ],
            'manage-punch-corrections' => [
                'default' => true,
                'group' => 'Actions',
                'label' => 'Decide punch corrections (step 1)',
                'description' => 'Decide missed-punch corrections of their own department (step 1 - HR/Admin decide finally). The Corrections list itself stays visible.',
            ],
            'manage-shift-changes' => [
                'default' => true,
                'group' => 'Actions',
                'label' => 'Decide shift changes (step 1)',
                'description' => 'Decide shift-change requests of their own department (step 1 - HR/Admin decide finally). The Shift Changes link itself stays visible.',
            ],
            // Department directory (Haroon, 2026-12-06): the accordion
            // of photo cards. A Head sees ONLY their own department.
            // Creating / editing / deleting departments stays admin-only.
            'view-department-cards' => [
                'default' => true,
                'group' => 'Main menu',
                'label' => 'Department directory (photo cards)',
                'description' => 'Open the Department Directory - each department row expands to show its employees as photo cards. A Head sees only their own department. Creating, editing or deleting departments stays admin-only.',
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
                'description' => 'Add employees, import them by CSV, and file a delete request (a second admin must still approve the delete - HR can never approve it). Turning it OFF hides the Add, Import and Delete buttons; HR keeps the read-only directory and editing existing records. Role and Status stay admin-only either way.',
            ],
        ],
        'it' => [
            'view-reports' => [
                'default' => false,
                'group' => 'Main menu',
                'label' => 'Reports - daily only',
                'description' => 'Opens the Daily Report showing only their own row - other employees are never shown. The monthly payroll report stays Admin/HR only - payroll is not an IT function - so the Reports menu link will refuse on the monthly page.',
            ],
            'view-department-employees' => [
                'default' => false,
                'group' => 'Main menu',
                'label' => 'Employees directory (read-only list)',
                'description' => 'Opens the Employees list. This toggle adds list access only - creating or deleting employees stays admin-only.',
            ],
            'view-leave-balances' => [
                'default' => false,
                'group' => 'More menu',
                'label' => 'Leave Balances (read-only)',
                'description' => 'See the leave balances list. Changing entitlements stays Admin/HR only.',
            ],
        ],
        'employee' => [
            'view-reports' => [
                'default' => false,
                'group' => 'Main menu',
                'label' => 'Reports - Daily Report + own monthly row',
                'description' => 'Opens the Daily Report showing only their own row - other employees are never shown. The monthly report opens too, but only their own row.',
            ],
            'view-department-employees' => [
                'default' => false,
                'group' => 'Main menu',
                'label' => 'Employees directory (read-only list)',
                'description' => 'See the Employees list. They can still open only their own record; creating, editing or deleting stays admin-only.',
            ],
            'view-leave-balances' => [
                'default' => false,
                'group' => 'More menu',
                'label' => 'Leave Balances (read-only)',
                'description' => 'See the leave balances list. Changing entitlements stays Admin/HR only.',
            ],
            'view-audit-log' => [
                'default' => false,
                'group' => 'More menu',
                'label' => 'Audit Trail (read-only)',
                'description' => 'See the append-only audit log. Nobody can edit or delete entries.',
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

    public static function forgetCache(): void
    {
        self::$cache = [];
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
     * @return array<string, bool> toggle key => granted
     */
    public static function effectiveValues(string $role): array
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
