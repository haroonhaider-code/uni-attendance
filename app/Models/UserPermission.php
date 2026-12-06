<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Per-user rights (Haroon, 2026-12-06): individual grants on top of
 * a user's role, edited only by super_admin on the user edit page.
 *
 * A tick ADDS a right the user does not have by role; it can never
 * remove a right the role already has (removal lives at role level,
 * in role_permissions — and an explicit role-level OFF beats a
 * per-user grant, see RolePermission::allowsForUser()). Default:
 * nothing ticked. Grants are per-user — ticking one IT user never
 * affects another.
 *
 * Checklist contents per role (plan §2 — derived from the gates,
 * only rights the role LACKS by default; admin / super_admin get
 * no checklist at all):
 *   employee: view-reports, view-department-employees,
 *     view-leave-balances, view-audit-log
 *   hr: none — HR already holds every grantable right; the
 *     section shows but is empty by design
 *   it: reset-user-passwords, view-reports,
 *     view-department-employees, view-leave-balances
 *   department_manager: view-leave-balances, view-audit-log,
 *     view-holidays-nav, view-reports (daily only)
 *
 * The `view-reports` description differs per role (a Head / IT
 * user gets the daily report only; a plain employee also gets
 * their own row on the monthly report) — so labels live per
 * (role, permission) here, not in one shared list.
 */
class UserPermission extends Model
{
    protected $fillable = ['user_id', 'permission', 'granted'];

    protected function casts(): array
    {
        return ['granted' => 'boolean'];
    }

    /** Roles that get a checklist section (admin / super_admin never). */
    public const ROLES = ['employee', 'hr', 'it', 'department_manager'];

    /**
     * Checklist items per role: permission => label + description.
     * Descriptions say what the grant REALLY does — including the
     * Reports trap (daily-only for Head/IT; the monthly payroll
     * report stays Admin/HR only).
     */
    public const CHECKLIST = [
        'employee' => [
            'view-reports' => [
                'label' => 'Reports — Daily Report + own monthly row',
                'description' => 'Opens the Daily Report — it names EVERY employee (present / late / absent), all departments. The monthly report opens too, but only their own row. Grant this only to people who should see everyone\u2019s attendance.',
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
        ],
        // hr: empty by design — HR already holds every grantable
        // right, so there is nothing to add for one HR user.
        'hr' => [],
        'it' => [
            'reset-user-passwords' => [
                'label' => 'Reset passwords (employee accounts only)',
                'description' => 'Reset the password of a regular employee account. HR, IT, Department Head and admin accounts stay super_admin-only — this grant never covers them. Their own password is changed on the Update Password form, never here.',
            ],
            'view-reports' => [
                'label' => 'Reports — daily only',
                'description' => 'Opens the Daily Report (every employee, all departments, one day). The monthly payroll report stays Admin/HR only — payroll is not an IT function.',
            ],
            'view-department-employees' => [
                'label' => 'Employees directory (read-only list)',
                'description' => 'Opens the Employees list. This grant adds list access only — creating or deleting employees stays admin-only.',
            ],
            'view-leave-balances' => [
                'label' => 'Leave Balances (read-only)',
                'description' => 'See the leave balances list. Changing entitlements stays Admin/HR only.',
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
                'description' => 'Shows the Holidays link in the menu. The holiday calendar page itself is open to every active login anyway — this only adds the link.',
            ],
            'view-reports' => [
                'label' => 'Reports — daily only',
                'description' => 'Opens the Daily Report (every employee, all departments, one day). The monthly payroll report stays Admin/HR only — it will refuse with a message.',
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
     * Missing table / query failure also returns false — the nav
     * checks gates on every page, so a pre-migration install must
     * never 500.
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
                    ->value('granted');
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

    /** Does this user hold ANY per-user grant (Users list tag)? */
    public static function hasAnyGrant(int $userId): bool
    {
        try {
            if (! Schema::hasTable('user_permissions')) {
                return false;
            }

            return static::query()
                ->where('user_id', $userId)
                ->where('granted', true)
                ->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    /** User ids (from the given list) that hold any grant. */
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
                ->distinct()
                ->pluck('user_id')
                ->map(fn ($id) => (int) $id)
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Save a user's checklist (one row per checklist key). Only
     * keys in the role's checklist are written — anything else in
     * $grants is ignored, so a tampered POST cannot invent a
     * grant. Revoking writes granted=false (a real row flip).
     */
    public static function setGrants(int $userId, string $role, array $grants): void
    {
        foreach (self::checklistFor($role) as $permission => $meta) {
            static::updateOrCreate(
                ['user_id' => $userId, 'permission' => $permission],
                ['granted' => (bool) ($grants[$permission] ?? false)]
            );
        }
        self::forgetCache();
    }
}
