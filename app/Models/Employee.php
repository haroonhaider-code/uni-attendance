<?php

// Yeh file: employee (staff/faculty) ka record — naam, designation, department,
// shift, joining date waghera. User (login account), Leave, AttendancePunch
// aur LeaveBalance se judi hai.

namespace App\Models;

use App\Casts\LegacyEncrypted;
use App\Services\ProfilePhotoService;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Employee — university staff/faculty ka record.
 * Har employee ka ek department, ek shift aur ek (optional) login account hota hai.
 */
class Employee extends Model
{
    // 'role' mass-assignable NAHI hai — User::$fillable wala hi rule hai.
    // Role khud privilege hai, is liye sirf explicit assignment se set hota
    // hai: EmployeeController::store()/update() mein (aur query builder se
    // DatabaseSeeder / MakeAdmin mein), kabhi create()/update() data se nahi —
    // mass-assignment write isay chup-chap gira deti, bilkul users.role ki
    // tarah pehle hota tha.
    // Role sirf explicit assignment se set hota hai.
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
        // Schedule (2026-12-05): employee ka weekly off-days
        // override (JSON, ISO 1-7). NULL = shift ke off days.
        // Sirf weekly pattern par lagta hai.
        'off_days',
        'campus',
        'is_active',
        'joining_date',
        'photo_path',
    ];

    /**
     * Profile photo (2026-12-04): sirf aam profile picture hai, fingerprint /
     * biometric image NAHI. Public URL, ya null jab photo set na ho (views
     * phir initials dikhati hain). Linked login ki photo par fallback karta
     * hai — dono sync mein rehti hain, is liye jis taraf se bhi upload ho,
     * dono jagah wahi picture dikhti hai.
     */
    public function photoUrl(): ?string
    {
        return ProfilePhotoService::url($this->photo_path ?? $this->user?->photo_path);
    }

    // Casts: is_active bool mein aaye (int/string 1/0 ki bajaye), aur
    // department_id / shift_id integer hon — taake strict comparison aur
    // JSON output mein IDs kabhi string na banein (PostgreSQL PDO IDs ko
    // string ki tarah deta hai).
    protected $casts = [
        'is_active' => 'boolean',
        // department_id / shift_id foreign keys hain — integer casts, taake
        // strict comparison aur JSON output mein IDs kabhi string na banein
        // (PostgreSQL PDO IDs ko string ki tarah deta hai). IDs hamesha
        // integer mein milti hain.
        'department_id' => 'integer',
        'shift_id' => 'integer',
        // Schedule (2026-12-05): off_days JSON list (ISO 1-7).
        'off_days' => 'array',
    ];

    /**
     * Schedule (2026-12-05): is employee ke effective weekly off
     * days — override ho to woh, warna shift, warna Sat+Sun.
     * (Rotating shift par ye list use nahi hoti — off din cycle
     * se nikalta hai, dekho WorkSchedule::isOffDay().)
     */
    public function effectiveOffDays(): array
    {
        return \App\Services\WorkSchedule::offDaysFor($this);
    }

    /**
     * joining_date / date_of_birth plain 'Y-m-d' mein store hote hain —
     * PunchCorrectionRequest::date() wala hi Attribute mutator pattern.
     * Purana 'date' cast SQLite mein DATETIME string store karta tha, is
     * liye 'Y-m-d' value se exact-match comparison chup-chap miss ho jati
     * thi — SQLite mein DATE column asal mein TEXT hoti hai, is liye time
     * part write mein bach jata tha — accessor phir bhi callers ko Carbon deta hai (proRatedEntitlement() aur ALMS card ->format() use karte hain).
     */
    protected function joiningDate(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value !== null ? Carbon::parse($value)->startOfDay() : null,
            set: fn ($value) => $value !== null ? Carbon::parse($value)->toDateString() : null,
        );
    }

    /**
     * date_of_birth bhi joining_date ki tarah plain 'Y-m-d' mein store hoti hai —
     * upar joiningDate() wala hi Attribute mutator pattern. Accessor callers
     * ko Carbon deta hai.
     */
    protected function dateOfBirth(): Attribute
    {
        // Encryption at rest (2026-12-05): date_of_birth is stored
        // ENCRYPTED (AES-256 via APP_KEY, LegacyEncrypted). This
        // Attribute mutator takes precedence over $casts, so the
        // decrypt/encrypt lives here, not in a cast entry:
        // - GET: decrypt when the stored value is an encrypted
        //   payload, else return the legacy plaintext as-is
        //   (decryptOrOriginal) — old rows keep working until the
        //   data migration encrypts them.
        // - SET: normalise to 'Y-m-d', then encrypt. Callers still
        //   get/set a Carbon / 'Y-m-d' string exactly as before.
        // The column is TEXT (migration 2026_12_05_000001 widens
        // it from DATE on PostgreSQL; SQLite DATE is TEXT affinity
        // already) because an encrypted payload does not fit a
        // DATE column. Raw SQL date filters on date_of_birth stop
        // working on encrypted rows — none exist (verified by grep).
        return Attribute::make(
            get: fn ($value) => $value !== null ? Carbon::parse(LegacyEncrypted::decryptOrOriginal($value))->startOfDay() : null,
            set: fn ($value) => $value !== null ? LegacyEncrypted::encryptValue(Carbon::parse($value)->toDateString()) : null,
        );
    }

    /**
     * Role ko likhte waqt normalise karta hai, bilkul User::setRoleAttribute()
     * ki tarah. Na-maloom role string pehle CHUP-CHAP 'employee' ban jati
     * thi. Ab zor se fail hota hai — har role write validated form (in: rule)
     * ya query builder se guzarta hai, is liye na-maloom value hamesha bug
     * hai. Canonical list: employee, hr, it, department_manager, admin,
     * super_admin. ('department_manager' = Department Manager / Department
     * Head, sirf ek value; label dono titles ko cover karta hai.)
     * Role ki list badalni ho to dono jagah (User aur Employee) update karein.
     */
    public function setRoleAttribute($value): void
    {
        $allowed = ['employee', 'hr', 'it', 'department_manager', 'admin', 'super_admin'];
        if (! in_array($value, $allowed, true)) {
            throw new \InvalidArgumentException("Unknown role '{$value}'. Expected one of: ".implode(', ', $allowed).'.');
        }
        $this->attributes['role'] = $value;
    }
    /** Is employee ka department. */
    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    /** Is employee ki shift. */
    public function shift()
    {
        return $this->belongsTo(Shift::class);
    }

    /** Is employee ki tamam leaves. */
    public function leaves()
    {
        return $this->hasMany(Leave::class);
    }

    /** Is employee ke tamam attendance punches. */
    public function punches()
    {
        return $this->hasMany(AttendancePunch::class, 'employee_id', 'employee_id');
    }

    /** Is employee se linked login account (users.employee_id). */
    public function user()
    {
        return $this->hasOne(User::class);
    }
}
