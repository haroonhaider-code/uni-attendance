<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'employee_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Round 5 P0 #3: 'role' is DELIBERATELY NOT mass-assignable — not
     * in #[Fillable] above, not here. The old comment claimed role
     * must "never silently drop" from mass-assignment; that was the
     * latent privilege-escalation hole (any future
     * $user->fill($request->all()) could escalate a role). Role is
     * set ONLY by explicit assignment: DatabaseSeeder / MakeAdmin
     * (query builder) and EmployeeController::syncLinkedUserRole()
     * ($user->role = ...; $user->save()). The Dec 2026 403 bug is NOT
     * reintroduced by this: the seeder and make-admin still write the
     * role explicitly, and effectiveRole() still takes the higher of
     * users.role / Employee.role.
     */
    protected $fillable = ['name', 'email', 'password', 'employee_id'];

    /**
     * The login account's linked staff record (users.employee_id FK).
     * Null until linked — see DatabaseSeeder (haroon@uni.local ↔ 7044).
     */
    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Effective login role (the Gate authority). FIX (403 bug, Dec 2026):
     * users.role used to WIN over the linked Employee.role via `??`, so a
     * user whose users.role was the migration default 'employee' stayed a
     * plain employee even though Employee 7044 is 'admin' — every Gate
     * (manage-departments etc.) denied them with 403. Now the HIGHER of
     * the two roles wins: if either record says admin/super_admin, the
     * login is an admin. Demoting still works only when BOTH are lowered
     * (see EmployeeController::syncUserRole).
     */
    public function effectiveRole(): string
    {
        // v5 PROFESSIONAL (Senior): hr and it are real roles. Rank is
        // employee 0, hr/it 1, admin 2, super_admin 3. Unknown values
        // rank 0, so a typo role can never gain access.
        // Department Manager (2026-12-03, Haroon — replaces the
        // cancelled HR Manager idea: this is a different role, a
        // per-department head, NOT global HR): rank 1, with hr/it,
        // below admin. Scoped to ONE department via
        // managedDepartmentId() — never all departments.
        $rank = ['employee' => 0, 'hr' => 1, 'it' => 1, 'department_manager' => 1, 'admin' => 2, 'super_admin' => 3];
        $best = 'employee';

        foreach (array_filter([$this->role, $this->employee?->role]) as $role) {
            if (($rank[$role] ?? 0) > ($rank[$best] ?? 0)) {
                $best = $role;
            }
        }

        return $best;
    }

    /**
     * Round 5 P1 #12: is this login account active? A deactivated
     * employee (is_active = false) must not be able to log in, and
     * every Gate must deny them. An UNLINKED login has no employee
     * record, so it counts as active (there is nothing to deactivate).
     */
    public function isActiveAccount(): bool
    {
        $employee = $this->employee;

        return $employee === null || (bool) $employee->is_active;
    }

    public function isAdmin(): bool
    {
        return in_array($this->effectiveRole(), ['admin', 'super_admin'], true);
    }

    public function isSuperAdmin(): bool
    {
        return $this->effectiveRole() === 'super_admin';
    }

    public function isHr(): bool
    {
        return $this->effectiveRole() === 'hr';
    }

    /**
     * Department Manager (2026-12-03): head of ONE department
     * (e.g. IT Manager, Computing Labs Head). Display label is
     * "Department Manager / Department Head" — one value only,
     * the display label covers both titles.
     * Distinct from global HR ('hr'): a department manager sees
     * ONLY their own department, never all departments.
     */
    public function isDepartmentManager(): bool
    {
        return $this->effectiveRole() === 'department_manager';
    }

    /**
     * The department a department manager manages: the linked
     * employee record's department_id. Null when the login is not
     * linked to an employee (then every department-scoped query
     * returns nothing — never all departments by default).
     */
    public function managedDepartmentId(): ?int
    {
        $id = $this->employee?->department_id;

        return $id === null ? null : (int) $id;
    }

    /**
     * HR Fix (Team A, 2026-12-03): HR manages leaves alongside admin.
     * HR must be able to see and decide other employees' leaves, not
     * just their own. Admins keep everything; a deactivated account
     * manages nothing (same active-account rule as every Gate).
     */
    public function canManageLeaves(): bool
    {
        // Department manager included — but ONLY for their own
        // department: LeaveController::authorizeLeaveAccess() and
        // authorizeDepartmentDecision() enforce the department scope
        // (other-department leaves 403), so this gate alone never
        // grants cross-department decisions.
        return $this->isActiveAccount() && ($this->isAdmin() || $this->isHr() || $this->isDepartmentManager());
    }

    public function isIt(): bool
    {
        return $this->effectiveRole() === 'it';
    }

    /**
     * Normalise the role on write: an unknown role string becomes
     * 'employee' instead of silently failing every gate (Panel
     * Round 2, P2 #5 — plain-string role with no check). The
     * canonical list is employee, hr, it, department_manager,
     * admin, super_admin.
     */
    public function setRoleAttribute($value): void
    {
        $allowed = ['employee', 'hr', 'it', 'department_manager', 'admin', 'super_admin'];
        $this->attributes['role'] = in_array($value, $allowed, true) ? $value : 'employee';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
