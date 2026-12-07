<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Delegation;
use App\Models\RolePermission;
use App\Models\RoleTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Role Rights page (Haroon, 2026-12-06, Phase 1 + Phase 2):
 * role-level permission toggles, super_admin only.
 *
 * One section per role (department_manager / hr / it / employee).
 * Each role shows only its own toggleable permissions, with the
 * current effective state (stored row, else today's default).
 * Saving writes role_permissions rows + one audit entry.
 *
 * Never here: the admin / super_admin roles (their rights are not
 * toggleable), the never-lockable features (Dashboard, My Record,
 * own requests, own profile/password, logout, notifications), and
 * the Role Rights page itself (it is the control panel - locking
 * it would strand the system with no way to unlock anything).
 *
 * The Reports toggle is labelled per role because its real effect
 * differs: for a Head / IT user it opens the Daily Report only
 * (the monthly payroll report refuses - hard controller check for
 * a Head, view-payroll exclusion for IT); for a plain employee the
 * monthly report opens too, but only their own row.
 */
class RoleRightsController extends Controller
{
    /** Role labels for the selector (same order as the page). */
    public const ROLE_LABELS = [
        'department_manager' => 'Department Head',
        'hr' => 'HR',
        'it' => 'IT',
        'employee' => 'Employee',
    ];

    public function index(Request $request): View
    {
        Gate::authorize('manage-role-rights');

        $role = $this->resolveRole($request);

        return view('role-rights.index', [
            'roles' => self::ROLE_LABELS,
            'role' => $role,
            'toggles' => RolePermission::toggleDefinitions($role),
            'values' => RolePermission::effectiveValues($role),
            // Acting Head delegations (Haroon, 2026-12-06, Phase 3):
            // every currently active delegation, for the overview.
            'delegations' => Delegation::activeList(),
            // Role templates (Haroon, 2026-12-06, Phase 3): managed
            // from this page (create / edit / delete).
            'templates' => RoleTemplate::with('creator')->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('manage-role-rights');

        $role = $this->resolveRole($request);
        $definitions = RolePermission::toggleDefinitions($role);

        // Checkboxes do not submit when unchecked - the form sends
        // a hidden 0 per toggle, but boolean() is the safe read
        // either way. Only keys in this role's definition are read,
        // so a tampered POST cannot invent a toggle.
        $grants = [];
        foreach (array_keys($definitions) as $key) {
            $grants[$key] = $request->boolean('permissions.'.$key);
        }

        $old = RolePermission::effectiveValues($role);
        RolePermission::setGrants($role, $grants);
        $new = RolePermission::effectiveValues($role);

        AuditLog::record('role_permissions.updated', $request->user(), ['role' => $role, 'permissions' => $old], ['role' => $role, 'permissions' => $new]);

        return back()->with('success', 'Role rights saved for '.(self::ROLE_LABELS[$role] ?? $role).' - applies to everyone with that role.');
    }

    /** ?role= must be one of the four roles; anything else falls back to Department Head. */
    protected function resolveRole(Request $request): string
    {
        $role = (string) $request->input('role', 'department_manager');

        return in_array($role, RolePermission::ROLES, true) ? $role : 'department_manager';
    }
}
