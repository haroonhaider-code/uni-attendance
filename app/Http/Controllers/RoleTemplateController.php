<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\RolePermission;
use App\Models\RoleTemplate;
use App\Models\User;
use App\Models\UserPermission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Role templates (Haroon, 2026-12-06, Phase 3): one-click presets
 * for a role's rights. super_admin only (gate
 * `manage-role-templates`) — creating, editing, deleting and
 * applying.
 *
 * A template stores BOTH layers for its role: role-level toggles
 * (same keys as role_permissions) and per-user grants (same keys
 * as the user_permissions checklist). Applying a template to a
 * user sets their role, writes the role-level toggles for that
 * role (so they apply to EVERYONE with the role — that is what
 * role-level means), and replaces that user's extra rights with
 * the template's grants. The apply form says so plainly.
 *
 * Templates are managed on the Role Rights page; applying happens
 * from the user edit page.
 */
class RoleTemplateController extends Controller
{
    /** The template form on the Role Rights page (new template). */
    public function create(Request $request): View
    {
        Gate::authorize('manage-role-templates');

        $role = $this->resolveRole($request);

        return view('role-rights.template-form', [
            'template' => null,
            'role' => $role,
            'toggles' => RolePermission::toggleDefinitions($role),
            'checklist' => UserPermission::checklistFor($role),
            'roles' => RoleRightsController::ROLE_LABELS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage-role-templates');

        $role = $this->resolveRole($request);
        $data = $this->validateTemplate($request, $role);

        $template = RoleTemplate::create([
            'name' => $data['name'],
            'role' => $role,
            'description' => $data['description'],
            'rights' => ['role' => $data['role_rights'], 'user' => $data['user_grants']],
            'created_by' => $request->user()->id,
        ]);
        AuditLog::record('role_template.created', $template, null, [
            'name' => $template->name, 'role' => $role, 'rights' => $template->rights,
        ]);

        return redirect()->route('role-rights.index')
            ->with('success', 'Template "'.$template->name.'" created.');
    }

    /** The template form on the Role Rights page (edit template). */
    public function edit(Request $request, RoleTemplate $template): View
    {
        Gate::authorize('manage-role-templates');

        $role = $template->role;

        return view('role-rights.template-form', [
            'template' => $template,
            'role' => $role,
            'toggles' => RolePermission::toggleDefinitions($role),
            'checklist' => UserPermission::checklistFor($role),
            'roles' => RoleRightsController::ROLE_LABELS,
        ]);
    }

    public function update(Request $request, RoleTemplate $template): RedirectResponse
    {
        Gate::authorize('manage-role-templates');

        $role = $template->role;
        $data = $this->validateTemplate($request, $role, $template->id);

        $old = $template->rights;
        $template->update([
            'name' => $data['name'],
            'description' => $data['description'],
            'rights' => ['role' => $data['role_rights'], 'user' => $data['user_grants']],
        ]);
        AuditLog::record('role_template.updated', $template, ['rights' => $old], [
            'name' => $template->name, 'rights' => $template->rights,
        ]);

        return redirect()->route('role-rights.index')
            ->with('success', 'Template "'.$template->name.'" updated.');
    }

    public function destroy(RoleTemplate $template): RedirectResponse
    {
        Gate::authorize('manage-role-templates');

        $name = $template->name;
        $template->delete();
        AuditLog::record('role_template.deleted', null, ['name' => $name, 'role' => $template->role], null);

        return redirect()->route('role-rights.index')
            ->with('success', 'Template "'.$name.'" deleted.');
    }

    /**
     * Apply a template to a user (from the user edit page).
     * Refuses admin / super_admin targets — a template is a
     * preset for a non-admin role, and applying one would demote
     * an admin. The model writes both layers + audits.
     */
    public function apply(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('manage-role-templates');

        $data = $request->validate([
            'template_id' => 'required|integer|exists:role_templates,id',
        ]);

        if ($user->isAdmin()) {
            return back()->withErrors(['template' => 'Templates are for non-admin roles — an admin or super_admin login cannot take a template (change their role on the edit form instead).']);
        }

        $template = RoleTemplate::findOrFail($data['template_id']);
        $template->applyTo($user, $request->user());

        return redirect()->route('users.edit', $user)
            ->with('success', 'Template "'.$template->name.'" applied to '.$user->email.' — role is now '.(RoleRightsController::ROLE_LABELS[$template->role] ?? $template->role).', extra rights replaced with the template\u2019s grants, and the role-level rights for that role set to the template\u2019s values.');
    }

    /** ?role= must be one of the four roles; anything else falls back to Department Head. */
    protected function resolveRole(Request $request): string
    {
        $role = (string) $request->input('role', 'department_manager');

        return in_array($role, RolePermission::ROLES, true) ? $role : 'department_manager';
    }

    /**
     * Validate the template form. Only keys in the role's toggle
     * definition / checklist are read, so a tampered POST cannot
     * invent a right. Checkboxes do not submit when unchecked —
     * the form sends a hidden 0 per key, but boolean() is the
     * safe read either way.
     */
    protected function validateTemplate(Request $request, string $role, ?int $ignoreId = null): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:255|unique:role_templates,name'.($ignoreId !== null ? ','.$ignoreId : ''),
            'description' => 'nullable|string|max:1000',
        ]);

        $roleRights = [];
        foreach (array_keys(RolePermission::toggleDefinitions($role)) as $key) {
            $roleRights[$key] = $request->boolean('role_rights.'.$key);
        }
        $userGrants = [];
        foreach (array_keys(UserPermission::checklistFor($role)) as $permission) {
            if ($request->boolean('user_grants.'.$permission)) {
                $userGrants[] = $permission;
            }
        }

        return [
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'role_rights' => $roleRights,
            'user_grants' => $userGrants,
        ];
    }
}
