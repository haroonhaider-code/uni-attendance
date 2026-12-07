<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Per-user rights (Haroon, 2026-12-06): individual grants on top of
 * a user's role, edited only by super_admin on the user edit page.
 *
 * A tick ADDS a right the user does not have by role; it can never
 * remove a right the role already has (removal lives at role level,
 * in role_permissions - and an explicit role-level OFF beats a
 * per-user grant, see RolePermission::allowsForUser()). Default:
 * nothing ticked. Grants are per-user - ticking one IT user never
 * affects another.
 *
 * Checklist contents per role (plan §2 - derived from the gates,
 * only rights the role LACKS by default; admin / super_admin get
 * no checklist at all):
 *   employee: view-reports, view-department-employees,
 *     view-leave-balances, view-audit-log
 *   hr: none - HR's only toggleable right (add / remove
 *     employees) lives at role level on the Role Rights page,
 *     not per-user; the section shows but is empty by design
 *   it: reset-user-passwords, view-reports,
 *     view-department-employees, view-leave-balances
 *   department_manager: view-leave-balances, view-audit-log,
 *     view-holidays-nav, view-reports (daily only)
 *
 * The `view-reports` description differs per role (a Head / IT
 * user gets the daily report only; a plain employee also gets
 * their own row on the monthly report) - so labels live per
 * (role, permission) here, not in one shared list.
 */
class UserPermission extends Model
{
    protected $fillable = ['user_id', 'permission', 'granted', 'expires_at'];

    protected function casts(): array
    {
        return ['granted' => 'boolean', 'expires_at' => 'date'];
    }

    /** Roles that get a checklist section (admin / super_admin never). */
    public const ROLES = ['employee', 'hr', 'it', 'department_manager'];

    /**
     * Checklist items per role: permission => label + description.
     * Descriptions say what the grant REALLY does - including the
     * Reports trap (daily-only for Head/IT; the monthly payroll
     * report stays Admin/HR only).
     */
    public const CHECKLIST = [
        'employee' => [
            'view-reports' => [
                'label' => 'Reports - Daily Report + own monthly row',
                'description' => 'Opens the Daily Report showing only their own row - other employees are never shown. The monthly report opens too, but only their own row.',
            ],
            'view-department-employees' => [
                'label' => 'Employees directory (read-only list)',
                'description' => 'Opens the Employees list. They can still open only their own record; creating, editing or deleting stays admin-only.',
            ],
            'view-leave-balances' => [
                'label' => 'Leave Balances (read-only)',
                'description' => 'See the leave balances list. Changing entitlements stays Admin/HR only.',
            ],
            'view-audit-log' => [
                'label' => 'Audit Trail (read-only)',
                'description' => 'See the append-only audit log. Nobody can edit or delete entries.',
            ],
            // Department directory (Haroon, 2026-12-06): photo cards
            // for ALL departments - a per-user grant is the only way
            // a plain employee sees the directory (no role toggle).
            'view-department-cards' => [
                'label' => 'Department directory (photo cards, all departments)',
                'description' => 'Open the Department Directory - each department row expands to show its employees as photo cards. Read-only; creating, editing or deleting departments stays admin-only.',
            ],
        ],
        // hr: empty by design - HR's only toggleable right (add /
        // remove employees) lives at role level, so there is
        // nothing to add for one HR user.
        'hr' => [],
        'it' => [
            'reset-user-passwords' => [
                'label' => 'Reset passwords (employee accounts only)',
                'description' => 'Reset the password of a regular employee account. HR, IT, Department Head and admin accounts stay super_admin-only - this grant never covers them. Their own password is changed on the Update Password form, never here.',
            ],
            'view-reports' => [
                'label' => 'Reports - daily only',
                'description' => 'Opens the Daily Report showing only their own row - other employees are never shown. The monthly payroll report stays Admin/HR only - payroll is not an IT function.',
            ],
            'view-department-employees' => [
                'label' => 'Employees directory (read-only list)',
                'description' => 'Opens the Employees list. This grant adds list access only - creating or deleting employees stays admin-only.',
            ],
            'view-leave-balances' => [
                'label' => 'Leave Balances (read-only)',
                'description' => 'See the leave balances list. Changing entitlements stays Admin/HR only.',
            ],
            // Department directory (Haroon, 2026-12-06): photo cards
            // for ALL departments - a per-user grant is the only way
            // an IT user sees the directory (no role toggle).
            'view-department-cards' => [
                'label' => 'Department directory (photo cards, all departments)',
                'description' => 'Open the Department Directory - each department row expands to show its employees as photo cards. Read-only; creating, editing or deleting departments stays admin-only.',
            ],
        ],
        'department_manager' => [
            'view-leave-balances' => [
                'label' => 'Leave Balances (read-only)',
                'description' => 'See leave balances for their own department. Changing entitlements stays Admin/HR only.',
            ],
            'view-audit-log' => [
                'label' => 'Audit Trail (read-only)',
                'description' => 'See the append-only audit log. Nobody can edit or delete entries.',
            ],
            'view-holidays-nav' => [
                'label' => 'Holidays menu link',
                'description' => 'Shows the Holidays link in the menu. The holiday calendar page itself is open to every active login anyway - this only adds the link.',
            ],
            'view-reports' => [
                'label' => 'Reports - daily only',
                'description' => 'Opens the Daily Report for their own department(s) only - other departments are never shown. The monthly payroll report stays Admin/HR only - it will refuse with a message.',
            ],
        ],
    ];

    /** Per-request cache: "userId|permission" => bool. */
    protected static array $cache = [];

    public static function forgetCache(): void
    {
        self::$cache = [];
    }

    /** Checklist definitions for one role (the edit page renders these). */
    public static function checklistFor(string $role): array
    {
        return self::CHECKLIST[$role] ?? [];
    }

    /**
     * Does this user hold an individual grant? Default false.
     * Missing table / query failure also returns false - the nav
     * checks gates on every page, so a pre-migration install must
     * never 500.
     *
     * Time-bound grants (Haroon, 2026-12-06, Phase 3): a grant
     * with expires_at before today is INERT - the gate treats it
     * as not granted. No cleanup job deletes it; the row stays as
     * the record of what was granted and when it lapsed.
     */
    public static function isGranted(int $userId, string $permission): bool
    {
        $cacheKey = $userId.'|'.$permission;
        if (array_key_exists($cacheKey, self::$cache)) {
            return self::$cache[$cacheKey];
        }

        $granted = false;
        try {
            if (Schema::hasTable('user_permissions')) {
                $granted = (bool) static::query()
                    ->where('user_id', $userId)
                    ->where('permission', $permission)
                    ->where('granted', true)
                    ->where(function ($q) {
                        $q->whereNull('expires_at')
                            ->orWhereDate('expires_at', '>=', now()->toDateString());
                    })
                    ->exists();
            }
        } catch (\Throwable) {
            $granted = false;
        }

        self::$cache[$cacheKey] = $granted;

        return $granted;
    }

    /** Current grant values for a user (checklist keys => granted). */
    public static function grantsFor(int $userId, string $role): array
    {
        $values = [];
        foreach (self::checklistFor($role) as $permission => $meta) {
            $values[$permission] = self::isGranted($userId, $permission);
        }

        return $values;
    }

    /** Does this user hold ANY per-user grant (Users list tag)? Expired grants do not count. */
    public static function hasAnyGrant(int $userId): bool
    {
        try {
            if (! Schema::hasTable('user_permissions')) {
                return false;
            }

            return static::query()
                ->where('user_id', $userId)
                ->where('granted', true)
                ->where(function ($q) {
                    $q->whereNull('expires_at')
                        ->orWhereDate('expires_at', '>=', now()->toDateString());
                })
                ->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    /** User ids (from the given list) that hold any grant. Expired grants do not count. */
    public static function userIdsWithGrants(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        try {
            if (! Schema::hasTable('user_permissions')) {
                return [];
            }

            return static::query()
                ->whereIn('user_id', $userIds)
                ->where('granted', true)
                ->where(function ($q) {
                    $q->whereNull('expires_at')
                        ->orWhereDate('expires_at', '>=', now()->toDateString());
                })
                ->distinct()
                ->pluck('user_id')
                ->map(fn ($id) => (int) $id)
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * The expiry date shared by this user's currently granted rows
     * for the role (YYYY-MM-DD), or null when no granted row carries
     * one. The checklist form prefills its "expires on" field with
     * this; saving with a date applies it to every granted row.
     */
    public static function grantsExpiry(int $userId, string $role): ?string
    {
        try {
            if (! Schema::hasTable('user_permissions')) {
                return null;
            }

            $date = static::query()
                ->where('user_id', $userId)
                ->where('granted', true)
                ->whereIn('permission', array_keys(self::checklistFor($role)))
                ->whereNotNull('expires_at')
                ->orderBy('expires_at')
                ->value('expires_at');

            // Y-m-d, not the raw stored value: the `date` cast
            // serialises to a datetime string on SQLite
            // ('2026-12-13 00:00:00'), and the edit page prefills an
            // <input type="date"> with this - an invalid value would
            // show as EMPTY, and re-saving would silently CLEAR the
            // expiry (setGrants writes null when no date is posted).
            return $date === null ? null : Carbon::parse($date)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Save a user's checklist (one row per checklist key). Only
     * keys in the role's checklist are written - anything else in
     * $grants is ignored, so a tampered POST cannot invent a
     * grant. Revoking writes granted=false (a real row flip).
     *
     * Time-bound grants (Phase 3): $expiresAt (YYYY-MM-DD) is
     * written onto every row granted in this save; revoked rows
     * get NULL expiry. NULL expiry = never expires (the old
     * behaviour, unchanged when the form sends no date).
     */
    public static function setGrants(int $userId, string $role, array $grants, ?string $expiresAt = null): void
    {
        foreach (self::checklistFor($role) as $permission => $meta) {
            $granted = (bool) ($grants[$permission] ?? false);
            static::updateOrCreate(
                ['user_id' => $userId, 'permission' => $permission],
                ['granted' => $granted, 'expires_at' => $granted ? $expiresAt : null]
            );
        }
        // Stale grants (Haroon, 2026-12-06, Phase 3 - caught by
        // RoleTemplateTest): isGranted() has NO role check, so a row
        // from the user's OLD role keeps granting even after the
        // role changed (e.g. an IT reset grant surviving a move to
        // employee, or a template apply leaving an old checklist's
        // rows behind). A grant whose permission is not on the
        // CURRENT role's checklist can never be ticked again - drop
        // it. Admin / super_admin have no checklist at all, so a
        // promotion to admin clears every per-user grant.
        self::clearStaleGrants($userId, $role);
        self::forgetCache();
    }

    /** Delete this user's grant rows that the given role cannot hold. */
    public static function clearStaleGrants(int $userId, string $role): void
    {
        try {
            if (! Schema::hasTable('user_permissions')) {
                return;
            }

            static::query()
                ->where('user_id', $userId)
                ->whereNotIn('permission', array_keys(self::checklistFor($role)))
                ->delete();
        } catch (\Throwable) {
            // Pre-migration installs must never 500 on a role save.
        }
        self::forgetCache();
    }
}
