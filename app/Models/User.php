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
     * Belt-and-braces alongside the #[Fillable] attribute above.
     * `role` is deliberately NOT fillable (Panel Round 3, P4): a login
     * role is a privilege and must never be set by mass-assignment
     * (e.g. a crafted request). The seeder, app:make-admin and
     * EmployeeController::syncLinkedUserRole() write it by explicit
     * assignment ($user->role = ...; $user->save()) instead.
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
        $rank = ['employee' => 0, 'admin' => 1, 'super_admin' => 2];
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

    /**
     * How many DISTINCT people are super_admin anywhere in the system?
     * A person counts once even if both records say super_admin: the
     * Employee.role super_admins, plus the users.role super_admins
     * whose linked employee is NOT already counted (plus unlinked
     * super_admin logins). Used by the last-super_admin guards
     * (EmployeeController, ProfileController). effectiveRole() takes the
     * higher of the two roles, so both sides must be counted.
     */
    public static function countSuperAdmins(): int
    {
        $employeeIds = Employee::where('role', 'super_admin')->pluck('id');
        $count = $employeeIds->count();

        $count += static::where('role', 'super_admin')
            ->where(function ($query) use ($employeeIds) {
                $query->whereNull('employee_id')
                    ->orWhereNotIn('employee_id', $employeeIds);
            })
            ->count();

        return $count;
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
