<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'employee_id', 'role'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Belt-and-braces alongside the #[Fillable] attribute above: the
     * seeder / make-admin command write users.role, and mass-assignment
     * must never silently drop it (a dropped role write was part of the
     * Dec 2026 403 bug — the admin stayed 'employee').
     */
    protected $fillable = ['name', 'email', 'password', 'employee_id', 'role'];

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
        $rank = ['employee' => 0, 'hr' => 1, 'it' => 1, 'admin' => 2, 'super_admin' => 3];
        $best = 'employee';

        foreach (array_filter([$this->role, $this->employee?->role]) as $role) {
            if (($rank[$role] ?? 0) > ($rank[$best] ?? 0)) {
                $best = $role;
            }
        }

        return $best;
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

    public function isIt(): bool
    {
        return $this->effectiveRole() === 'it';
    }

    /**
     * Normalise the role on write: an unknown role string becomes
     * 'employee' instead of silently failing every gate (Panel
     * Round 2, P2 #5 — plain-string role with no check). The
     * canonical list is employee, hr, it, admin, super_admin.
     */
    public function setRoleAttribute($value): void
    {
        $allowed = ['employee', 'hr', 'it', 'admin', 'super_admin'];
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
