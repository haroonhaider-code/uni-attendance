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
     * The login account's linked staff record (users.employee_id FK).
     * Null until linked — see DatabaseSeeder (haroon@uni.local ↔ 7044).
     */
    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Effective login role (the Gate authority): users.role first, then
     * the linked Employee.role (HR record), then 'employee'.
     */
    public function effectiveRole(): string
    {
        return $this->role ?? $this->employee?->role ?? 'employee';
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
