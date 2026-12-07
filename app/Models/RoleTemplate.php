<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Role templates (Haroon, 2026-12-06, Phase 3): one-click presets
 * for a role's rights. super_admin creates/edits them on the Role
 * Rights page; applying one to a user sets that user's role and
 * grants in one click.
 *
 * `rights` is JSON: `role` = role-level toggles for the template's
 * role (same keys as role_permissions) and `user` = per-user grant
 * names for that role (same keys as the user_permissions
 * checklist). Applying a template writes BOTH layers, so it is a
 * complete preset for the role - the role-level part sets the
 * toggles for EVERYONE with that role (that is what role-level
 * means), and the per-user part replaces this user's extra rights
 * with the template's. The apply form says so plainly.
 */
class RoleTemplate extends Model
{
    protected $fillable = [
        'name',
        'role',
        'description',
        'rights',
        'created_by',
    ];

    protected $casts = [
        'rights' => 'array',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Role-level toggles stored in this template (key => bool). */
    public function roleRights(): array
    {
        $rights = $this->rights ?? [];

        return is_array($rights['role'] ?? null) ? $rights['role'] : [];
    }

    /** Per-user grant names stored in this template. */
    public function userGrants(): array
    {
        $rights = $this->rights ?? [];
        $grants = $rights['user'] ?? [];

        return is_array($grants) ? array_values($grants) : [];
    }

    /**
     * Apply to a user: set the role (user record + linked employee
     * record, kept in sync like UserController::update does), write
     * the role-level toggles for that role, and replace the user's
     * extra rights with the template's grants. Audited.
     */
    public function applyTo(User $user, User $actor): void
    {
        \Illuminate\Support\Facades\DB::transaction(function () use ($user, $actor) {
            $oldRole = $user->effectiveRole();

            // Role is not mass-assignable - explicit assignment only.
            $user->role = $this->role;
            $user->save();
            if ($user->employee) {
                $user->employee->role = $this->role;
                $user->employee->save();
            }

            // Role-level layer: the template's toggles become the
            // role's toggles (missing keys read as OFF by setGrants
            // - the form always posts every key for the role, so a
            // saved template is complete by construction).
            $toggles = [];
            foreach (RolePermission::toggleDefinitions($this->role) as $key => $meta) {
                $toggles[$key] = (bool) ($this->roleRights()[$key] ?? false);
            }
            RolePermission::setGrants($this->role, $toggles);

            // Per-user layer: the template's grants replace this
            // user's checklist for the new role.
            // M-10 (2026-12-07): template apply pehle expiry
            // khamoshi se saaf kar deta tha (setGrants ko null
            // milta tha) - delegation se lagi time-bound expiry
            // khatam ho jati thi aur grant hamesha ke liye on ho
            // jata tha. Ab maujooda expiry pehle parh kar wahi
            // wapas likhte hain; koi expiry na ho to null hi
            // rehta hai (kabhi expire nahi - purana behaviour).
            // Note: yeh naye role ki checklist ki expiry hai -
            // role badalne par purane role ki expiry sath nahi
            // aati (stale grants waise bhi clearStaleGrants se
            // delete hote hain).
            $existingExpiry = UserPermission::grantsExpiry((int) $user->id, $this->role);
            $grants = [];
            foreach (UserPermission::checklistFor($this->role) as $permission => $meta) {
                $grants[$permission] = in_array($permission, $this->userGrants(), true);
            }
            UserPermission::setGrants((int) $user->id, $this->role, $grants, $existingExpiry);

            AuditLog::record('role_template.applied', $user, [
                'role' => $oldRole,
                'template' => $this->name,
            ], [
                'role' => $this->role,
                'template' => $this->name,
                'applied_by' => $actor->email,
                'role_rights' => $toggles,
                'user_grants' => $this->userGrants(),
            ]);
        });
    }
}
