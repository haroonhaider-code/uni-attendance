<?php

// Yeh file: login account (user) ka record — naam, email, password, role, aur
// linked employee. Employee se judi hai (users.employee_id). Roles, Gates aur
// department scoping ki asal authority yahan hai: effectiveRole() batata hai
// ke login kis role se kaam kar raha hai.

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
// NOTE: MustVerifyEmail jaan-boojh kar OFF hai — email verification tab tak
// enforce nahi hogi jab tak SMTP provider decide na ho jaye (DEPLOY.md,
// "Deferred: SMTP go-live"). Aaj koi mail nahi bheji ja sakti (MAIL_MAILER=log),
// is liye `verified` middleware har maujooda login ko bahar lock kar dega aur
// verify karne ka koi tareeqa nahi hoga. Jab tak SMTP decide na ho, email-change
// path par lock ProfileUpdateRequest mein current_password check hai — account
// password ke baghair email change refuse hoti hai.
use App\Services\ProfilePhotoService;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'employee_id', 'photo_path', 'email_notifications'])]
#[Hidden(['password', 'remember_token'])]
/**
 * User — login account.
 * Har login ek (optional) employee record se link hota hai; role aur department
 * scope effectiveRole() aur managedDepartmentId() se tay hote hain.
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * 'role' JAAN-BOOJH KAR mass-assignable NAHI hai — na upar #[Fillable] mein,
     * na yahan. Purana comment kehta tha ke role mass-assignment se "kabhi
     * chup-chap drop na ho"; wahi privilege-escalation hole tha (aane wala koi
     * bhi $user->fill($request->all()) role escalate kar sakta tha). Role sirf
     * explicit assignment se set hota hai: DatabaseSeeder / MakeAdmin (query
     * builder) aur EmployeeController::syncLinkedUserRole() ($user->role = ...;
     * $user->save()). Dec 2026 wala 403 bug is se wapas nahi aata: seeder aur
     * make-admin role phir bhi explicit likhte hain, aur effectiveRole() phir
     * bhi users.role / Employee.role mein se HIGHER leta hai.
     */
    // 'email_notifications' validate + render to hota tha lekin fillable NAHI
    // tha, is liye ProfileController::update()->fill(validated) isay har save
    // par chup-chap gira deta tha. Yeh sirf ek plain preference hai (role nahi),
    // is liye boolean cast ke saath $fillable mein hai.
    protected $fillable = ['name', 'email', 'password', 'employee_id', 'photo_path', 'email_notifications'];

    /**
     * Profile photo (My Record check, 2026-12-04): Profile page jis method ko
     * call karta hai ($user->photoUrl()), woh is model par thi hi nahi, is liye
     * /profile 500 deta tha. Sirf plain profile picture — kabhi fingerprint /
     * biometric image nahi. Linked employee record ki photo par fallback karta
     * hai, taake jis taraf se bhi upload ho, dono jagah wahi picture dikhe.
     */
    public function photoUrl(): ?string
    {
        return ProfilePhotoService::url($this->photo_path ?? $this->employee?->photo_path);
    }

    /**
     * Is login account ka linked staff record (users.employee_id FK).
     * Link hone tak null rehta hai — DatabaseSeeder mein link hota hai.
     */
    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Effective login role (Gate ki authority). FIX (403 bug, Dec 2026):
     * users.role pehle `??` se linked Employee.role par JEET jata tha, is liye
     * jis user ka users.role migration default 'employee' tha, woh plain
     * employee hi rehta tha chahe us ka Employee record 'admin' ho — har Gate
     * (manage-departments waghera) 403 se deny karta tha. Ab dono roles mein se
     * HIGHER jeetta hai: agar kisi ek record mein bhi admin/super_admin hai to
     * login admin hai. Demote tabhi hota hai jab DONO kam kiye jayein
     * (dekhein EmployeeController::syncUserRole).
     */
    public function effectiveRole(): string
    {
        // Rank: employee 0, hr/it 1, admin 2, super_admin 3. Na-maloom value
        // rank 0 hoti hai, taake ghalat likha hua role kabhi access na le sake.
        // Department Manager (2026-12-03 — cancelled HR Manager idea ki jagah:
        // yeh alag role hai, ek department ka head, global HR NAHI): rank 1,
        // hr/it ke saath, admin se neeche. Sirf EK department tak scoped hai,
        // managedDepartmentId() se — kabhi tamam departments nahi.
        // RANK-1 TIE RULE (regression rule, chup-chap na badlein): hr, it aur
        // department_manager teeno rank 1 hain, aur role ke do sources
        // (users.role, linked Employee.role) alag ho sakte hain. Tie SOURCE
        // ORDER se tootti hai, record order se nahi: users.role PEHLE check
        // hota hai aur har rank-1 tie jeetta hai, kyunke '>' pehle wale role
        // ko rakhta hai jo rank tak pahunche. Is liye jis login ka users.role
        // 'hr' ho aur employee record 'department_manager' kehta ho, woh HR hai
        // (global scope), kabhi manager nahi; syncLinkedUserRole() isi liye hai
        // ke dono records pehle se tie mein na jayein. Agar dono sources kabhi
        // alag hon to drift fix karein (sync chalakar), yeh order na badlein.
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
     * Kya yeh login account active hai? Deactivated employee (is_active = false)
     * login nahi kar sakta, aur har Gate usay deny karta hai. UNLINKED login ka
     * koi employee record nahi hota, is liye woh active mana jata hai (deactivate
     * karne ke liye kuch hai hi nahi).
     */
    public function isActiveAccount(): bool
    {
        $employee = $this->employee;

        return $employee === null || (bool) $employee->is_active;
    }

    /** Kya yeh login admin ya super_admin hai? */
    public function isAdmin(): bool
    {
        return in_array($this->effectiveRole(), ['admin', 'super_admin'], true);
    }

    /** Kya yeh login super_admin hai? */
    public function isSuperAdmin(): bool
    {
        return $this->effectiveRole() === 'super_admin';
    }

    /** Kya yeh login HR hai? */
    public function isHr(): bool
    {
        return $this->effectiveRole() === 'hr';
    }

    /**
     * Department Manager (2026-12-03): EK department ka head
     * (masalan IT Manager, Computing Labs Head). Display label
     * "Department Manager / Department Head" hai — sirf ek value,
     * display label dono titles ko cover karta hai.
     * Global HR ('hr') se alag hai: department manager sirf apna department
     * dekhta hai, kabhi tamam departments nahi.
     */
    public function isDepartmentManager(): bool
    {
        return $this->effectiveRole() === 'department_manager';
    }

    /**
     * Woh department jo department manager manage karta hai: linked employee
     * record ka department_id. Login kisi employee se link na ho to null hota
     * hai (phir har department-scoped query kuch nahi deti — default mein
     * kabhi tamam departments nahi milte).
     */
    public function managedDepartmentId(): ?int
    {
        $id = $this->employee?->department_id;

        return $id === null ? null : (int) $id;
    }

    /**
     * DEPARTMENT MANAGER scope helpers (2026-12-03).
     * Sab managedDepartmentId() par bane hain — linked employee record ka
     * department. Koi link / koi department na ho to empty / false milta hai
     * (fail closed, kabhi tamam departments nahi).
     */
    public function departmentEmployeeIds(): array
    {
        $deptId = $this->managedDepartmentId();
        if (! $this->isDepartmentManager() || $deptId === null) {
            return [];
        }

        return Employee::where('department_id', $deptId)->pluck('id')->all();
    }

    /** Apne department ke employees ke employee-code strings (employees.employee_id) — punch scoping ke liye. */
    public function departmentEmployeeCodes(): array
    {
        $deptId = $this->managedDepartmentId();
        if (! $this->isDepartmentManager() || $deptId === null) {
            return [];
        }

        return Employee::where('department_id', $deptId)->pluck('employee_id')->all();
    }

    /**
     * Kya yeh login is employee record ko DEKH sakta hai? Admin: koi bhi record.
     * Department Manager: sirf apne department ke employees. Baaki sab: kabhi
     * nahi (apna record dekhna alag check hai, EmployeeController::authorizeEmployeeAccess mein).
     */
    public function canViewDepartmentEmployee(Employee $employee): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        $deptId = $this->managedDepartmentId();

        return $this->isDepartmentManager()
            && $deptId !== null
            && $employee->department_id !== null
            && (int) $employee->department_id === (int) $deptId;
    }

    /**
     * Kya yeh login is leave par FAISLA de sakta hai (approve/reject/cancel)?
     * Admin: koi bhi leave. Department Manager: sirf apne department ke
     * employees ki leaves. Yeh SCOPE check hai — 'approve-leaves' Gate sirf
     * capability deta hai, scope kabhi nahi (dekhein
     * LeaveController::authorizeDepartmentDecision).
     */
    public function canManageDepartmentLeave(Leave $leave): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        $deptId = $this->managedDepartmentId();
        $leaveDeptId = $leave->employee?->department_id;

        return $this->isDepartmentManager()
            && $deptId !== null
            && $leaveDeptId !== null
            && (int) $leaveDeptId === (int) $deptId;
    }

    /**
     * HR leaves ko admin ke saath manage karta hai. HR ko doosre employees ki
     * leaves dekhni aur un par faisla karna hota hai, sirf apni nahi. Admins
     * ke paas sab kuch rehta hai; deactivated account kuch manage nahi karta
     * (har Gate wala hi active-account rule).
     */
    public function canManageLeaves(): bool
    {
        // Department manager bhi included hai — lekin SIRF apne department ke
        // liye: LeaveController::authorizeLeaveAccess() aur
        // authorizeDepartmentDecision() department scope enforce karte hain
        // (doosre department ki leaves 403), is liye yeh gate akela kabhi
        // cross-department faisle nahi deta.
        return $this->isActiveAccount() && ($this->isAdmin() || $this->isHr() || $this->isDepartmentManager());
    }

    /** Kya yeh login IT hai? */
    public function isIt(): bool
    {
        return $this->effectiveRole() === 'it';
    }

    /**
     * Role ko likhte waqt normalise karta hai. Na-maloom role string pehle
     * CHUP-CHAP 'employee' ban jati thi — role write mein typo bina kisi nishan
     * ke ghayab ho jata tha. Ab zor se fail hota hai: har role write validated
     * form (in: rule) ya query builder se guzarta hai, is liye yahan na-maloom
     * value hamesha bug hai, kabhi user input nahi. Canonical list: employee,
     * hr, it, department_manager, admin, super_admin.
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
     * Cast hone wale attributes.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            // users.employee_id foreignId integer hai, lekin cast ke baghair yeh
            // ek hydration path se string aur doosri se int aa sakta tha — aur
            // controllers/views mein har strict === owner check phir chup-chap
            // fail ho jata tha. Cast karein, taake type kabhi alag na ho sake
            // (comparisons khud bhi int-cast hain, belt and braces).
            'employee_id' => 'integer',
            'email_notifications' => 'boolean',
        ];
    }
}
