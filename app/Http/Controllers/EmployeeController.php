<?php
// Yeh file employees (staff records) ko manage karti hai — list, create, apna My Record, show, edit/update aur delete. Har action par IDOR scope check hota hai (manager sirf apni department, plain employee sirf apna record aur woh bhi read-only); aakhri admin/super_admin kabhi delete/demote/deactivate nahi ho sakta.

namespace App\Http\Controllers;

use App\Models\AttendancePunch;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\OvertimeApproval;
use App\Models\PunchCorrectionRequest;
use App\Models\Shift;
use App\Models\ShiftChangeRequest;
use App\Models\User;
use App\Services\DayHours;
use App\Services\ProfilePhotoService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Employees ka CRUD controller — staff records banane, dekhne, edit karne aur
 * delete karne ke liye. My Record (show) har role ke liye read-only hai;
 * plain employee apna record bhi edit nahi kar sakta. Har change audit-log
 * mein jati hai.
 */
class EmployeeController extends Controller
{
    /**
     * Employees ki list dikhata hai — search ke saath, 20 per page.
     * Department manager sirf apni department dekhta hai (scope search se
     * pehle lagti hai); admins saari departments dekhte hain.
     */
    public function index(Request $request)
    {
        // Department Manager (2026-12-03): employees dekhta hai, lekin sirf apni
        // department ke — search sameet (scope search filter se PEHLE lagti hai,
        // is liye doosri department ka employee kabhi match nahi kar sakta).
        // Admins saari departments dekhte hain.
        Gate::authorize('view-department-employees');

        $search = $request->input('search');
        $user = auth()->user();
        $managedDepartmentId = $user->isDepartmentManager() ? $user->managedDepartmentId() : null;

        // photoUrl() linked login ki photo par fallback karta hai, is liye 'user'
        // list ke saath eager-load hona chahiye.
        $employees = Employee::with(['department', 'shift', 'user'])
            ->when($managedDepartmentId !== null, fn ($query) => $query->where('department_id', $managedDepartmentId))
            ->when($user->isDepartmentManager() && $managedDepartmentId === null, fn ($query) => $query->whereRaw('1 = 0'))
            // Search GROUPED hai: purana bare orWhere() oopar wali department
            // scope se bahar nikal jata tha — (dept AND name) OR employee_id se
            // doosri department ka employee leak ho jata tha jo employee_id se match kare.
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', '%' . $search . '%')
                        ->orWhere('employee_id', 'like', '%' . $search . '%');
                });
            })
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('employees.index', [
            'employees' => $employees,
            'search' => $search,
        ]);
    }

    /**
     * Naya employee banane ka form dikhata hai — sirf Admin/HR (gate
     * manage-employees). Departments aur shifts ki lists bhi bhejta hai.
     */
    public function create()
    {
        Gate::authorize('manage-employees');

        return view('employees.create', [
            'departments' => Department::orderBy('name')->get(),
            'shifts' => Shift::orderBy('name')->get(),
        ]);
    }

    /**
     * Naya employee save karta hai — sirf super_admin admin/super_admin ya
     * department_manager role de sakta hai; Department Head ke paas department
     * honi chahiye; role, photo aur role sync aik transaction mein hote hain.
     * Banne ke baad seedha Add Login par bhejta hai taa ke login bhool na jaye.
     */
    public function store(Request $request)
    {
        Gate::authorize('manage-employees');

        $data = $request->validate([
            'employee_id' => 'required|string|max:50|unique:employees,employee_id',
            'name' => 'required|string|max:255',
            'designation' => 'nullable|string|max:255',
            // ALMS Information card (Haroon, 2026-12-04): admin-only fields —
            // form unhein sirf manage-employees ko dikhata hai.
            'specialization' => 'nullable|string|max:255',
            'date_of_birth' => 'nullable|date|before:today',
            'category' => 'nullable|in:Faculty,Staff',
            'email' => 'nullable|email|max:255|unique:employees,email',
            'department_id' => 'nullable|exists:departments,id',
            'shift_id' => 'nullable|exists:shifts,id',
            'campus' => 'nullable|string|max:255',
            'role' => 'required|in:employee,hr,it,department_manager,admin,super_admin',
            'is_active' => 'nullable|boolean',
            // Joining date pro-rata entitlement chalati hai (LeaveBalance).
            'joining_date' => 'nullable|date|before_or_equal:today',
            // Create form mein photo input HAI, lekin store() use validate ya save
            // kabhi nahi karta tha — upload chhup kar lost ho jata tha. Plain
            // picture hi, kabhi fingerprint nahi.
            'photo' => ProfilePhotoService::rules(),
        ]);

        // Sirf super_admin doosra admin/super_admin bana sakta hai — warna koi
        // bhi admin apne aap ko ya doosron ko bina oopar wale check ke promote
        // kar leta.
        // Department Manager (2026-12-03): 'department_manager' assign karna bhi
        // sirf super_admin ka kaam hai — admin wali rule.
        if (in_array($data['role'], ['admin', 'super_admin', 'department_manager'], true) && ! auth()->user()->isSuperAdmin()) {
            return back()->withInput()->withErrors(['role' => 'Only a super_admin can make someone an admin, super_admin or department_manager.']);
        }

        // Department Head BINA department ke kuch nahi dekhta aur kuch decide
        // nahi karta — pehli login par nahi, creation par hi fail closed. Saaf
        // message ke saath mana karo, toota hua manager record save karne ke bajaye.
        if ($data['role'] === 'department_manager' && empty($data['department_id'])) {
            return back()->withInput()->withErrors(['department_id' => 'A Department Head must belong to a department — without one the manager sees nothing and cannot approve.']);
        }

        $data['campus'] = $data['campus'] ?? 'CFD Campus';
        $data['is_active'] = $request->boolean('is_active');

        // Employee::$fillable mein 'role' ab nahi hai, is liye create($data) use
        // chhup kar drop kar deta — oopar wale super_admin-only guard ne approve
        // karne ke baad seedha assign karo.
        // Poora create (record + role + photo + role sync + audit) AIK transaction
        // mein hota hai — beech mein fail ho jaye to pehle partial state reh jati
        // thi. (Photo FILE DB ke saath rollback nahi ho sakti; fail hui transaction
        // orphan file chhor sakti hai, jo harmless hai — woh kabhi reference nahi hoti.)
        $role = $data['role'];
        unset($data['role']);
        $employee = DB::transaction(function () use ($data, $role, $request) {
            $employee = Employee::create($data);
            $employee->role = $role;
            $employee->save();

            // Photo ab save karo, jab employee id maujood hai (file ke naam mein
            // wohi id hoti hai).
            if ($request->hasFile('photo')) {
                $employee->photo_path = ProfilePhotoService::store($request->file('photo'), 'employee', (int) $employee->id);
                $employee->save();
                // Photo ko linked login se sync karo, taa ke users.photo_path aur
                // employees.photo_path kabhi drift na karein.
                $this->syncPhotoToUser($employee);
            }

            $this->syncLinkedUserRole($employee);

            AuditLog::record('employee.created', $employee, null, $employee->toArray());

            return $employee;
        });

        // Employee banane se koi login NAHI banta tha, aur admin ko kuch prompt
        // bhi nahi karta tha — naya employee kabhi login hi nahi kar sakta tha.
        // Employee banane ke baad seedha Add Login par jao, yeh employee
        // pre-selected, taa ke login agla step ban jaye, bhoolne ke bajaye.
        return redirect()->route('users.create', ['employee_id' => $employee->id])
            ->with('success', 'Employee added — now create their login account below (already linked to ' . $employee->name . ').');
    }

    /**
     * My Record (Haroon, 2026-12-04): logged-in user ka APNA record, dedicated
     * /my-record route se. Linked employee users.employee_id relation se
     * resolve hota hai, is liye bina link wala login (ya delete hue record ka
     * link) bare 404 ya ghayab nav link ke bajaye saaf dashboard message pata
     * hai. show() ko delegate karta hai taa ke page bilkul aik jaisa ho.
     * Resolution actorEmployee() se hoti hai — linked id, warna woh employee
     * record jis ki email login ki email se match kare (LeaveController::
     * actorEmployeeId() wala fallback). Unlinked owner ab apna record dekhta
     * hai, "admin se link karne ko kahein" wale redirect ke bajaye.
     */
    public function myRecord(Request $request)
    {
        $employee = $this->actorEmployee();

        if (! $employee) {
            return redirect()->route('dashboard')
                ->with('error', 'Your account is not linked to any employee record yet — ask an admin to link it first.');
        }

        return $this->show($request, $employee);
    }

    /**
     * Kaun act kar raha hai — bilkul waisa hi resolve hota hai jaisa
     * LeaveController::actorEmployeeId() mein hai: pehle linked
     * users.employee_id (taaza DB read, hydrated model nahi), warna woh
     * employee record jis ki email login ki email se match kare.
     * Employees.email unique hai, is liye match mein koi ambiguity nahi hai,
     * aur fallback sirf login ki APNI record ke liye ownership ADD karta hai.
     * Jis login ka na link ho na matching record, use 0 milta hai aur woh
     * kuch own nahi karta (fail closed).
     */
    /**
     * Acting user ka Employee record deta hai — pehle linked users.employee_id
     * se, warna actorEmployeeId() (email match) se. Kuch na mile to null.
     */
    protected function actorEmployeeId(): int
    {
        $linked = (int) (DB::table('users')->where('id', auth()->id())->value('employee_id') ?? 0);
        if ($linked > 0) {
            return $linked;
        }

        $email = auth()->user()?->email;

        return $email
            ? (int) (Employee::where('email', $email)->value('id') ?? 0)
            : 0;
    }

    /**
     * Acting user ka linked Employee record — pehle users.employee_id ka link,
     * warna actorEmployeeId() ka email fallback. Koi link ya match na ho to
     * null milta hai (fail closed — kisi aur ka record kabhi nahi). Ownership
     * aur scoping checks is record se karte hain.
     */
    protected function actorEmployee(): ?Employee
    {
        $user = auth()->user();
        $linked = $user?->employee;
        if ($linked) {
            return $linked;
        }

        $actorEmployeeId = $this->actorEmployeeId();

        return $actorEmployeeId > 0 ? Employee::find($actorEmployeeId) : null;
    }

    /**
     * Employee ka read-only ALMS-style record dikhata hai — har role ke liye,
     * apna record dekhne wale ko bhi. Owner ko apni summary (My Today/Month,
     * balances, week, punches, corrections) bhi milti hai. Edit sirf is page
     * par Edit button se milti hai (canEdit). IDOR scope check pehle hota hai.
     */
    public function show(Request $request, Employee $employee)
    {
        $this->authorizeEmployeeAccess($employee);

        // Ownership actorEmployeeId() se aati hai — resolved id, unlinked login
        // ke liye email fallback sameet — taa ke unlinked owner myRecord() se
        // show() tak pahunch kar bhi apni summary (myToday / balances / week)
        // paye, bare read-only record ke bajaye.
        $isOwner = $this->actorEmployeeId() === (int) $employee->id;

        // show() HAMESHA read-only ALMS-style record render karta hai — har role
        // ke liye, Admin/HR/IT/Department Manager ko apna record dekhte hue bhi.
        // Purana code jo edit kar sakta tha use seedha edit form par redirect kar
        // deta tha, is liye woh chaar roles apni Weekly Report, Leave Balances,
        // My Today/Month, punches ya corrections kabhi nahi dekhte the. Edit sirf
        // is page par explicit Edit button se milti hai (canEdit), jo phir bhi
        // authorizeEmployeeEdit() se guzarti hai — form kabhi landing page nahi hota.

        // ALMS weekly report (Haroon, 2026-12-04): ?week=0 is haftay ka hai, -1
        // pichle haftay ka, aur aise hi (sirf guzre hafte, max 12 peeche).
        $weekOffset = (int) $request->query('week', 0);
        $weekOffset = max(-12, min(0, $weekOffset));

        $record = $isOwner ? $this->myRecordSummary($employee, $weekOffset) : null;

        return view('employees.show', [
            'employee' => $employee->load(['department', 'shift', 'user']),
            'isOwner' => $isOwner,
            'canEdit' => $this->canEditEmployee($employee),
            'weekOffset' => $weekOffset,
            'myToday' => $record['myToday'] ?? null,
            'myMonth' => $record['myMonth'] ?? null,
            'myWeek' => $record['myWeek'] ?? null,
            'myBalances' => $record['myBalances'] ?? null,
            'myLeaves' => $record['myLeaves'] ?? collect(),
            'myPunches' => $record['myPunches'] ?? collect(),
            'myCorrections' => $record['myCorrections'] ?? collect(),
        ]);
    }

    /**
     * Employee edit karne ka form dikhata hai — sirf wohi jo edit kar sakte
     * hain (authorizeEmployeeEdit): plain employee ko yahan 403 milta hai.
     */
    public function edit(Employee $employee)
    {
        $this->authorizeEmployeeEdit($employee);

        return view('employees.edit', [
            'employee' => $employee,
            'departments' => Department::orderBy('name')->get(),
            'shifts' => Shift::orderBy('name')->get(),
        ]);
    }

    /**
     * Employee record update karta hai — protected fields (role, active status,
     * identity) sirf admin badal sakta hai; non-admin ki bheji hui values
     * stored values se overwrite hoti hain. Aakhri admin/super_admin ke
     * demote/deactivate guards, step-up password check, aur poora update aik
     * transaction mein. Audit-log hota hai.
     */
    public function update(Request $request, Employee $employee)
    {
        $this->authorizeEmployeeEdit($employee);

        $isAdmin = auth()->user()->isAdmin();

        // Non-admin apna record edit karte hue protected fields submit hi nahi
        // karta (form unhein chhupata hai), is liye woh required nahi hone chahiye.
        $data = $request->validate([
            'employee_id' => 'required|string|max:50|unique:employees,employee_id,' . $employee->id,
            'name' => 'required|string|max:255',
            'designation' => 'nullable|string|max:255',
            // ALMS Information card (Haroon, 2026-12-04): admin-only fields —
            // form unhein sirf manage-employees ko dikhata hai.
            'specialization' => 'nullable|string|max:255',
            'date_of_birth' => 'nullable|date|before:today',
            'category' => 'nullable|in:Faculty,Staff',
            'email' => 'nullable|email|max:255|unique:employees,email,' . $employee->id,
            'department_id' => 'nullable|exists:departments,id',
            'shift_id' => 'nullable|exists:shifts,id',
            'campus' => 'nullable|string|max:255',
            'role' => ($isAdmin ? 'required' : 'nullable') . '|in:employee,hr,it,department_manager,admin,super_admin',
            'is_active' => 'nullable|boolean',
            'joining_date' => 'nullable|date|before_or_equal:today',
            // Edit form mein photo input HAI, lekin update() use validate ya save
            // kabhi nahi karta tha — store() wali silent loss.
            'photo' => ProfilePhotoService::rules(),
            'remove_photo' => 'nullable|boolean',
        ]);

        // Protected fields, editor ke hisaab se (Haroon, voice call 2026-12-04):
        // role aur active status baaki sab ke liye admin-only hain — deactivation
        // / role changes Admin ke paas rehte hain (neeche wale guards phir bhi
        // lagte hain). HR aur IT kisi bhi record ke working fields edit karte
        // hain; Department Manager sirf apni department ke logon ko edit karta
        // hai aur kisi ko us se bahar nahi le jata (koi department / joining-date
        // / ALMS-field changes nahi); aur koi non-admin apni identity ya
        // membership fields khud nahi badalta (employee_id, department, active
        // status, joining date, ALMS fields). Crafted form jo bhi bheje, stored
        // values server-side jeet ti hain.
        $isSelfEdit = $this->actorEmployeeId() === (int) $employee->id;
        $isDm = auth()->user()->isDepartmentManager();
        if (! $isAdmin) {
            $data['role'] = $employee->role;
            $data['is_active'] = $employee->is_active;
            if ($isDm || $isSelfEdit) {
                $data['employee_id'] = $employee->employee_id;
                $data['department_id'] = $employee->department_id;
                $data['joining_date'] = $employee->joining_date;
                // ALMS fields bhi admin-only hain — non-admin apna record edit
                // karte hue unhein set nahi kar sakta, form ne jo bhi bheja ho.
                $data['specialization'] = $employee->specialization;
                $data['date_of_birth'] = $employee->date_of_birth;
                $data['category'] = $employee->category;
            }
            // Privileged user (HR/IT/DM) apna record edit karte hue apni identity
            // dobara nahi likh sakta — name, email aur shift stored values par
            // wapas force hote hain, crafted form ne jo bhi bheja ho. (Apni
            // department mein KISI AUR ko edit karne wala DM yeh fields phir bhi
            // badal sakta hai — yeh block sirf self-edits ke liye hai.)
            if ($isSelfEdit) {
                $data['name'] = $employee->name;
                $data['email'] = $employee->email;
                $data['shift_id'] = $employee->shift_id;
            }
        } else {
            $data['is_active'] = $request->boolean('is_active');
        }

        // UserController wala back-door: plain admin chhup kar super_admin ko
        // demote kar sakta tha jis ki power sirf LINKED LOGIN par ho (employee.role
        // = 'employee', users.role = 'super_admin'): yahan role 'employee' save
        // karna login ko bhi neeche sync kar deta hai. Linked login par rakhi admin
        // role ko sirf super_admin lower kar sakta hai (neeche wale last-admin
        // guards is ke oopar phir bhi lagte hain).
        $linkedUserRole = $employee->user?->role;
        if ($isAdmin && ! auth()->user()->isSuperAdmin()
            && in_array($linkedUserRole, ['admin', 'super_admin'], true)
            && ! in_array($data['role'] ?? $employee->role, ['admin', 'super_admin'], true)) {
            return back()->withInput()->withErrors(['role' => 'This employee\'s admin role lives on the linked login account — only a super_admin can lower it.']);
        }

        // Mirror hole: oopar wala guard sirf LINKED LOGIN ki role check karta hai.
        // Agar admin power sirf EMPLOYEE record par ho (Employee.role = 'admin',
        // users.role = 'employee' — Dec 2026 wali 403 fix kehti hai power kisi bhi
        // record par ho sakti hai), to plain admin role = 'employee' save kar ke
        // syncLinkedUserRole() se demotion propagate karwa sakta tha. Employee
        // record par rakhi admin role ko bhi sirf super_admin lower kar sakta hai
        // (wahi rule jo UserController@update doosri direction mein enforce karta
        // hai). Neeche wale last-admin / last-super_admin guards is ke oopar phir
        // bhi lagte hain, is liye is se aakhri admin khatam nahi ho sakta.
        if ($isAdmin && ! auth()->user()->isSuperAdmin()
            && in_array($employee->role, ['admin', 'super_admin'], true)
            && ! in_array($data['role'] ?? $employee->role, ['admin', 'super_admin'], true)) {
            return back()->withInput()->withErrors(['role' => 'This employee holds an admin role on their own record — only a super_admin can lower it.']);
        }

        // store() wala escalation guard: sirf super_admin role ko admin/
        // super_admin SET kar sakta hai. Role lower karna hamesha allowed hai
        // (demotion safe hai).
        // Department Manager (2026-12-03): 'department_manager' assign karna bhi
        // super_admin-only hai, admin jaisa.
        if ($isAdmin && in_array($data['role'] ?? '', ['admin', 'super_admin', 'department_manager'], true)
            && $data['role'] !== $employee->role && ! auth()->user()->isSuperAdmin()) {
            return back()->withInput()->withErrors(['role' => 'Only a super_admin can make someone an admin, super_admin or department_manager.']);
        }

        // Last-super_admin demote guard: aakhri super_admin ko kabhi demote na
        // karo. NOTE — yahan pehle update() mein koi demote guard tha hi nahi,
        // sirf destroy() mein last-admin guard tha, is liye yeh guard yahan
        // add hua hai, extend nahi. Yeh EFFECTIVE super_admins ginta hai:
        // Employee.role super_admin YA linked login par users.role super_admin
        // (User::countSuperAdmins() maujood nahi hai, is liye count yahan hota
        // hai — dekhein countEffectiveSuperAdmins()). Employee jis ki Employee.role
        // sirf 'admin' ho lekin users.role 'super_admin' ho, woh phir bhi aakhri
        // super_admin hai aur demote nahi ho sakta, kyun ke neeche wala
        // syncLinkedUserRole() users.role ko bhi lower kar deta.
        if ($isAdmin && ($data['role'] ?? $employee->role) !== 'super_admin'
            && ($employee->role === 'super_admin'
                || ($employee->user && $employee->user->role === 'super_admin'))
            && $this->countEffectiveSuperAdmins() <= 1) {
            return back()->withInput()->withErrors(['role' => 'The last super_admin role cannot be changed — make someone else a super_admin first.']);
        }

        // Plain-admin self-demotion hole: purana comment kehta tha "role lower
        // karna hamesha allowed hai (demotion safe hai)" — aisa nahi hai. Admin
        // kabhi apna record khud admin se bahar demote nahi kar sakta (doosra admin
        // kare), aur LAST effective admin (Employee.role YA linked users.role,
        // koi bhi source — destroy() wala union count) kabhi non-admin role par
        // demote nahi ho sakta, warna system mein zero admins reh jate hain.
        // Dono yahan block hain.
        $newRole = $data['role'] ?? $employee->role;
        $holdsAdmin = in_array($employee->role, ['admin', 'super_admin'], true)
            || ($employee->user && in_array($employee->user->role, ['admin', 'super_admin'], true));
        if ($isAdmin && $holdsAdmin && ! in_array($newRole, ['admin', 'super_admin'], true)) {
            if ($employee->user && (int) $employee->user->id === (int) auth()->id()) {
                return back()->withInput()->withErrors(['role' => 'You cannot change your own admin role — ask another admin to do it.']);
            }
            if ($this->countEffectiveAdmins() <= 1) {
                return back()->withInput()->withErrors(['role' => 'The last admin role cannot be changed — make someone else an admin first.']);
            }
        }

        // Deactivation har destroy() guard ko bypass kar deti thi — aakhri
        // admin/super_admin ko deactivate karna use delete karne jaisa hi hai
        // (deactivation neeche linked login ko bhi demote karti hai). Aakhri
        // effective admin / super_admin ko deactivate karna mana hai.
        $deactivating = $isAdmin && $employee->is_active && ! ($data['is_active'] ?? true);
        if ($deactivating && $holdsAdmin && $this->countEffectiveAdmins() <= 1) {
            return back()->withInput()->withErrors(['is_active' => 'The last admin cannot be deactivated — make someone else an admin first.']);
        }
        if ($deactivating
            && ($employee->role === 'super_admin'
                || ($employee->user && $employee->user->role === 'super_admin'))
            && $this->countEffectiveSuperAdmins() <= 1) {
            return back()->withInput()->withErrors(['is_active' => 'The last super_admin cannot be deactivated — make someone else a super_admin first.']);
        }

        // store() wali fail-closed rule: Department Head ke paas department honi
        // hi chahiye. Yeh record ko department_manager banaye baghair department
        // ke promote karna, aur maujooda manager se department hatana, dono cover
        // karta hai. ($data['department_id'] har path mein effective value hai:
        // non-admins ki woh oopar stored value par force ho chuki hoti hai, is liye
        // woh bhi use strip nahi kar sakte.)
        if ($newRole === 'department_manager' && empty($data['department_id'])) {
            return back()->withInput()->withErrors(['department_id' => 'A Department Head must belong to a department — without one the manager sees nothing and cannot approve.']);
        }

        // Step-up auth: admin role lower karne ke liye acting admin ka apna current
        // password chahiye (UserController@update wali rule). Edit form mein "Your
        // current password" field isi liye hai; woh sirf yahan required hai.
        if ($isAdmin && $holdsAdmin && ! in_array($newRole, ['admin', 'super_admin'], true)) {
            $request->validate(['current_password' => ['required', 'current_password']]);
        }

        $data['campus'] = $data['campus'] ?? 'CFD Campus';

        // Employee::$fillable mein 'role' ab nahi hai, is liye update($data) use
        // chhup kar drop kar deta — seedha assign karo. Non-admins role change tak
        // kabhi pahunchte hi nahi: oopar wali branch ne $data['role'] ko stored
        // value par wapas force kar diya tha, aur authorizeEmployeeEdit() pehle hi
        // department manager ko apni department se bahar edit karne se rokta hai.
        // ($newRole oopar self-demotion / last-admin guards ke liye parh liya gaya tha.)
        unset($data['role']);
        unset($data['photo']);
        $removePhoto = $request->boolean('remove_photo');

        // Poora update (record + role + photo + role sync + demote + audit) AIK
        // transaction mein hota hai. File deletes commit ke baad hoti hain, dono
        // purane paths (employee + linked login, deduplicated) par, taa ke drift
        // hui file kabhi orphan na ho.
        $wasActive = (bool) $employee->is_active;
        $old = $employee->toArray();
        $oldPhoto = $employee->photo_path;
        $oldUserPhoto = $employee->user?->photo_path;

        $redirect = DB::transaction(function () use ($request, $employee, $data, $isAdmin, $newRole, $wasActive, $old, $removePhoto) {
            // Oopar wale last-admin / last-super_admin guards check-then-act hain —
            // aakhri do admins ko demote/deactivate karne wali do concurrent updates
            // dono count 2 parhti thin, dono pass hoti thin aur zero admins chhor
            // deti thin (wahi hole jo UserController::update() mein tha, aur
            // destroy() pehle hi band kar chuka hai). Counts YAHAN dobara check
            // karo, write transaction ke andar, admin user/employee rows par lock
            // ke peeche, koi write lagne se pehle. SQLite par lockForUpdate()
            // no-op hai (config/database.php mein documented) aur re-check phir bhi
            // theek doosri read hai.
            if ($isAdmin) {
                User::whereIn('role', ['admin', 'super_admin'])->lockForUpdate()->get();
                Employee::whereIn('role', ['admin', 'super_admin'])->lockForUpdate()->get();
                $freshEmployee = Employee::where('id', $employee->id)->first();
                $freshHoldsAdmin = $freshEmployee !== null
                    && (in_array($freshEmployee->role, ['admin', 'super_admin'], true)
                        || ($freshEmployee->user && in_array($freshEmployee->user->role, ['admin', 'super_admin'], true)));
                $freshHoldsSuper = $freshEmployee !== null
                    && ($freshEmployee->role === 'super_admin'
                        || ($freshEmployee->user && $freshEmployee->user->role === 'super_admin'));
                if ($freshHoldsAdmin && ! in_array($newRole, ['admin', 'super_admin'], true)
                    && $this->countEffectiveAdmins() <= 1) {
                    return back()->withInput()->withErrors(['role' => 'The last admin role cannot be changed — make someone else an admin first.']);
                }
                if ($freshHoldsSuper && $newRole !== 'super_admin'
                    && $this->countEffectiveSuperAdmins() <= 1) {
                    return back()->withInput()->withErrors(['role' => 'The last super_admin role cannot be changed — make someone else a super_admin first.']);
                }
                $freshDeactivating = $freshEmployee !== null && $freshEmployee->is_active && ! ($data['is_active'] ?? true);
                if ($freshDeactivating && $freshHoldsAdmin && $this->countEffectiveAdmins() <= 1) {
                    return back()->withInput()->withErrors(['is_active' => 'The last admin cannot be deactivated — make someone else an admin first.']);
                }
                if ($freshDeactivating && $freshHoldsSuper && $this->countEffectiveSuperAdmins() <= 1) {
                    return back()->withInput()->withErrors(['is_active' => 'The last super_admin cannot be deactivated — make someone else a super_admin first.']);
                }
            }

            $employee->update($data);
            if ($isAdmin && $newRole !== $employee->role) {
                $employee->role = $newRole;
                $employee->save();
            }

            // Edit form ne jo photo bheji hai, use save / remove karo.
            if ($request->hasFile('photo')) {
                $employee->photo_path = ProfilePhotoService::store($request->file('photo'), 'employee', (int) $employee->id);
                $employee->save();
                // users.photo_path ko employee record ke saath sync mein rakho —
                // dono taraf wahi file.
                $this->syncPhotoToUser($employee);
            } elseif ($removePhoto && $employee->photo_path) {
                $employee->photo_path = null;
                $employee->save();
                $this->syncPhotoToUser($employee);
            }

            $this->syncLinkedUserRole($employee);

            // Deactivation ko linked login ki privileges bhi disable karni chahiye.
            // Login khud deactivated employee ke liye pehle hi block hai
            // (LoginRequest::authenticate + har Gate isActiveAccount() mangta hai),
            // lekin linked users.role record inactive rehte hue 'admin'/'hr' nahi
            // rehna chahiye — yahi orphan-admin hole hai. syncLinkedUserRole() ke
            // BAAD demote karo, warna sync employee record se admin role wapas
            // restore kar deta. Reactivation agle update par usi sync se role
            // wapas lati hai.
            if ($wasActive && ! $employee->fresh()->is_active) {
                $this->demoteLinkedUser($employee);
            }

            AuditLog::record('employee.updated', $employee, $old, $employee->fresh()->toArray());

            return redirect()->route($isAdmin ? 'employees.index' : 'dashboard')
                ->with('success', 'Employee updated.');
        });

        foreach (array_unique(array_filter([$oldPhoto, $oldUserPhoto])) as $stale) {
            if ($stale !== $employee->fresh()->photo_path) {
                ProfilePhotoService::delete($stale);
            }
        }

        return $redirect;
    }

    /**
     * Employee delete karta hai — sirf Admin/HR (gate manage-employees).
     * Aakhri admin/super_admin, apna record, aur kisi bhi history (punches,
     * leaves, balances, OT, shift changes, pending corrections) wala employee
     * delete nahi ho sakta — use deactivate karo. Linked login pehle demote
     * hota hai. Audit-log hota hai.
     */
    public function destroy(Employee $employee)
    {
        Gate::authorize('manage-employees');

        // Last-admin guard: apna record kabhi delete na karo, aur aakhri
        // admin/super_admin kabhi delete na karo — system mein hamesha aik admin
        // rehna chahiye.
        // Self-delete comparison users.id vs auth()->id() par strict === thi —
        // PostgreSQL PDO ids ko strings deta hai jab ke session id int rehti hai,
        // is liye guard chhup kar fire hi nahi karta tha (self-delete +
        // self-lockout). Ints ke tor par compare karo.
        if ($employee->user && (int) $employee->user->id === (int) auth()->id()) {
            return back()->withErrors(['employee' => 'You cannot delete your own record.']);
        }
        // Purana guard sirf Employee.role ginta tha — sirf users.role se rakha hua
        // plain admin count nahi hota tha, is liye aakhri effective admin ka
        // employee record delete ho sakta tha. EFFECTIVE admins gino (koi bhi
        // role source).
        if ((in_array($employee->role, ['admin', 'super_admin'], true)
            || ($employee->user && in_array($employee->user->role, ['admin', 'super_admin'], true)))
            && $this->countEffectiveAdmins() <= 1) {
            return back()->withErrors(['employee' => 'The last admin cannot be deleted — make someone else an admin first.']);
        }
        // update() wala blind spot: sirf users.role se rakha hua super_admin bhi
        // aakhri wale ki deletion roke.
        if (($employee->role === 'super_admin'
            || ($employee->user && $employee->user->role === 'super_admin'))
            && $this->countEffectiveSuperAdmins() <= 1) {
            return back()->withErrors(['employee' => 'The last super_admin cannot be deleted — make someone else a super_admin first.']);
        }

        // Jis employee ke punches ya leaves hon, use kabhi hard-delete na karo —
        // history kho jati (leaves cascade-delete ho jati hain, punches orphan ho
        // jate hain). Delete ke bajaye deactivate karo (is_active = false);
        // record reports/audit ke liye rehta hai.
        if ($employee->punches()->exists() || $employee->leaves()->exists()) {
            return back()->withErrors(['employee' => 'This employee has punch/leave history — hard-delete is not possible. Deactivate the employee first (is_active = false).']);
        }

        // Pending punch-correction request kabhi employee ke saath chhup kar
        // cascade-delete nahi honi chahiye (migration 180200 cascadeOnDelete).
        // Delete mana karo — pehle request decide ya reject karo, ya employee ko
        // deactivate karo. (Mana error ke tor par wapas aata hai, oopar wale
        // punch/leave guard ki tarah; kuch delete nahi hota aur kuch audit nahi hota.)
        if (PunchCorrectionRequest::where('employee_id', $employee->id)->where('status', 'pending')->exists()) {
            return back()->withErrors(['employee' => 'This employee has a pending punch-correction request — decide it (approve/reject) first, or deactivate the employee instead of deleting.']);
        }

        // Leave_balances, overtime_approvals aur shift_change_requests par employee
        // FK RESTRICT hai (migration 2026_12_04_000010), is liye wahan koi bhi
        // history row delete ko DB par rokti hai — oopar wale pre-checks sirf
        // punches/leaves aur pending corrections cover karte the. Pehle hi mana
        // karo, wahi friendly deactivate message ke saath, bajaye is ke ke delete
        // RESTRICT se takra kar uncaught 500 de (neeche transaction ke gird wala
        // QueryException catch un cheezon ka backstop hai jo yeh checks miss
        // karein, masalan decided correction).
        if (LeaveBalance::where('employee_id', $employee->id)->exists()) {
            return back()->withErrors(['employee' => 'This employee has leave-balance history — hard-delete is not possible. Deactivate the employee first (is_active = false).']);
        }
        if (OvertimeApproval::where('employee_id', $employee->id)->exists()) {
            return back()->withErrors(['employee' => 'This employee has overtime history — hard-delete is not possible. Deactivate the employee first (is_active = false).']);
        }
        if (ShiftChangeRequest::where('employee_id', $employee->id)->exists()) {
            return back()->withErrors(['employee' => 'This employee has shift-change history — hard-delete is not possible. Deactivate the employee first (is_active = false).']);
        }

        // Employee record delete karne se orphan admin login peeche nahi rehna
        // chahiye — users.employee_id FK se clear ho jata hai (nullOnDelete) lekin
        // users.role 'admin'/'hr' reh jata, is liye unlinked login phir bhi system
        // administer karta. Pehle linked login ko plain employee par demote karo.
        // (Oopar wale last-admin guards pehle hi mana kar dete hain jab yeh shakhs
        // aakhri effective admin ho.)
        // Demote + delete + audit teen alag, unlocked steps the, aur oopar wale
        // last-admin counts check-then-act the — aakhri do admins ko delete karne
        // wali do concurrent deletes dono count 2 dekhti thin aur dono aage barh
        // jati thin, aur demote ke baad fail hui delete peeche demoted login chhor
        // jati thi. Demote, delete aur audit ab AIK transaction mein hain, aur
        // last-admin / last-super_admin counts andar dobara check hote hain
        // (re-check wahi rows parhta hai jo oopar wale guards parhte hain, is liye
        // pehle land hui concurrent delete nazar aati hai).
        $old = $employee->toArray();

        // Photo path(s) delete se PEHLE capture karo — file(s) transaction commit
        // ke baad delete hoti hain, taa ke delete hue employee ki photo disk par
        // (publicly reachable) hamesha na rehti ho.
        $photoPath = $employee->photo_path;
        $linkedPhotoPath = $employee->user?->photo_path;

        // RESTRICT backstop: oopar wale pre-checks ko har history row pakadni
        // chahiye, lekin check aur delete ke beech bani row (ya decided correction,
        // jo pending-only check cover nahi karta) phir bhi RESTRICT FK se takrati
        // hai — aur is catch ke baghair woh uncaught 500 hota. Demote + delete +
        // audit aik transaction hain, is liye RESTRICT fail hone par demote bhi
        // rollback ho jata hai; user ko wahi friendly deactivate message milta hai
        // jo pre-checks dete hain.
        try {
            $result = DB::transaction(function () use ($employee, $old, $photoPath) {
                if ((in_array($employee->role, ['admin', 'super_admin'], true)
                    || ($employee->user && in_array($employee->user->role, ['admin', 'super_admin'], true)))
                    && $this->countEffectiveAdmins() <= 1) {
                    return back()->withErrors(['employee' => 'The last admin cannot be deleted — make someone else an admin first.']);
                }
                if (($employee->role === 'super_admin'
                    || ($employee->user && $employee->user->role === 'super_admin'))
                    && $this->countEffectiveSuperAdmins() <= 1) {
                    return back()->withErrors(['employee' => 'The last super_admin cannot be deleted — make someone else a super_admin first.']);
                }

                $this->demoteLinkedUser($employee);
                // Linked login ki photo bhi clear karo jab woh usi file ki taraf
                // ishara kare, taa ke orphan login use dikhata na rahe.
                $linked = $employee->user;
                if ($linked && $linked->photo_path === $photoPath) {
                    $linked->photo_path = null;
                    $linked->save();
                }
                $employee->delete();

                AuditLog::record('employee.deleted', $employee, $old, null);

                return redirect()->route('employees.index')
                    ->with('success', 'Employee deleted.');
            });
        } catch (\Illuminate\Database\QueryException $e) {
            return back()->withErrors(['employee' => 'This employee has punch/leave/balance/overtime/shift-change history — hard-delete is not possible. Deactivate the employee first (is_active = false).']);
        }

        if (! $employee->exists) {
            foreach (array_unique(array_filter([$photoPath, $linkedPhotoPath])) as $stale) {
                ProfilePhotoService::delete($stale);
            }
        }

        return $result;
    }

    /**
     * My Record attendance: purana show page sirf 9 identity fields tha — koi
     * punches nahi, koi leaves nahi, koi balances nahi, koi month summary nahi.
     * "My Record" kholne wala employee apni attendance ke baare mein kuch nahi
     * dekhta tha. Yeh sirf owner ki apni summary banata hai (us ke punches/
     * leaves, kabhi kisi aur ke nahi) DashboardController::mySummary wali status
     * rules ke saath — Present ke liye 'in' punch chahiye, weekend "Weekend"
     * hai na ke Absent, working day shift khatam hone tak "Not yet" hai,
     * night-shift Out dopehar se pehle pichle din ki hai, holidays aur approved
     * leave kabhi Absent nahi hote, half-day leave = 0.5.
     */
    protected function myRecordSummary(Employee $employee, int $weekOffset = 0): array
    {
        $today = Carbon::today();
        $shift = $employee->shift;

        $mine = AttendancePunch::where('employee_id', $employee->employee_id)
            ->where(function ($q) use ($today, $shift) {
                $q->whereBetween('punch_time', [$today->copy()->startOfDay(), $today->copy()->endOfDay()]);
                if ($shift?->is_night_shift) {
                    $q->orWhere(function ($q2) use ($today) {
                        $nextDay = $today->copy()->addDay();
                        $q2->whereBetween('punch_time', [$nextDay->copy()->startOfDay(), $nextDay->copy()->setTime(12, 0, 0)])
                            ->where('punch_type', 'out');
                    });
                }
            })
            ->orderBy('punch_time')
            ->get();
        $firstIn = $mine->where('punch_type', 'in')->sortBy('punch_time')->first();
        $lastOut = $mine->where('punch_type', 'out')->sortByDesc('punch_time')->first();
        $onLeaveToday = Leave::where('employee_id', $employee->id)
            ->where('status', 'approved')
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $today->toDateString())
            ->exists();
        if ($onLeaveToday) {
            $status = 'On leave';
        } elseif ($mine->isEmpty()) {
            if ($today->dayOfWeekIso >= 6) {
                $status = 'Weekend';
            } elseif ($shift && $shift->end_time && Carbon::now()->gte($today->copy()->setTimeFromTimeString($shift->end_time))) {
                $status = 'Absent';
            } else {
                $status = 'Not yet';
            }
        } elseif (! $firstIn) {
            $status = 'Absent';
        } elseif ($this->recordIsLate($firstIn->punch_time, $shift)) {
            $status = 'Late';
        } else {
            $status = 'Present';
        }
        $todayHours = DayHours::calculate($mine);
        $myToday = [
            'employee' => $employee,
            'shift' => $shift,
            'first_in' => $firstIn?->punch_time,
            'last_out' => $lastOut?->punch_time,
            // Auto check-out (Haroon, 2026-12-04): employee aaj ke check-out ke
            // saath "Auto check-out" dekhta hai jab aakhri Out system-generated
            // ho, kabhi biometric time nahi.
            'last_out_auto' => $lastOut?->source === 'auto',
            'status' => $status,
            'early_out' => $this->recordIsEarlyOut($lastOut?->punch_time, $shift),
            'missing_out' => (bool) $firstIn && ! $lastOut,
            'gross_hours' => $todayHours['gross'],
            'effective_hours' => $todayHours['effective'],
        ];

        $monthStart = $today->copy()->startOfMonth();
        $monthEnd = $shift?->is_night_shift ? $today->copy()->addDay() : $today;
        $monthPunches = AttendancePunch::where('employee_id', $employee->employee_id)
            ->whereBetween('punch_time', [$monthStart->copy()->startOfDay(), $monthEnd->copy()->endOfDay()])
            ->orderBy('punch_time')
            ->get();
        $punchesByDay = $monthPunches->groupBy(fn ($p) => $this->recordShiftDayKey($p, $shift));
        $monthHolidays = Holiday::datesBetween($monthStart->toDateString(), $today->toDateString());

        $halfLeaveDateSet = [];
        foreach (Leave::where('employee_id', $employee->id)->where('status', 'approved')->where('half_day', true)->where('from_date', '<=', $today->toDateString())->where('to_date', '>=', $monthStart->toDateString())->get() as $hl) {
            $halfLeaveDateSet[Carbon::parse($hl->from_date)->toDateString()] = true;
        }

        $byDay = [];
        $presentDays = 0;
        $lateDays = 0;
        foreach ($punchesByDay as $dayKey => $dayPunches) {
            if ($dayKey > $today->toDateString()) {
                continue;
            }
            $dayFirstIn = $dayPunches->where('punch_type', 'in')->sortBy('punch_time')->first();
            $dayLastOut = $dayPunches->where('punch_type', 'out')->sortByDesc('punch_time')->first();
            $byDay[$dayKey] = ['first_in' => $dayFirstIn?->punch_time, 'last_out' => $dayLastOut?->punch_time, 'last_out_auto' => ($dayLastOut?->source ?? null) === 'auto'];
            if ($dayFirstIn) {
                $presentDays += isset($halfLeaveDateSet[$dayKey]) ? 0.5 : 1;
                if ($this->recordIsLate($dayFirstIn->punch_time, $shift)) {
                    $lateDays++;
                }
            }
        }

        $leaveDays = 0;
        $leaveDateSet = [];
        $monthLeaves = Leave::where('employee_id', $employee->id)
            ->where('status', 'approved')
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $monthStart->toDateString())
            ->get();
        foreach ($monthLeaves as $leave) {
            $from = $leave->from_date->greaterThan($monthStart) ? $leave->from_date->toDateString() : $monthStart->toDateString();
            $to = $leave->to_date->lessThan($today) ? $leave->to_date->toDateString() : $today->toDateString();
            $working = 0;
            for ($d = Carbon::parse($from); $d->lte(Carbon::parse($to)); $d->addDay()) {
                if ($d->dayOfWeekIso <= 5 && ! $monthHolidays->contains($d->toDateString())) {
                    $working++;
                    $leaveDateSet[$d->toDateString()] = true;
                    if ($leave->half_day) {
                        $halfLeaveDateSet[$d->toDateString()] = true;
                    }
                }
            }
            $leaveDays += $leave->half_day ? ($working > 0 ? 0.5 : 0) : $working;
        }

        $absentDays = 0;
        $earlyOutDays = 0;
        $missingOutDays = 0;
        $shiftEndToday = ($shift && $shift->end_time) ? $today->copy()->setTimeFromTimeString($shift->end_time) : null;
        for ($d = $monthStart->copy(); $d->lte($today); $d->addDay()) {
            if ($d->dayOfWeekIso >= 6 || $monthHolidays->contains($d->toDateString()) || isset($leaveDateSet[$d->toDateString()])) {
                continue;
            }
            $key = $d->toDateString();
            $day = $byDay[$key] ?? null;
            $dayEnded = ! $d->isSameDay($today) || ($shiftEndToday && Carbon::now()->gte($shiftEndToday));
            if (! ($day['first_in'] ?? null)) {
                if ($dayEnded) {
                    $absentDays++;
                }
                continue;
            }
            if ($this->recordIsEarlyOut($day['last_out'] ?? null, $shift)) {
                $earlyOutDays++;
            }
            if (! ($day['last_out'] ?? null) && $dayEnded) {
                $missingOutDays++;
            }
        }

        $monthDays = [];
        $otMinutesTotal = 0;
        for ($d = $monthStart->copy(); $d->lte($today); $d->addDay()) {
            $key = $d->toDateString();
            $day = $byDay[$key] ?? null;
            $dayFirstIn = $day['first_in'] ?? null;
            $dayLastOut = $day['last_out'] ?? null;
            $dayOtMinutes = 0;
            if ($shift && $dayLastOut && $shift->end_time) {
                $endAt = Carbon::parse($dayLastOut)->copy()->setTimeFromTimeString($shift->end_time);
                $outAt = Carbon::parse($dayLastOut);
                if ($outAt->gt($endAt)) {
                    $dayOtMinutes = $endAt->diffInMinutes($outAt);
                }
            }
            $otMinutesTotal += $dayOtMinutes;
            $dayHours = DayHours::calculate($punchesByDay[$key] ?? collect());
            if ($d->dayOfWeekIso >= 6) {
                $dayStatus = $dayFirstIn ? ($this->recordIsLate($dayFirstIn, $shift) ? 'Late' : 'Present') : 'Weekend';
            } elseif ($monthHolidays->contains($key)) {
                $dayStatus = $dayFirstIn ? ($this->recordIsLate($dayFirstIn, $shift) ? 'Late' : 'Present') : 'Holiday';
            } elseif (isset($leaveDateSet[$key])) {
                $dayStatus = ($dayFirstIn && isset($halfLeaveDateSet[$key])) ? ($this->recordIsLate($dayFirstIn, $shift) ? 'Late' : 'Present') : 'On leave';
            } elseif (! $dayFirstIn) {
                $dayEnd = ($shift && $shift->end_time) ? $d->copy()->setTimeFromTimeString($shift->end_time) : null;
                $dayEnded = ! $d->isSameDay($today) || ($dayEnd && Carbon::now()->gte($dayEnd));
                $dayStatus = $dayEnded ? 'Absent' : 'Not yet';
            } else {
                $dayStatus = $this->recordIsLate($dayFirstIn, $shift) ? 'Late' : 'Present';
            }
            $monthDays[] = [
                'date' => $key,
                'status' => $dayStatus,
                'check_in_status' => $dayFirstIn ? ($this->recordIsLate($dayFirstIn, $shift) ? 'Late' : 'OnTime') : null,
                'check_out_status' => $dayLastOut ? ($this->recordIsEarlyOut($dayLastOut, $shift) ? 'Early Leave' : ($dayOtMinutes > 0 ? 'Extra Time' : 'OnTime')) : null,
                'first_in' => $dayFirstIn ? Carbon::parse($dayFirstIn)->format('h:i A') : null,
                'last_out' => $dayLastOut ? Carbon::parse($dayLastOut)->format('h:i A') : null,
                'ot_hours' => round($dayOtMinutes / 60, 1),
                'gross_hours' => $dayHours['gross'],
                'effective_hours' => $dayHours['effective'],
                'missing_out' => $dayHours['missing_out'],
                // Auto check-out (Haroon, 2026-12-04): din ki aakhri Out shift
                // end par system-generated thi.
                'auto_checkout' => (bool) ($day['last_out_auto'] ?? false),
            ];
        }

        // ALMS weekly report (Haroon, 2026-12-04): requested week ka Monday–
        // Sunday (?week=0 is haftay ka, -1 pichle haftay ka...). Punch data
        // poore hafte ka fetch hota hai taa ke month boundary par phaila hua
        // hafta bhi complete ho.
        $weekStart = $today->copy()->startOfWeek(Carbon::MONDAY)->addWeeks($weekOffset);
        $weekEnd = $weekStart->copy()->endOfWeek(Carbon::SUNDAY);
        $weekPunches = AttendancePunch::where('employee_id', $employee->employee_id)
            ->whereBetween('punch_time', [$weekStart->copy()->startOfDay(), $weekEnd->copy()->endOfDay()])
            ->orderBy('punch_time')
            ->get();
        $weekByDay = $weekPunches->groupBy(fn ($p) => $this->recordShiftDayKey($p, $shift));
        $weekHolidays = Holiday::datesBetween($weekStart->toDateString(), $weekEnd->toDateString());
        $weekLeaveDateSet = [];
        $weekHalfDateSet = [];
        foreach (Leave::where('employee_id', $employee->id)->where('status', 'approved')->where('from_date', '<=', $weekEnd->toDateString())->where('to_date', '>=', $weekStart->toDateString())->get() as $leave) {
            $wFrom = $leave->from_date->greaterThan($weekStart) ? $leave->from_date->toDateString() : $weekStart->toDateString();
            $wTo = $leave->to_date->lessThan($weekEnd) ? $leave->to_date->toDateString() : $weekEnd->toDateString();
            for ($wd = Carbon::parse($wFrom); $wd->lte(Carbon::parse($wTo)); $wd->addDay()) {
                if ($wd->dayOfWeekIso <= 5 && ! $weekHolidays->contains($wd->toDateString())) {
                    $weekLeaveDateSet[$wd->toDateString()] = true;
                    if ($leave->half_day) {
                        $weekHalfDateSet[$wd->toDateString()] = true;
                    }
                }
            }
        }
        $weekDays = [];
        $weekTotalHours = 0.0;
        for ($d = $weekStart->copy(); $d->lte($weekEnd); $d->addDay()) {
            $key = $d->toDateString();
            $dayPunches = $weekByDay[$key] ?? collect();
            $dayFirstIn = $dayPunches->where('punch_type', 'in')->sortBy('punch_time')->first();
            $dayLastOut = $dayPunches->where('punch_type', 'out')->sortByDesc('punch_time')->first();
            $dayOtMinutes = 0;
            if ($shift && $dayLastOut && $shift->end_time) {
                $endAt = Carbon::parse($dayLastOut->punch_time)->copy()->setTimeFromTimeString($shift->end_time);
                $outAt = Carbon::parse($dayLastOut->punch_time);
                if ($outAt->gt($endAt)) {
                    $dayOtMinutes = $endAt->diffInMinutes($outAt);
                }
            }
            $dayHours = DayHours::calculate($dayPunches);
            if ($d->gt($today)) {
                $dayStatus = 'Future';
                $checkOutStatus = null;
            } elseif ($d->dayOfWeekIso >= 6) {
                $dayStatus = $dayFirstIn ? ($this->recordIsLate($dayFirstIn->punch_time, $shift) ? 'Late' : 'Present') : 'Weekend';
                $checkOutStatus = $dayLastOut ? ($this->recordIsEarlyOut($dayLastOut->punch_time, $shift) ? 'Early Leave' : ($dayOtMinutes > 0 ? 'Extra Time' : 'OnTime')) : null;
            } elseif ($weekHolidays->contains($key)) {
                $dayStatus = $dayFirstIn ? ($this->recordIsLate($dayFirstIn->punch_time, $shift) ? 'Late' : 'Present') : 'Holiday';
                $checkOutStatus = $dayLastOut ? ($this->recordIsEarlyOut($dayLastOut->punch_time, $shift) ? 'Early Leave' : ($dayOtMinutes > 0 ? 'Extra Time' : 'OnTime')) : null;
            } elseif (isset($weekLeaveDateSet[$key])) {
                $dayStatus = ($dayFirstIn && isset($weekHalfDateSet[$key])) ? ($this->recordIsLate($dayFirstIn->punch_time, $shift) ? 'Late' : 'Present') : 'Leave';
                $checkOutStatus = $dayLastOut ? ($this->recordIsEarlyOut($dayLastOut->punch_time, $shift) ? 'Early Leave' : ($dayOtMinutes > 0 ? 'Extra Time' : 'OnTime')) : null;
            } elseif (! $dayFirstIn) {
                $dayEnd = ($shift && $shift->end_time) ? $d->copy()->setTimeFromTimeString($shift->end_time) : null;
                $dayEnded = ! $d->isSameDay($today) || ($dayEnd && Carbon::now()->gte($dayEnd));
                $dayStatus = $dayEnded ? 'Absent' : 'Not yet';
                $checkOutStatus = null;
            } else {
                $dayStatus = $this->recordIsLate($dayFirstIn->punch_time, $shift) ? 'Late' : 'Present';
                $checkOutStatus = $dayLastOut ? ($this->recordIsEarlyOut($dayLastOut->punch_time, $shift) ? 'Early Leave' : ($dayOtMinutes > 0 ? 'Extra Time' : 'OnTime')) : null;
            }
            $weekDays[] = [
                'date' => $key,
                'status' => $dayStatus,
                'check_in_status' => $dayFirstIn ? ($this->recordIsLate($dayFirstIn->punch_time, $shift) ? 'Late' : 'OnTime') : null,
                'check_out_status' => $checkOutStatus,
                'first_in' => $dayFirstIn ? Carbon::parse($dayFirstIn->punch_time)->format('h:i A') : null,
                'last_out' => $dayLastOut ? Carbon::parse($dayLastOut->punch_time)->format('h:i A') : null,
                'ot_hours' => round($dayOtMinutes / 60, 1),
                'gross_hours' => $dayHours['gross'],
                'effective_hours' => $dayHours['effective'],
                'missing_out' => $dayHours['missing_out'],
                // Auto check-out (Haroon, 2026-12-04): din ki aakhri Out shift
                // end par system-generated thi. ($dayLastOut yahan punch model
                // hai, $byDay row nahi.)
                'auto_checkout' => ($dayLastOut?->source ?? null) === 'auto',
            ];
            if ($dayHours['gross'] !== null) {
                $weekTotalHours += (float) $dayHours['gross'];
            }
        }
        $myWeek = [
            'label' => $weekStart->format('d M Y') . ' – ' . $weekEnd->format('d M Y'),
            'days' => $weekDays,
            'total_hours' => round($weekTotalHours, 1),
        ];

        return [
            'myToday' => $myToday,
            'myWeek' => $myWeek,
            'myMonth' => [
                'present_days' => $presentDays,
                'late_days' => $lateDays,
                'leave_days' => $leaveDays,
                'absent_days' => $absentDays,
                'early_out_days' => $earlyOutDays,
                'missing_out_days' => $missingOutDays,
                'ot_hours' => round($otMinutesTotal / 60, 1),
                'days' => $monthDays,
                'month_label' => $today->format('F Y'),
            ],
            'myBalances' => LeaveBalance::forEmployee($employee->id, $today->year),
            'myLeaves' => Leave::with('decidedBy')->where('employee_id', $employee->id)->latest()->take(10)->get(),
            'myPunches' => AttendancePunch::where('employee_id', $employee->employee_id)->latest('punch_time')->take(10)->get(),
            'myCorrections' => PunchCorrectionRequest::with('decidedBy')->where('employee_id', $employee->id)->latest()->take(10)->get(),
        ];
    }

    /** Late rule, DashboardController::isLate jaisi (late_time + grace). */
    protected function recordIsLate($firstIn, $shift): bool
    {
        if (! $firstIn || ! $shift || ! $shift->late_time) {
            return false;
        }
        $lateAt = Carbon::parse($firstIn)->copy()->setTimeFromTimeString($shift->late_time)->addMinutes((int) ($shift->grace_minutes ?? 0));

        return Carbon::parse($firstIn)->gt($lateAt);
    }

    /** Early-out rule, DashboardController::isEarlyOut jaisi. */
    protected function recordIsEarlyOut($lastOut, $shift): bool
    {
        if (! $lastOut || ! $shift || ! $shift->min_exit_time) {
            return false;
        }
        $minExit = Carbon::parse($lastOut)->copy()->setTimeFromTimeString($shift->min_exit_time);

        return Carbon::parse($lastOut)->lt($minExit);
    }

    /** Night-shift day key, DashboardController::shiftDayKey jaisi. */
    protected function recordShiftDayKey($punch, $shift): string
    {
        $at = Carbon::parse($punch->punch_time);
        if ($shift && ($shift->is_night_shift ?? false) && $punch->punch_type === 'out' && $at->hour < 12) {
            return $at->copy()->subDay()->toDateString();
        }

        return $at->toDateString();
    }

    /**
     * IDOR scope check: admin koi bhi record khol sakta hai; department
     * manager sirf APNI department ke records khol sakta hai (direct URL /
     * IDOR sameet), warna 403; baaki sab sirf apna linked employee record.
     */
    protected function authorizeEmployeeAccess(Employee $employee): void
    {
        if (auth()->user()->isAdmin()) {
            return;
        }

        // HR ko READ-ONLY directory access milti hai (gate
        // view-department-employees) — show() HR ke liye 403 tha kyun ke wahan
        // koi HR branch thi hi nahi, aur employees list HR ko Edit link dikhati
        // thi jo hamesha 403 hi deta tha. HR koi bhi record VIEW kar sakta hai;
        // edits phir bhi authorizeEmployeeEdit() se guzarte hain (admin + apna
        // record hi).
        if (auth()->user()->isHr()) {
            return;
        }

        if (auth()->user()->isDepartmentManager()) {
            $managed = auth()->user()->managedDepartmentId();
            if ($managed !== null && (int) $employee->department_id === $managed) {
                return;
            }
            abort(403, 'You can only view/edit employees of your own department.');
        }

        // employee_id vs employee PK par strict !== tha — dono taraf int-cast
        // karo, har doosre owner check ki tarah. authorizeEmployeeEdit() mein
        // bhi wahi fix hai.
        // Ownership actorEmployeeId() se aati hai — resolved id, email fallback
        // sameet — warna unlinked owner yahan 403 khata hai jab ke myRecord()
        // ne us ka record resolve kar liya tha.
        if ($this->actorEmployeeId() !== (int) $employee->id) {
            abort(403, 'You can only view/edit your own record.');
        }
    }

    /**
     * Kaun employee record EDIT kar sakta hai (Haroon, voice call 2026-12-04):
     * plain Employee kabhi edit NAHI karta — apna record bhi nahi, direct URL
     * se bhi nahi (My Record un ke liye VIEW-ONLY hai). Edit un logon ki hai jo
     * record manage karte hain: Admin (koi bhi record), HR aur IT (koi bhi
     * record — HR staff record ka owner hai), aur Department Manager, lekin
     * sirf APNI department ke employees. Plain Employee ko edit/update par
     * 403 milta hai.
     */
    protected function canEditEmployee(Employee $employee): bool
    {
        $user = auth()->user();

        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isHr() || $user->isIt()) {
            return true;
        }

        if ($user->isDepartmentManager()) {
            $managed = $user->managedDepartmentId();

            return $managed !== null && (int) $employee->department_id === $managed;
        }

        return false;
    }

    /**
     * IDOR scope check (EDIT/UPDATE): view se sakht — plain Employee ko apne
     * record par bhi 403 milta hai (My Record un ke liye read-only hai; dekhein
     * canEditEmployee()). Sirf admin koi bhi record edit kar sakta hai; HR / IT
     * koi bhi record edit kar sakte hain; Department Manager sirf apni
     * department ke employees edit kar sakta hai.
     */
    protected function authorizeEmployeeEdit(Employee $employee): void
    {
        if (! $this->canEditEmployee($employee)) {
            abort(403, 'Only HR, IT, Department Manager or Admin can edit employee records. Your record is read-only.');
        }
    }

    /**
     * DISTINCT effective super_admin holders gino. Holder woh employee hai jis
     * ki Employee.role super_admin hai, ya woh login jis ki users.role
     * super_admin hai (employee_id se linked, ya unlinked — unlinked
     * super_admin login phir bhi count hota hai, woh phir bhi system
     * administer karta hai). Employee id par union hai taa ke dono records
     * par role rakhne wala aik shakhs aik dafa gina jaye.
     */
    protected function countEffectiveSuperAdmins(): int
    {
        $employeeIds = Employee::where('role', 'super_admin')->pluck('id');
        $userEmployeeIds = User::where('role', 'super_admin')->whereNotNull('employee_id')->pluck('employee_id');
        $unlinkedSuperAdminUsers = User::where('role', 'super_admin')->whereNull('employee_id')->count();

        return $employeeIds->merge($userEmployeeIds)->unique()->count() + $unlinkedSuperAdminUsers;
    }

    /**
     * DISTINCT effective admin/super_admin holders gino. countEffective-
     * SuperAdmins() wali union logic, lekin dono admin roles ke liye:
     * Employee.role YA users.role (linked ya unlinked).
     */
    protected function countEffectiveAdmins(): int
    {
        $employeeIds = Employee::whereIn('role', ['admin', 'super_admin'])->pluck('id');
        $userEmployeeIds = User::whereIn('role', ['admin', 'super_admin'])->whereNotNull('employee_id')->pluck('employee_id');
        $unlinkedAdminUsers = User::whereIn('role', ['admin', 'super_admin'])->whereNull('employee_id')->count();

        return $employeeIds->merge($userEmployeeIds)->unique()->count() + $unlinkedAdminUsers;
    }

    /**
     * Linked login account ko plain 'employee' par demote karo (explicit
     * assignment — users.role mass-assignable nahi hai). Employee delete aur
     * deactivation par use hota hai taa ke orphan admin login apne employee
     * record ke baghair zinda na rahe (P1 Security).
     */
    protected function demoteLinkedUser(Employee $employee): void
    {
        $user = $employee->user;
        if ($user && $user->role !== 'employee') {
            $user->role = 'employee';
            $user->save();
        }
    }

    /**
     * Linked login ki photo ko employee record ke saath step mein rakho —
     * users.photo_path aur employees.photo_path mein WAHI file hoti hai, taa
     * ke photoUrl() ko kabhi fallback na karna pare aur dono columns kabhi
     * drift na karein (drift hi replace/remove par files orphan karti thi).
     */
    protected function syncPhotoToUser(Employee $employee): void
    {
        $user = $employee->user;
        if ($user && $user->photo_path !== $employee->photo_path) {
            $user->photo_path = $employee->photo_path;
            $user->save();
        }
    }

    /**
     * Linked login account ki Gate role (users.role) ko employee record wali HR
     * role se sync karo. users.role Gate authority hai; Employee.role HR
     * record hai — dono ko drift nahi karna chahiye.
     */
    protected function syncLinkedUserRole(Employee $employee): void
    {
        // users.role mass-assignable NAHI hai, is liye $user->update(['role' =>
        // ...]) write ko chhup kar drop kar deta. Sirf explicit assignment.
        $user = $employee->user;
        if ($user && $user->role !== $employee->role) {
            $user->role = $employee->role;
            $user->save();
        }
    }
}
