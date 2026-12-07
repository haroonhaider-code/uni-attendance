<?php

namespace App\Models;

use App\Casts\LegacyEncrypted;
use App\Services\ProfilePhotoService;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Employee extends Model
{
    // Round 6 (Panel Round 5 minor): 'role' is NOT mass-assignable
    // any more - same rule as User::$fillable (Round 5 P0 #3). The
    // role is the privilege itself, so it is set only by explicit
    // assignment in EmployeeController::store()/update() (and by the
    // query builder in DatabaseSeeder / MakeAdmin), never through
    // create()/update() data - a mass-assignment write would silently
    // drop it now, exactly like users.role did before its fix.
    protected $fillable = [
        'employee_id',
        'name',
        'designation',
        'specialization',
        'date_of_birth',
        'category',
        'email',
        'department_id',
        'shift_id',
        // Guard roster (2026-12-06): week-alternating rotation -
        // anchor Monday (Week A) + alternate shift (Week B).
        'rotation_anchor_date',
        'alternate_shift_id',
        // Schedule (2026-12-05): employee ka weekly off-days
        // override (JSON, ISO 1-7). NULL = shift ke off days.
        // Sirf weekly pattern par lagta hai.
        'off_days',
        // Per-employee auto check-out (Haroon, 2026-12-06):
        // NULL = shift ke peeche chalo (ON jaisa), false =
        // kabhi auto check-out nahi.
        'auto_checkout_enabled',
        'campus',
        'is_active',
        'joining_date',
        'photo_path',
        // Biometric consent (Haroon, 2026-12-06 - E1): Admin/HR
        // form se set hoti hai; timestamp controller set karta hai.
        'biometric_consent',
        'biometric_consent_at',
    ];

    /**
     * Profile photo (Haroon, 2026-12-04): a plain profile picture,
     * NOT a fingerprint/biometric image. Public URL, or null when no
     * photo is set (views fall back to initials). Falls back to the
     * linked login's photo - the two are kept in sync, so whichever
     * side was uploaded from, both show the same picture.
     */
    public function photoUrl(): ?string
    {
        return ProfilePhotoService::url($this->photo_path ?? $this->user?->photo_path);
    }

    /**
     * Biometric consent (Haroon, 2026-12-06 - E1): kya employee ne
     * fingerprint istemal karne ki razamandi di hai? ADMS ingestion
     * ko punch accept karne se PEHLE yeh check karna hai - bina
     * consent ke punch reject hona chahiye (GDPR Art. 9 / PECA
     * reference). Enforcement ADMS branch mein hai; yeh method wohi
     * hook hai jise ingestion call karta hai.
     */
    public function hasBiometricConsent(): bool
    {
        return (bool) $this->biometric_consent;
    }

    /** Leaver checklist (Haroon, 2026-12-06 - E2). */
    public function leaverChecklist(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(LeaverChecklist::class);
    }

    // TEAM 2 FIX (full retest 2026-12-03): is_active was returned as
    // int/string (1/0) instead of bool - DashboardController and gates do
    // strict-ish truthiness checks on it (Employee::where('is_active',
    // true)). Cast added; no column change.
    protected $casts = [
        'is_active' => 'boolean',
        // Master Report 8 P1-22: department_id / shift_id are
        // foreign keys - integer casts, so strict comparisons and
        // JSON output never see them as strings (PostgreSQL PDO
        // returns ids as strings).
        'department_id' => 'integer',
        'shift_id' => 'integer',
        // Schedule (2026-12-05): off_days JSON list (ISO 1-7).
        'off_days' => 'array',
        // Guard roster (2026-12-06): Week A anchor (date) +
        // alternate shift id (Week B ki shift).
        'rotation_anchor_date' => 'date',
        'alternate_shift_id' => 'integer',
        // Biometric consent (Haroon, 2026-12-06 - E1).
        'biometric_consent' => 'boolean',
        'biometric_consent_at' => 'datetime',
    ];

    /**
     * Schedule (2026-12-05): is employee ke effective weekly off
     * days - override ho to woh, warna shift, warna Sat+Sun.
     * (Rotating shift par ye list use nahi hoti - off din cycle
     * se nikalta hai, dekho WorkSchedule::isOffDay().)
     */
    public function effectiveOffDays(): array
    {
        return \App\Services\WorkSchedule::offDaysFor($this);
    }

    /**
     * Per-employee auto check-out (Haroon, 2026-12-06): is
     * employee ka auto check-out ON hai ya nahi. NULL = shift ke
     * peeche chalo (ON jaisa) - sirf explicit false = OFF. Koi
     * 'boolean' cast nahi hai, kyunke cast NULL ko false bana
     * deta (purani rows ghalat OFF ho jatin). Raw value parho:
     * SQLite 0/1 deta hai, PostgreSQL 'f'/'t' bhi de sakta hai.
     */
    public function wantsAutoCheckout(): bool
    {
        $v = $this->getAttributes()['auto_checkout_enabled'] ?? null;

        return ! in_array($v, [false, 0, '0', 'f'], true);
    }

    /**
     * Master Report 8 P2: joining_date / date_of_birth are stored as
     * plain 'Y-m-d' - the same Attribute mutator pattern as
     * PunchCorrectionRequest::date(). The old 'date' casts stored a
     * DATETIME string in SQLite, so exact-match comparisons against
     * a 'Y-m-d' value silently missed. Accessors still hand callers
     * a Carbon (proRatedEntitlement() and the ALMS card use ->format()).
     */
    protected function joiningDate(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value !== null ? Carbon::parse($value)->startOfDay() : null,
            set: fn ($value) => $value !== null ? Carbon::parse($value)->toDateString() : null,
        );
    }

    protected function dateOfBirth(): Attribute
    {
        // Encryption at rest (2026-12-05): date_of_birth is stored
        // ENCRYPTED (AES-256 via APP_KEY, LegacyEncrypted). This
        // Attribute mutator takes precedence over $casts, so the
        // decrypt/encrypt lives here, not in a cast entry:
        // - GET: decrypt when the stored value is an encrypted
        //   payload, else return the legacy plaintext as-is
        //   (decryptOrOriginal) - old rows keep working until the
        //   data migration encrypts them.
        // - SET: normalise to 'Y-m-d', then encrypt. Callers still
        //   get/set a Carbon / 'Y-m-d' string exactly as before.
        // The column is TEXT (migration 2026_12_05_000001 widens
        // it from DATE on PostgreSQL; SQLite DATE is TEXT affinity
        // already) because an encrypted payload does not fit a
        // DATE column. Raw SQL date filters on date_of_birth stop
        // working on encrypted rows - none exist (verified by grep).
        return Attribute::make(
            get: fn ($value) => $value !== null ? Carbon::parse(LegacyEncrypted::decryptOrOriginal($value, self::class, 'date_of_birth'))->startOfDay() : null,
            set: fn ($value) => $value !== null ? LegacyEncrypted::encryptValue(Carbon::parse($value)->toDateString()) : null,
        );
    }

    /**
     * Normalise the role on write, like User::setRoleAttribute().
     * Round 3 (Team 2 P2): an unknown role string used to SILENTLY
     * become 'employee'. Now it fails loudly - every role write goes
     * through a validated form (in: rule) or the query builder, so an
     * unknown value is always a bug. Canonical list: employee, hr,
     * it, department_manager, admin, super_admin.
     * ('department_manager' = Department Manager / Department Head,
     * one value only; the label covers both titles.)
     */
    public function setRoleAttribute($value): void
    {
        $allowed = ['employee', 'hr', 'it', 'department_manager', 'admin', 'super_admin'];
        if (! in_array($value, $allowed, true)) {
            throw new \InvalidArgumentException("Unknown role '{$value}'. Expected one of: ".implode(', ', $allowed).'.');
        }
        $this->attributes['role'] = $value;
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function shift()
    {
        return $this->belongsTo(Shift::class);
    }

    /**
     * Guard roster (2026-12-06): alternate week (Week B) ki shift.
     * NULL ho to har hafte base shift hi lagti hai.
     */
    public function alternateShift()
    {
        return $this->belongsTo(Shift::class, 'alternate_shift_id');
    }

    public function leaves()
    {
        return $this->hasMany(Leave::class);
    }

    public function punches()
    {
        return $this->hasMany(AttendancePunch::class, 'employee_id', 'employee_id');
    }

    /** Login account linked to this staff record (users.employee_id). */
    public function user()
    {
        return $this->hasOne(User::class);
    }
}
