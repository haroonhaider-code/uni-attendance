<?php
// Logins (users) banane, badalne aur delete karne ka controller — sirf Admin.
namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

/**
 * Logins / users ka management UI (Admin fix, role testing 2026-12-03).
 * Sirf Admins (manage-employees gate): logins ki list, naya login banana aur
 * Employee se link karna, role set karna, password reset karna.
 * Naya login banate waqt Admin password set karta hai; koi default password nahi hota.
 *
 * Role safety EmployeeController jaisi hai:
 * - 'role' mass-assignable NAHI hai (User::$fillable) — yahan sirf
 *   saaf assignment se set hota hai.
 * - Sirf super_admin hi admin/super_admin SET kar sakta hai.
 * - Aakhri effective admin ko kabhi demote ya delete nahi kiya ja sakta, aur
 *   admin apna login khud demote nahi kar sakta (koi aur admin kare).
 * - User ka effective role users.role aur linked Employee.role mein se ooncha
 *   hota hai, is liye login ka role badalne par linked employee record bhi sync
 *   hota hai (aur EmployeeController mein ulta) — dono kabhi alag na hon.
 */
class UserController extends Controller
{
    /**
     * Logins ki list dikhata hai, naam/email se search ke saath (20 per page).
     */
    public function index(Request $request)
    {
        Gate::authorize('manage-employees');

        $search = $request->input('search');

        $users = User::with('employee')
            ->when($search, function ($query) use ($search) {
                $query->where('name', 'like', '%' . $search . '%')
                    ->orWhere('email', 'like', '%' . $search . '%');
            })
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('users.index', [
            'users' => $users,
            'search' => $search,
        ]);
    }

    /**
     * Naya login banane ka form dikhata hai — employee banane ke baad yahan aaye to woh pehle se selected hota hai.
     */
    public function create()
    {
        Gate::authorize('manage-employees');

        // EmployeeController employee banane ke baad yahin redirect karta hai — woh employee
        // pehle se selected hota hai, taake login list mein dhoonde baghair usi se link ho jaye.
        // employee_id ghalat ho to koi pre-select nahi hota.
        $requested = request()->input('employee_id');
        $selectedEmployeeId = $requested && Employee::where('id', (int) $requested)->exists()
            ? (int) $requested : null;

        return view('users.create', [
            'employees' => Employee::orderBy('name')->get(),
            'selectedEmployeeId' => $selectedEmployeeId,
        ]);
    }

    /**
     * Naya login banata hai aur Employee se link karta hai — password Admin set karta hai, koi default nahi.
     */
    public function store(Request $request)
    {
        Gate::authorize('manage-employees');

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => ['required', 'string', Password::min(12)->letters()->numbers(), 'confirmed'],
            'employee_id' => 'nullable|exists:employees,id|unique:users,employee_id',
            'role' => 'required|in:employee,hr,it,department_manager,admin,super_admin',
        ]);

        // Department Manager (2026-12-03): 'department_manager' sirf super_admin de sakta hai —
        // wahi rule jo admin ke liye hai.
        if (in_array($data['role'], ['admin', 'super_admin', 'department_manager'], true) && ! auth()->user()->isSuperAdmin()) {
            return back()->withInput()->withErrors(['role' => 'Only a super_admin can make someone an admin, super_admin or department_manager.']);
        }

        // Two-step approval (2026-12-04, P1-2): Department Head jis ka koi linked employee
        // na ho (ya employee ka koi department na ho) kuch dekhta nahi aur kuch faisla nahi
        // karta — banate waqt hi fail closed, pehle login par nahi. Saaf message ke saath
        // mana kar dein, toota hua manager account save karne ki bajaye.
        // Yeh check is liye hai taake bekar manager account kabhi na bane.
        if ($data['role'] === 'department_manager') {
            $linked = isset($data['employee_id']) ? Employee::find($data['employee_id']) : null;
            if (! $linked || $linked->department_id === null) {
                return back()->withInput()->withErrors(['employee_id' => 'A Department Head must be linked to an employee who belongs to a department — without a link and a department the account sees nothing and cannot approve.']);
            }
        }

        $user = new User();
        $user->name = $data['name'];
        $user->email = $data['email'];
        $user->password = Hash::make($data['password']);
        $user->employee_id = $data['employee_id'] ?? null;
        $user->role = $data['role'];
        $user->save();

        $this->syncEmployeeRole($user);
        $this->syncEmployeePhoto($user);

        AuditLog::record('user.created', $user, null, $user->toArray());

        return redirect()->route('users.index')
            ->with('success', 'Login account created: ' . $user->email . '.');
    }

    /**
     * Login edit karne ka form dikhata hai.
     */
    public function edit(User $user)
    {
        Gate::authorize('manage-employees');

        return view('users.edit', [
            'user' => $user,
            'employees' => Employee::orderBy('name')->get(),
        ]);
    }

    /**
     * Login badalta hai — naam/email/employee link/role/password; admin role aur last-admin guards lagte hain.
     */
    public function update(Request $request, User $user)
    {
        Gate::authorize('manage-employees');

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email,' . $user->id,
            'employee_id' => 'nullable|exists:employees,id|unique:users,employee_id,' . $user->id,
            'role' => 'required|in:employee,hr,it,department_manager,admin,super_admin',
            'new_password' => ['nullable', 'string', Password::min(12)->letters()->numbers(), 'confirmed'],
        ]);

        $newRole = $data['role'];
        $isEffectiveAdmin = in_array($user->effectiveRole(), ['admin', 'super_admin'], true);
        // users.id aur auth()->id() ko int bana kar compare karein: PostgreSQL par PDO ids
        // string deta hai jab ke session id int rehti hai, to strict === se self-check
        // chup chaap fail ho sakta tha. Int compare se yeh masla nahi hota (destroy() mein bhi yahi hai).
        // Yeh fix live-test failure #1 jaisi type wali ghalti se bachata hai.
        $isSelf = (int) $user->id === (int) auth()->id();

        // Saada admin kisi admin / super_admin login ko bilkul haath na lagaye. Purana code
        // sirf ROLE field ko guard karta tha (edit view se), to koi bhi admin super_admin ka
        // PASSWORD reset kar sakta tha, EMAIL badal sakta tha ya employee record unlink kar
        // sakta tha — top account ka poora takeover. Doosre admin/super_admin login ko
        // sirf super_admin edit kar sakta hai. (Apna login edit karna allowed rehta hai —
        // self-demotion alag se neeche roki jati hai.)
        // Apna login edit karna is liye allowed hai taake admin apni maloomat theek kar sake.
        // Yeh guard is liye hai taake saada admin top account par qabza na kar sake.
        if (! auth()->user()->isSuperAdmin() && ! $isSelf
            && in_array($user->effectiveRole(), ['admin', 'super_admin'], true)) {
            return back()->withInput()->withErrors(['email' => 'Only a super_admin can edit an admin or super_admin login account.']);
        }

        // Role ko admin/super_admin sirf super_admin SET kar sakta hai.
        // Department Manager (2026-12-03): 'department_manager' bhi sirf super_admin de sakta hai,
        // wahi rule jo admin ke liye hai.
        if (in_array($newRole, ['admin', 'super_admin', 'department_manager'], true)
            && $newRole !== $user->role && ! auth()->user()->isSuperAdmin()) {
            return back()->withInput()->withErrors(['role' => 'Only a super_admin can make someone an admin, super_admin or department_manager.']);
        }

        // Two-step approval (2026-12-04, P1-2): wahi fail-closed rule jo store() mein hai —
        // Department Head aakhir mein aise employee se jura ho jis ka department ho. Yeh
        // promote karne aur manager ko department-less employee se link/unlink karne,
        // dono ko cover karta hai.
        // Bina department ke manager kuch dekh ya faisla nahi kar sakta.
        if ($newRole === 'department_manager') {
            $linked = isset($data['employee_id']) ? Employee::find($data['employee_id']) : null;
            if (! $linked || $linked->department_id === null) {
                return back()->withInput()->withErrors(['employee_id' => 'A Department Head must be linked to an employee who belongs to a department — without a link and a department the account sees nothing and cannot approve.']);
            }
        }

        // Aisa login jis ki power SIRF linked employee record par ho (users.role = 'employee',
        // employee.role = 'admin'), saada admin form save karke chup chaap demote kar sakta tha —
        // syncEmployeeRole() employee record ko bhi neeche le aata tha, bina warning ke. Employee
        // record par maujood admin role ko sirf super_admin neeche kar sakta hai (neeche wale
        // last-admin guards is ke oopar bhi lagte hain).
        // users.role aur employee.role dono check hote hain — aik jagah dekhna kafi nahi.
        // Yeh check is liye hai taake admin role chhup kar khatam na ho.
        $employeeHeldRole = $user->employee?->role;
        if (! auth()->user()->isSuperAdmin()
            && in_array($employeeHeldRole, ['admin', 'super_admin'], true)
            && ! in_array($newRole, ['admin', 'super_admin'], true)) {
            return back()->withInput()->withErrors(['role' => 'This login\'s admin role lives on the linked employee record — only a super_admin can lower it.']);
        }

        // Self-demotion band hai: admin apna login khud demote nahi kar sakta —
        // koi aur admin kare (taake lockout games na hon aur aik admin chup chaap
        // system ko zero admins par na le aaye).
        if ($isSelf && $isEffectiveAdmin && ! in_array($newRole, ['admin', 'super_admin'], true)) {
            return back()->withInput()->withErrors(['role' => 'You cannot change your own admin role — ask another admin to do it.']);
        }

        // Last-admin demote guard (EmployeeController@update jaisa):
        // aakhri effective admin ko kabhi ghair-admin role par na bhejein.
        if ($isEffectiveAdmin && ! in_array($newRole, ['admin', 'super_admin'], true)
            && $this->countEffectiveAdmins() <= 1) {
            return back()->withInput()->withErrors(['role' => 'The last admin role cannot be changed — make someone else an admin first.']);
        }

        // Oopar wala last-admin guard sirf aakhri ADMIN ko dekhta tha — aakhri super_admin ko
        // saada admin banana us se guzar jata tha aur ZERO super_admin reh jate the, phir koi
        // admin bana ya promote nahi kar sakta tha. super_admin ko kuch aur banane ke liye
        // koi aur super_admin baqi hona lazmi hai.
        // Yeh guard is liye hai taake system mein hamesha kam se kam aik super_admin rahe.
        if ($user->effectiveRole() === 'super_admin' && $newRole !== 'super_admin'
            && $this->countEffectiveSuperAdmins() <= 1) {
            return back()->withInput()->withErrors(['role' => 'The last super_admin role cannot be changed — make someone else a super_admin first.']);
        }

        // Step-up auth: admin role neeche karna ya kisi login ka password reset karna
        // privileged kaam hai — acting admin ko pehle APNA current password dobara dalna
        // hota hai. Edit form mein "Your current password" field isi liye hai;
        // yeh sirf yahan mangi jati hai, aam naam/email edit par kabhi nahi.
        // Yeh dobara password is liye hai taake koi khuli hui session se privilege na badal sake.
        $isDemotingAdmin = $isEffectiveAdmin && ! in_array($newRole, ['admin', 'super_admin'], true);
        if ($isDemotingAdmin || ! empty($data['new_password'])) {
            $request->validate(['current_password' => ['required', 'current_password']]);
        }

        // Neeche wali write pehle bina transaction aur bina lock ke chalti thi — last-admin /
        // last-super_admin guards check-then-act the, to do concurrent updates jo aakhri do
        // admins ko demote kar rahi thin, dono ne count 2 parha, dono pass ho gayin aur zero
        // admins reh gaye (wahi hole jo destroy() pehle se band kar chuka tha). Save + role sync +
        // demote + audit ab AIK transaction mein hote hain, aur dono counts andar dobara check
        // hote hain — admin user/employee rows par lock ke peeche, bilkul destroy() ki tarah.
        // Dobara check pehle hota hai, kisi bhi write se pehle.
        // Transaction ke andar fail hone par sab kuch wapas ho jata hai — aadha kaam nahi rehta.
        // Lock is liye hai taake do concurrent updates aik dosre ka count kharab na karein.
        return DB::transaction(function () use ($request, $user, $data, $newRole, $isEffectiveAdmin) {
            User::whereIn('role', ['admin', 'super_admin'])->lockForUpdate()->get();
            Employee::whereIn('role', ['admin', 'super_admin'])->lockForUpdate()->get();

            if ($isEffectiveAdmin && ! in_array($newRole, ['admin', 'super_admin'], true)
                && $this->countEffectiveAdmins() <= 1) {
                return back()->withInput()->withErrors(['role' => 'The last admin role cannot be changed — make someone else an admin first.']);
            }
            if ($user->effectiveRole() === 'super_admin' && $newRole !== 'super_admin'
                && $this->countEffectiveSuperAdmins() <= 1) {
                return back()->withInput()->withErrors(['role' => 'The last super_admin role cannot be changed — make someone else a super_admin first.']);
            }

            $oldEmployeeId = $user->employee_id;
            $old = $user->toArray();
            $user->name = $data['name'];
            $user->email = $data['email'];
            $user->employee_id = $data['employee_id'] ?? null;
            $user->role = $newRole;
            if (! empty($data['new_password'])) {
                $user->password = Hash::make($data['new_password']);
            }
            $user->save();

        $this->syncEmployeeRole($user);

        // Role Testing Round 8 Issue #1: login dobara link karne par (pehli dafa null se
        // link karna bhi) naye employee ki photo login par bhi copy honi chahiye, taake
        // users.photo_path employees.photo_path se alag na ho. Sirf link badalne par —
        // link wahi rahe to login ki photo wahi rehti hai jo pehle se hai.
        // Photo sync sirf tab hoti hai jab link asal mein badla ho.
        if ($user->employee_id && (int) ($oldEmployeeId ?? 0) !== (int) $user->employee_id) {
            $this->syncEmployeePhoto($user);
        }

        // Login dobara link karne par PURANA employee record apna admin/hr/it role rakh leta hai —
        // us record se jurne wala aane wala login woh role inherit kar leta. Link badalte hi
        // purana record plain employee par demote kar dein. Pehle 'department_manager' is list
        // mein nahi tha — purane record se jurne wala login bina admin action ke
        // department-manager scope le leta tha. Ab KOI bhi ghair-'employee' role demote hota hai,
        // bilkul destroy() ki tarah.
        // Department_manager scope mein apne department ke leaves approve karna bhi aata hai.
        // Yeh demote is liye hai taake purana role kisi naye login ko na mil jaye.
        if ($oldEmployeeId && (int) $oldEmployeeId !== (int) ($user->employee_id ?? 0)) {
            $oldEmployee = Employee::find($oldEmployeeId);
            if ($oldEmployee && $oldEmployee->role !== 'employee') {
                $oldEmployee->role = 'employee';
                $oldEmployee->save();
            }
        }

        AuditLog::record('user.updated', $user, $old, $user->fresh()->toArray());

        // Audit Trail report (Haroon, 2026-12-04): role badalna privilege badalna hai —
        // is ki APNI alag entry banti hai (purana role → naya role), generic user.updated
        // row ke andar nahi dabti, taake auditor action = user.role_changed se filter kar sake.
        // Role change hamesha alag se nazar aani chahiye — yeh security ki baat hai.
        if (($old['role'] ?? null) !== $newRole) {
            AuditLog::record('user.role_changed', $user, ['role' => $old['role'] ?? null, 'email' => $user->email], ['role' => $newRole, 'email' => $user->email]);
        }

        return redirect()->route('users.index')
            ->with('success', 'Login account updated: ' . $user->email . '.');
        });
    }

    /**
     * Login delete karta hai — apna login ya aakhri admin/super_admin delete nahi ho sakta.
     */
    public function destroy(User $user)
    {
        Gate::authorize('manage-employees');

        if ((int) $user->id === (int) auth()->id()) {
            return back()->withErrors(['user' => 'You cannot delete your own login.']);
        }

        if (in_array($user->effectiveRole(), ['admin', 'super_admin'], true)
            && $this->countEffectiveAdmins() <= 1) {
            return back()->withErrors(['user' => 'The last admin cannot be deleted — make someone else an admin first.']);
        }

        // Oopar wala guard sirf aakhri ADMIN ko bachata tha — saada admin AKELA super_admin
        // phir bhi delete kar sakta tha jab koi aur saada admin baqi ho, aur system mein
        // koi super_admin hi na bachta (aur koi bana bhi na sakta). Aakhri super_admin ka
        // delete uske apne count par roka jata hai, EmployeeController ki tarah.
        // Yeh guard is liye hai taake top account kabhi be-waar na ho.
        if ($user->effectiveRole() === 'super_admin' && $this->countEffectiveSuperAdmins() <= 1) {
            return back()->withErrors(['user' => 'The last super_admin cannot be deleted — make someone else a super_admin first.']);
        }

        // Oopar wale guards check-then-act the — bina transaction aur bina lock ke:
        // aakhri do admins ko delete karne wali do concurrent deletes dono count 2 parh
        // leti thin, dono pass ho jati thin aur zero admins reh jate the (aur delete fail
        // hone par demoted login bhi reh jata tha). Demote + delete + audit ab AIK
        // transaction mein hote hain, aur last-admin / last-super_admin counts andar
        // dobara check hote hain — admin user rows par lock ke peeche, EmployeeController::destroy()
        // wale pattern ki tarah (jo transaction ke andar dobara check karta hai), plus locks.
        // Transaction ke andar fail hone par demote bhi wapas ho jata hai — aadha kaam nahi rehta.
        // Dobara check transaction ke andar pehle hota hai, delete se pehle.
        // Lock is liye hai taake do concurrent deletes aik dosre ka count kharab na karein.
        $old = $user->toArray();

        return DB::transaction(function () use ($user, $old) {
            // Count karne se PEHLE admin/super_admin login + employee rows lock karein, taake
            // pehle hone wali concurrent delete dobara check mein nazar aaye (counts wahi rows
            // dobara parhte hain jo oopar wale pre-checks ne parhi thin).
            // Bina lock ke dobara check ka koi faida nahi.
            User::whereIn('role', ['admin', 'super_admin'])->lockForUpdate()->get();
            Employee::whereIn('role', ['admin', 'super_admin'])->lockForUpdate()->get();

            if (in_array($user->effectiveRole(), ['admin', 'super_admin'], true) && $this->countEffectiveAdmins() <= 1) {
                return back()->withErrors(['user' => 'The last admin cannot be deleted — make someone else an admin first.']);
            }

            if ($user->effectiveRole() === 'super_admin' && $this->countEffectiveSuperAdmins() <= 1) {
                return back()->withErrors(['user' => 'The last super_admin cannot be deleted — make someone else a super_admin first.']);
            }

            // Login delete karne par linked employee record privileged role ke saath nahi
            // chhorna chahiye — us record se jurne wala aane wala login orphan role se
            // rights inherit kar leta. Pehle record ko plain employee par demote karein.
            // (Oopar wale last-admin guards pehle hi mana kar dete hain jab yeh shakhs
            // aakhri effective admin ho.)
            // Purana code sirf admin/super_admin demote karta tha — hr/it role delete ke
            // baad bhi reh jata tha, to usi record se jurne wala naya login HR (global leave
            // approval, reports) ya IT (devices, backups) inherit kar leta tha. Ab KOI bhi
            // ghair-'employee' role demote hota hai, EmployeeController::demoteLinkedUser() ki tarah.
            // Yeh demote delete se pehle hona lazmi hai, taake orphan role kabhi na bache.
            // HR role global leave approval deta hai — is liye isay chhorna khatarnak hai.
            // IT role devices aur backups tak pahunch deta hai — woh bhi nahi chhorna.
            $linkedEmployee = $user->employee;
            if ($linkedEmployee && $linkedEmployee->role !== 'employee') {
                $linkedEmployee->role = 'employee';
                $linkedEmployee->save();
            }

            $user->delete();

            AuditLog::record('user.deleted', $user, $old, null);

            return redirect()->route('users.index')
                ->with('success', 'Login account deleted: ' . $old['email'] . '.');
        });
    }

    /**
     * DISTINCT effective admin/super_admin holders gin-ta hai — wahi union logic jo
     * EmployeeController::countEffectiveAdmins() mein hai: Employee jis ka Employee.role
     * admin/super_admin ho, ya login jis ka users.role admin/super_admin ho (linked ya unlinked).
     * Aik shakhs jis ke dono roles hon, woh aik hi dafa gina jata hai (distinct).
     */
    protected function countEffectiveAdmins(): int
    {
        $employeeIds = Employee::whereIn('role', ['admin', 'super_admin'])->pluck('id');
        $userEmployeeIds = User::whereIn('role', ['admin', 'super_admin'])->whereNotNull('employee_id')->pluck('employee_id');
        $unlinkedAdminUsers = User::whereIn('role', ['admin', 'super_admin'])->whereNull('employee_id')->count();

        return $employeeIds->merge($userEmployeeIds)->unique()->count() + $unlinkedAdminUsers;
    }

    /**
     * DISTINCT effective super_admin holders gin-ta hai — wahi union logic jo
     * EmployeeController::countEffectiveSuperAdmins() mein hai.
     */
    protected function countEffectiveSuperAdmins(): int
    {
        $employeeIds = Employee::where('role', 'super_admin')->pluck('id');
        $userEmployeeIds = User::where('role', 'super_admin')->whereNotNull('employee_id')->pluck('employee_id');
        $unlinkedSuperAdminUsers = User::where('role', 'super_admin')->whereNull('employee_id')->count();

        return $employeeIds->merge($userEmployeeIds)->unique()->count() + $unlinkedSuperAdminUsers;
    }

    /**
     * Linked employee record ka role login ke role ke saath rakhta hai
     * (EmployeeController::syncLinkedUserRole ka ulta mirror).
     * effectiveRole() dono mein se ooncha leta hai, to drift hone par demoted login
     * apne employee record se admin rights rakh leta.
     */
    protected function syncEmployeeRole(User $user): void
    {
        $employee = $user->employee;
        if ($employee && $employee->role !== $user->role) {
            $employee->role = $user->role;
            $employee->save();
        }
    }

    /**
     * Role Testing Round 8 Issue #1: linked employee ki photo_path login par copy
     * karta hai, taake dono columns agli photo change tak alag na hon. Mehfooz tareeqa:
     * copy SIRF tab jab employee ki photo ho AUR user ki na ho — login ki maujooda
     * photo kabhi overwrite nahi hoti (jaise profile page se upload ki hui, ya pichle
     * link se rakhi hui). Naye login ki photo_path hamesha null hoti hai, to store()
     * hamesha copy karta hai jab linked employee ki photo ho. Employee::find() (fresh
     * load) istemal hota hai, $user->employee ki bajaye — woh re-link ke baad pre-save
     * cached relation pakre reh sakta hai. photoUrl() ka fallback waisa hi rehta hai.
     * Photo copy karna mehfooz hai — user ki apni photo ko koi khatra nahi.
     * Agar employee ki photo na ho to kuch copy nahi hota — login ki photo null rehti hai.
     * Yeh sync sirf link banate ya badalte waqt hota hai, har update par nahi.
     */
    protected function syncEmployeePhoto(User $user): void
    {
        if (! empty($user->photo_path) || ! $user->employee_id) {
            return;
        }

        $employee = Employee::find($user->employee_id);
        if ($employee && ! empty($employee->photo_path)) {
            $user->photo_path = $employee->photo_path;
            $user->save();
        }
    }
}
