<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
// NOTE (Master Report 7, Team 4 P1-2): MustVerifyEmail stays OFF
// deliberately - email verification is unenforced until Haroon picks
// an SMTP provider (DEPLOY.md, "Deferred: SMTP go-live"). No mail
// can be sent today (MAIL_MAILER=log), so a `verified` middleware
// would lock every existing login out with no way to verify. Until
// SMTP is decided, the lock on the email-change path is the
// current_password check in ProfileUpdateRequest - an email change
// without the account password is refused.
use App\Services\ProfilePhotoService;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'employee_id', 'photo_path', 'email_notifications'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'session_version'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Round 5 P0 #3: 'role' is DELIBERATELY NOT mass-assignable - not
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
    // Round 6 P1: 'email_notifications' was validated + rendered but NOT
    // fillable, so ProfileController::update()->fill(validated) silently
    // dropped it on every save. It is a plain preference (not a role),
    // so it belongs in $fillable with a boolean cast.
    // Integration review (2026-12-15): fillable sirf #[Fillable] attribute
    // mein hai - duplicate $fillable property hata di, do jagah list drift
    // ho sakti thi.

    // G3 (Haroon, 2026-12-06): naye user ki email_notifications
    // default ON - warna alerts "dead by default" rehte hain
    // (AlertMailer recipient ko is par filter karta hai, aur SMTP
    // on hone ke baad bhi kisi ko email nahi jati). Koi user apni
    // Profile se ise kabhi bhi OFF kar sakta hai; migration
    // 2026_12_06_000012 maujooda Admin/HR/IT ko ON karti hai.
    protected $attributes = ['email_notifications' => true];

    /**
     * Profile photo (My Record check, 2026-12-04): the method the
     * Profile page calls ($user->photoUrl()) did NOT exist on this
     * model, so /profile 500'd. Plain profile picture only - never
     * a fingerprint/biometric image. Falls back to the linked
     * employee record's photo, so whichever side was uploaded from,
     * both show the same picture.
     */
    public function photoUrl(): ?string
    {
        return ProfilePhotoService::url($this->photo_path ?? $this->employee?->photo_path);
    }

    /**
     * The login account's linked staff record (users.employee_id FK).
     * Null until linked - see DatabaseSeeder (haroon@uni.local ↔ 7044).
     */
    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Effective login role (the Gate authority). FIX (403 bug, Dec 2026):
     * users.role used to WIN over the linked Employee.role via `??`, so a
     * user whose users.role was the migration default 'employee' stayed a
     * plain employee even though Employee 7044 is 'admin' - every Gate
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
        // Department Manager (2026-12-03, Haroon - replaces the
        // cancelled HR Manager idea: this is a different role, a
        // per-department head, NOT global HR): rank 1, with hr/it,
        // below admin. Scoped to ONE department via
        // managedDepartmentId() - never all departments.
        // RANK-1 TIE RULE (Round 6, Panel Round 5 note - regression
        // rule, do not change silently): hr, it and department_manager
        // all rank 1, and the two role sources (users.role, linked
        // Employee.role) can disagree. The tie is broken by SOURCE
        // ORDER, not by record order: users.role is checked FIRST and
        // wins every rank-1 tie, because '>' keeps the first role that
        // reaches a rank. So a login whose users.role is 'hr' and whose
        // employee record says 'department_manager' is HR (global
        // scope), never a manager; syncLinkedUserRole() exists precisely
        // to stop the two records drifting into a tie in the first
        // place. If the two sources ever disagree, fix the drift (run
        // the sync), do not change this order.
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
     * "Department Manager / Department Head" - one value only,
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
     * returns nothing - never all departments by default).
     */
    public function managedDepartmentId(): ?int
    {
        $id = $this->employee?->department_id;

        return $id === null ? null : (int) $id;
    }

    /**
     * Acting Head / temporary delegation (Haroon, 2026-12-06,
     * Phase 3): department ids this user currently heads through
     * an ACTIVE delegation (not revoked, expiry date not passed).
     * Enforced at the gate check - an expired delegation simply
     * stops appearing here, so the rights stop with it.
     */
    public function activeDelegationDepartmentIds(): array
    {
        return Delegation::activeDepartmentIdsCached((int) $this->id);
    }

    public function hasActiveDelegation(): bool
    {
        return $this->activeDelegationDepartmentIds() !== [];
    }

    /** Is this user currently acting Head for this department? */
    public function isActingHeadFor(int $departmentId): bool
    {
        return in_array($departmentId, $this->activeDelegationDepartmentIds(), true);
    }

    /**
     * Every department this user heads right now: their own
     * department as a real Department Head, plus every department
     * they are delegated to act for. [] for everyone else (fail
     * closed - never all departments).
     */
    public function headDepartmentIds(): array
    {
        $ids = $this->activeDelegationDepartmentIds();
        if ($this->isDepartmentManager() && $this->managedDepartmentId() !== null) {
            $ids[] = $this->managedDepartmentId();
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /** Real Head of this department, or acting Head for it. */
    public function isHeadForDepartment(int $departmentId): bool
    {
        return in_array($departmentId, $this->headDepartmentIds(), true);
    }

    /**
     * DEPARTMENT MANAGER scope helpers (Team E follow-up, 2026-12-03).
     * All built on managedDepartmentId() - the linked employee
     * record's department. No link / no department = empty / false
     * (fail closed, never all departments).
     */
    public function departmentEmployeeIds(): array
    {
        $deptId = $this->managedDepartmentId();
        if (! $this->isDepartmentManager() || $deptId === null) {
            return [];
        }

        return Employee::where('department_id', $deptId)->pluck('id')->all();
    }

    /** Employee-code strings (employees.employee_id) of the own department - for punch scoping. */
    public function departmentEmployeeCodes(): array
    {
        $deptId = $this->managedDepartmentId();
        if (! $this->isDepartmentManager() || $deptId === null) {
            return [];
        }

        return Employee::where('department_id', $deptId)->pluck('employee_id')->all();
    }

    /**
     * May this login VIEW this employee record? Admin: any record.
     * Department Manager / acting Head: only employees of a
     * department they head. Everyone else: never (own-record
     * access is a separate check in
     * EmployeeController::authorizeEmployeeAccess).
     */
    public function canViewDepartmentEmployee(Employee $employee): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        return $employee->department_id !== null
            && $this->isHeadForDepartment((int) $employee->department_id);
    }

    /**
     * May this login DECIDE this leave (approve/reject/cancel)? Admin:
     * any leave. Department Manager / acting Head: only leaves of
     * employees in a department they head. This is the SCOPE check
     * - the 'approve-leaves' Gate only grants the capability, never
     * the scope (see LeaveController::authorizeDepartmentDecision).
     */
    public function canManageDepartmentLeave(Leave $leave): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        $leaveDeptId = $leave->employee?->department_id;

        return $leaveDeptId !== null
            && $this->isHeadForDepartment((int) $leaveDeptId);
    }

    /**
     * HR Fix (Team A, 2026-12-03): HR manages leaves alongside admin.
     * HR must be able to see and decide other employees' leaves, not
     * just their own. Admins keep everything; a deactivated account
     * manages nothing (same active-account rule as every Gate).
     */
    public function canManageLeaves(): bool
    {
        // Department manager included - but ONLY for their own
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
     * Normalise the role on write. Round 3 (Team 2 P2): an unknown role
     * string used to SILENTLY become 'employee' - a typo in a role
     * write vanished without a trace. Now it fails loudly instead:
     * every role write goes through a validated form (in: rule) or the
     * query builder, so an unknown value here is always a bug, never
     * user input. The canonical list is employee, hr, it,
     * department_manager, admin, super_admin.
     */
    public function setRoleAttribute($value): void
    {
        $allowed = ['employee', 'hr', 'it', 'department_manager', 'admin', 'super_admin'];
        if (! in_array($value, $allowed, true)) {
            throw new \InvalidArgumentException("Unknown role '{$value}'. Expected one of: ".implode(', ', $allowed).'.');
        }
        $this->attributes['role'] = $value;
    }

    /**
     * Saari sessions khatam karo, har driver par (Team 2, 2026-12-15).
     *
     * session_version barhao: purani session agli request par
     * EnsureSessionVersion middleware se logout ho jati hai,
     * SESSION_DRIVER database ho, redis ho ya file. Sirf sessions
     * table delete karna redis/file par kuch NAHI karta tha.
     * remember_token bhi rotate hota hai taake remember-me cookie
     * bhi mar jaye. Database driver ho to rows bhi saaf kar do,
     * taake woh foran ghayab hon, agli request ka intezar na ho.
     *
     * $exceptSessionId woh session hai jo zinda rehni hai (apna
     * password khud badalne wala). Caller us session mein naya
     * version khud likhta hai, warna woh bhi logout ho jati hai.
     * Yeh method password ya role NAHI badalta, sirf sessions
     * marti hai.
     */
    public function invalidateAllSessions(?string $exceptSessionId = null): void
    {
        $this->increment('session_version');
        $this->forceFill(['remember_token' => \Illuminate\Support\Str::random(60)])->save();

        $query = \Illuminate\Support\Facades\DB::table('sessions')->where('user_id', $this->id);
        if ($exceptSessionId !== null) {
            $query->where('id', '!=', $exceptSessionId);
        }
        $query->delete();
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
            // Round 5 fix (live-test failure #1 root cause): users.employee_id
            // is a foreignId integer, but without a cast it can arrive as a
            // string from one hydration path and an int from another - and
            // every strict === owner check in the controllers/views then
            // silently fails. Cast it, so the type can never diverge again
            // (the comparisons themselves are ALSO int-cast, belt and braces).
            'employee_id' => 'integer',
            'email_notifications' => 'boolean',
            // Guard roster (2026-12-06): section toggles ki pasand
            // (JSON) - fillable NAHI hai, sirf explicit assignment
            // se set hoti hai (SecurityRosterController).
            'roster_preferences' => 'array',
            // Must-change-password (audit Q3, 2026-12-05): Admin ke
            // banaye hue naye user ki pehli login par password badalna
            // lazmi hai. Flag fillable NAHI hai (role ki tarah) - sirf
            // explicit assignment se set/clear hota hai, kabhi
            // mass-assignment se nahi.
            'must_change_password' => 'boolean',
            // Two-factor (Haroon, 2026-12-06 - A1): secret + recovery
            // codes encrypted at rest (APP_KEY); confirmed_at batata
            // hai ke enrolment mukammal hui. Koi bhi field fillable
            // NAHI hai - sirf TwoFactorService explicit assignment
            // se set karta hai.
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            // R10 (red team, 2026-12-09): aakhri istemal hone wala
            // TOTP code + waqt - dobara istemal rokne ke liye. Yeh
            // bhi fillable NAHI hai, sirf TwoFactorService likhta hai.
            'two_factor_last_used_at' => 'datetime',
            'two_factor_last_used_timestep' => 'integer',
            'session_version' => 'integer',
        ];
    }
}
