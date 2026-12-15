<?php

namespace App\Http\Controllers;

use App\Models\ApprovalRequest;
use App\Models\AttendancePunch;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Support\CaseInsensitiveUnique;
use App\Support\LikeSearch;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\LeaverChecklist;
use App\Models\OvertimeApproval;
use App\Models\PunchCorrectionRequest;
use App\Models\Shift;
use App\Models\ShiftChangeRequest;
use App\Models\SentAttendanceAlert;
use App\Models\User;
use App\Services\DayHours;
use App\Services\EmployeeDeletionService;
use App\Services\WorkSchedule;
use App\Services\BulkPhotoService;
use App\Services\ProfilePhotoService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class EmployeeController extends Controller
{
    public function index(Request $request)
    {
        // Department Manager (2026-12-03): views employees, but ONLY
        // their own department - search included (the scope applies
        // before the search filter, so another department's employee
        // can never match). Admins see all departments. A viewer who
        // is neither a Head nor Admin/HR reached this list only
        // through the role toggle / a per-user grant, and sees ONLY
        // their own row (H-2 fix, review 2026-12-07).
        Gate::authorize('view-department-employees');

        $search = $request->input('search');
        // Q7 (security audit 2026-12-08): LIKE wildcard escape -
        // `%` ya `_` search mein aaye to woh wildcard na banein.
        // $search khud view ko waisa hi jata hai jaisa user ne
        // likha, query mein sirf $likeSearch istemal hota hai.
        $likeSearch = LikeSearch::pattern((string) $search);
        // C7: department + Active/Inactive filters. Department list is
        // scoped the same way as the rows (a Head only ever sees their
        // own departments), so the dropdown can never leak another
        // department.
        $departmentId = $request->input('department_id');
        $status = $request->input('status'); // '', 'active', 'inactive'
        $user = auth()->user();
        // Acting Head (Haroon, 2026-12-06, Phase 3): a user heads
        // their own department as a real Head, plus every
        // department they are delegated to act for.
        $headDepartmentIds = $user->headDepartmentIds();
        $isHeadScoped = $user->isDepartmentManager() || $user->hasActiveDelegation();

        // H-2 fix (review 2026-12-07): a non-Head viewer who is not
        // Admin/HR got here through the toggle / a per-user grant
        // and used to see EVERY employee - the toggle promises only
        // their own record. Force them to their own row (Daily
        // Report pattern, ReportController::daily()). This is a
        // query scope, NOT a display filter - it applies before the
        // search, so another employee can never match. An unlinked
        // viewer (actor id 0) sees nothing, never everyone.
        $isOwnRowScoped = ! $user->isAdmin() && ! $user->isHr() && ! $isHeadScoped;
        $ownEmployeeId = $isOwnRowScoped ? $this->actorEmployeeId() : 0;
        $ownDepartmentId = null;
        if ($isOwnRowScoped && $ownEmployeeId > 0) {
            $ownDepartmentId = Employee::where('id', $ownEmployeeId)->value('department_id');
        }

        // Round 6 P1 N+1: photoUrl() falls back to the linked login's
        // photo, so 'user' must be eager-loaded with the list.
        $employees = Employee::with(['department', 'shift', 'user'])
            ->when($isHeadScoped && $headDepartmentIds !== [], fn ($query) => $query->whereIn('department_id', $headDepartmentIds))
            ->when($isHeadScoped && $headDepartmentIds === [], fn ($query) => $query->whereRaw('1 = 0'))
            ->when($isOwnRowScoped, fn ($query) => $query->where('id', $ownEmployeeId > 0 ? $ownEmployeeId : -1))
            // Search is GROUPED: the old bare orWhere() escaped the
            // department scope above - (dept AND name) OR employee_id
            // leaked another department's employee matching employee_id.
            ->when($search, function ($query) use ($likeSearch) {
                $query->where(function ($q) use ($likeSearch) {
                    $q->whereRaw("LOWER(name) LIKE LOWER(?) ESCAPE '\\'", [$likeSearch])
                        ->orWhereRaw("LOWER(employee_id) LIKE LOWER(?) ESCAPE '\\'", [$likeSearch]);
                });
            })
            // C7: department + status filters (intersect with the scope
            // above - a Head filtering by another department sees nothing).
            ->when($departmentId, fn ($query) => $query->where('department_id', $departmentId))
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        // C7: "Showing X of Y" - Y is everyone in scope, before any
        // search/filter, so the count tells the truth about the list.
        // Own-row viewers count only themselves (1, or 0 unlinked).
        $totalCount = Employee::query()
            ->when($isHeadScoped && $headDepartmentIds !== [], fn ($query) => $query->whereIn('department_id', $headDepartmentIds))
            ->when($isHeadScoped && $headDepartmentIds === [], fn ($query) => $query->whereRaw('1 = 0'))
            ->when($isOwnRowScoped, fn ($query) => $query->where('id', $ownEmployeeId > 0 ? $ownEmployeeId : -1))
            ->count();
        $filterDepartments = Department::orderBy('name')
            ->when($isHeadScoped && $headDepartmentIds !== [], fn ($query) => $query->whereIn('id', $headDepartmentIds))
            ->when($isHeadScoped && $headDepartmentIds === [], fn ($query) => $query->whereRaw('1 = 0'))
            ->when($isOwnRowScoped && $ownDepartmentId !== null, fn ($query) => $query->where('id', $ownDepartmentId))
            ->when($isOwnRowScoped && $ownDepartmentId === null, fn ($query) => $query->whereRaw('1 = 0'))
            ->get();

        return view('employees.index', [
            'employees' => $employees,
            'search' => $search,
            'departmentId' => $departmentId,
            'status' => $status,
            'totalCount' => $totalCount,
            'filterDepartments' => $filterDepartments,
        ]);
    }

    public function create(Request $request)
    {
        Gate::authorize('manage-employee-records');

        // F5: department detail se "Add Employee" dabao to woh department pehle se selected ho - ?department_id=... query se aata hai.
        $selectedDepartmentId = $request->input('department_id');

        return view('employees.create', [
            'departments' => Department::orderBy('name')->get(),
            'shifts' => Shift::orderBy('name')->get(),
            'selectedDepartmentId' => $selectedDepartmentId,
        ]);
    }

    public function store(Request $request)
    {
        Gate::authorize('manage-employee-records');

        $data = $request->validate([
            'employee_id' => ['required', 'string', 'max:50', new CaseInsensitiveUnique('employees', 'employee_id')],
            'name' => 'required|string|max:255',
            'designation' => 'nullable|string|max:255',
            // ALMS Information card (Haroon, 2026-12-04): admin-only
            // fields - the form only shows them to manage-employees.
            'specialization' => 'nullable|string|max:255',
            'date_of_birth' => 'nullable|date|before:today',
            'category' => 'nullable|in:Faculty,Staff',
            'email' => ['nullable', 'email', 'max:255', new CaseInsensitiveUnique('employees', 'email')],
            'department_id' => 'nullable|exists:departments,id',
            'shift_id' => 'nullable|exists:shifts,id',
            'campus' => 'nullable|string|max:255',
            'role' => 'required|in:employee,hr,it,department_manager,admin,super_admin',
            'is_active' => 'nullable|boolean',
            // Biometric consent (Haroon, 2026-12-06 - E1): Admin/HR
            // form se. Checkbox na ho to null aata hai - neeche
            // boolean() se pakka kiya jata hai.
            'biometric_consent' => 'nullable|boolean',
            // Joining date drives pro-rata entitlement (LeaveBalance).
            'joining_date' => 'nullable|date|before_or_equal:today',
            // Schedule (2026-12-05): employee ka weekly off-days
            // override (ISO 1-7). NULL = shift ke off days.
            'off_days' => 'nullable|array',
            'off_days.*' => 'integer|between:1,7',
            // Schedule form teen states bhejta hai (default/custom/
            // none) - off_days_mode form-only hai, save nahi hota.
            'off_days_mode' => 'nullable|in:default,custom,none',
            // Per-employee auto check-out (Haroon, 2026-12-06):
            // NULL = shift ke peeche chalo (ON jaisa), false =
            // kabhi auto check-out nahi.
            'auto_checkout_enabled' => 'nullable|boolean',
            // My Record check (2026-12-04): the create form HAS a photo
            // input, but store() never validated or saved it - the upload
            // was silently lost. Plain picture only, never a fingerprint.
            'photo' => ProfilePhotoService::rules(),
        ]);

        // Schedule (2026-12-05): mode ko off_days mein badlo -
        // default = NULL, none = [] (7 din kaam), custom = chune
        // hue din. Mode khud save nahi hota.
        $data['off_days'] = static::normaliseOffDaysInput($request);
        unset($data['off_days_mode']);

        // Per-employee auto check-out (Haroon, 2026-12-06):
        // checkbox unchecked ho to field hidden 0 ke saath aata
        // hai - boolean() se false likho; checked ho to true.
        // (NULL sirf purani rows ke liye hai, form se kabhi NULL
        // nahi aata.)
        $data['auto_checkout_enabled'] = $request->boolean('auto_checkout_enabled');

        // Standalone admin (Haroon, 2026-12-06): admin / super_admin
        // can NEVER be set from the employee form - not even by a
        // super_admin. Admin logins are standalone accounts created
        // on the Users page, never linked to an employee. (Haroon's
        // own record 7044 already holds super_admin and stays exactly
        // as-is - this only blocks NEW assignments.)
        if (in_array($data['role'], ['admin', 'super_admin'], true)) {
            return back()->withInput()->withErrors(['role' => 'Admin and super_admin roles cannot be set from the employee form - create a standalone login on the Users page instead.']);
        }

        // Only a super_admin may create another admin/super_admin
        // (Panel Round 2, P4 #3) - otherwise any admin could promote
        // themselves or others with no check above them.
        // Department Manager (2026-12-03): ONLY super_admin may
        // assign 'department_manager' - same rule as admin.
        if (in_array($data['role'], ['admin', 'super_admin', 'department_manager'], true) && ! auth()->user()->isSuperAdmin()) {
            return back()->withInput()->withErrors(['role' => 'Only a super_admin can make someone an admin, super_admin or department_manager.']);
        }

        // Two-step approval (2026-12-04, P1-2): a Department Head
        // WITHOUT a department sees nothing and decides nothing - fail
        // closed at creation, not at first login. Refuse, with a clear
        // message, instead of saving a broken manager record.
        if ($data['role'] === 'department_manager' && empty($data['department_id'])) {
            return back()->withInput()->withErrors(['department_id' => 'A Department Head must belong to a department - without one the manager sees nothing and cannot approve.']);
        }

        $data['campus'] = $data['campus'] ?? 'CFD Campus';
        // HR full responsibilities (Haroon, 2026-12-07): HR adds
        // the record but never sets its Status - a record HR
        // creates is always Active; only an admin may create it
        // inactive. (Role is already guarded above: HR cannot set
        // admin / super_admin / department_manager.)
        $data['is_active'] = auth()->user()->isAdmin() ? $request->boolean('is_active') : true;
        // Role bhi HR nahi badalti (Haroon, 2026-12-08): HR ki
        // banayi record hamesha plain Employee hoti hai - HR ya IT
        // record sirf admin bana sakta hai. Yeh update() wala
        // force-back hi hai, sirf create par; form mein Role select
        // admin ko hi dikhta hai, lekin crafted request se bhi HR
        // hr / it role nahi de sakta. Yeh upar wala admin /
        // super_admin / department_manager guard NAHI hai, woh
        // alag se rehta hai.
        if (! auth()->user()->isAdmin()) {
            $data['role'] = 'employee';
        }

        // Round 6: Employee::$fillable no longer contains 'role', so
        // create($data) would silently drop it - assign explicitly,
        // after the super_admin-only guard above has approved it.
        // Round 6 P2: the whole create (record + role + photo + role
        // sync + audit) lands in ONE transaction - a failure mid-way
        // used to leave partial state. (The photo FILE itself cannot
        // roll back with the DB; a failed transaction may leave an
        // orphan file, which is harmless - it is never referenced.)
        $role = $data['role'];
        unset($data['role']);
        $employee = DB::transaction(function () use ($data, $role, $request) {
            $employee = Employee::create($data);
            $employee->role = $role;
            $employee->save();

            // Biometric consent (Haroon, 2026-12-06 - E1): creation
            // par grant ho to waqt darj karo (validation + fillable
            // se 'biometric_consent' aa gaya hai, timestamp yahan).
            if ($request->boolean('biometric_consent')) {
                $employee->biometric_consent_at = now();
                $employee->save();
            }

            // My Record check (2026-12-04): save the uploaded photo now
            // that the employee id exists (the file name carries it).
            if ($request->hasFile('photo')) {
                $employee->photo_path = ProfilePhotoService::store($request->file('photo'), 'employee', (int) $employee->id);
                $employee->save();
                // Round 6 P1: sync the photo to the linked login, so
                // users.photo_path and employees.photo_path never drift.
                $this->syncPhotoToUser($employee);
                // Bulk photo (Haroon, 2026-12-07): direct photo jeet-ti
                // hai, is employee ki staged photo ab bekar hai.
                BulkPhotoService::discardStaged((string) $employee->employee_id);
            } else {
                // Bulk photo (Haroon, 2026-12-07): direct photo nahi
                // aayi to staged photo (employee ID se) attach karo,
                // na mile to skip, employee save kabhi fail nahi hoti.
                BulkPhotoService::attachStaged($employee);
            }

            $this->syncLinkedUserRole($employee);

            AuditLog::record('employee.created', $employee, null, $employee->toArray());

            return $employee;
        });

        // Fix (Role Test Admin): creating an employee created NO login, and
        // nothing prompted the admin to make one - the new employee could
        // never log in. After creating the employee, go straight to Add
        // Login with this employee pre-selected, so the login is created
        // as the next step instead of being forgotten.
        // HR full responsibilities (Haroon, 2026-12-07): HR cannot
        // open the Users page (admin-only), so an HR add lands back
        // on the directory instead of the Add Login page.
        $redirect = auth()->user()->can('manage-employees')
            ? redirect()->route('users.create', ['employee_id' => $employee->id])
                ->with('success', 'Employee added - now create their login account below (already linked to ' . $employee->name . ').')
            : redirect()->route('employees.index')
                ->with('success', 'Employee added.');

        // Bulk photo (Haroon, 2026-12-07): photo nahi lagi to skip
        // list mein daalo, user ko pata chale kis ki photo baaki hai.
        if ($employee->photo_path === null) {
            $redirect->with('photo_skipped', [['employee_id' => $employee->employee_id, 'name' => $employee->name]]);
        }

        return $redirect;
    }

    /**
     * My Record (Haroon, 2026-12-04 - URGENT fix): the logged-in
     * user's OWN record via the dedicated /my-record route. Resolves
     * the linked employee through the users.employee_id relation, so
     * a login with no link (or a link to a deleted record) gets a
     * clear dashboard message instead of a vanished nav link or a
     * bare 404. Delegates to show() so the page is identical.
     * Role Testing Round 8 (F-EMP-1): resolution goes through
     * actorEmployee() - linked id, else the employee record whose
     * email matches the login's email (same fallback as
     * LeaveController::actorEmployeeId(), Master Report 7
     * Technical P1-1). An unlinked owner now sees their own record
     * instead of the "ask an admin to link it first" redirect.
     */
    public function myRecord(Request $request)
    {
        $employee = $this->actorEmployee();

        if (! $employee) {
            return redirect()->route('dashboard')
                ->with('error', 'Your account is not linked to any employee record yet - ask an admin to link it first.');
        }

        return $this->show($request, $employee);
    }

    /**
     * Who is acting, resolved the same way as
     * LeaveController::actorEmployeeId() (Master Report 7,
     * Technical P1-1 - Role Testing Round 8, F-EMP-1): the linked
     * users.employee_id first (fresh DB read, not the hydrated
     * model), else the employee record whose email matches the
     * login's email. Employees.email is unique, so the match is
     * unambiguous, and the fallback only ever ADDS ownership for
     * the login's own record. A login with neither a link nor a
     * matching record gets 0 and owns nothing (fail closed).
     */
    protected function actorEmployeeId(): int
    {
        $linked = (int) (DB::table('users')->where('id', auth()->id())->value('employee_id') ?? 0);
        if ($linked > 0) {
            return $linked;
        }

        $email = auth()->user()?->email;

        // Full-function audit 2026-12-05: email fallback is
        // case-insensitive (LOWER(TRIM())) - isLeaveOwner() already
        // compares this way; a login whose email case differs from
        // the employee email resolved as owner in destroy() but as
        // nobody here (show/edit/approve/scope), a 403 for the owner.
        return $email
            ? (int) (Employee::whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower(trim($email))])->value('id') ?? 0)
            : 0;
    }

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

    public function show(Request $request, Employee $employee)
    {
        $this->authorizeEmployeeAccess($employee);

        // Role Testing Round 8 (F-EMP-1): ownership via
        // actorEmployeeId() - the resolved id, including the email
        // fallback for an unlinked login - so an unlinked owner
        // reaching show() through myRecord() still gets their own
        // summary (myToday / balances / week) instead of a bare
        // read-only record.
        $isOwner = $this->actorEmployeeId() === (int) $employee->id;

        // Round 6 P1 (Expert decision): show() ALWAYS renders the
        // read-only ALMS-style record - for every role, including
        // Admin/HR/IT/Department Manager viewing their OWN record.
        // The old code redirected anyone who could edit straight to
        // the edit form, so those four roles NEVER saw their own
        // Weekly Report, Leave Balances, My Today/Month, punches or
        // corrections. Editing stays available only via the explicit
        // Edit button on this page (canEdit), which still goes through
        // authorizeEmployeeEdit() - the form is never the landing page.

        // ALMS weekly report (Haroon, 2026-12-04): ?week=0 is this
        // week, -1 last week, and so on (past weeks only, max 12 back).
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

    public function edit(Employee $employee)
    {
        $this->authorizeEmployeeEdit($employee);

        return view('employees.edit', [
            'employee' => $employee,
            'departments' => Department::orderBy('name')->get(),
            'shifts' => Shift::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Employee $employee)
    {
        $this->authorizeEmployeeEdit($employee);

        $isAdmin = auth()->user()->isAdmin();

        // Non-admin editing their OWN record never submits the protected
        // fields (the form hides them), so they must not be required.
        $data = $request->validate([
            'employee_id' => ['required', 'string', 'max:50', new CaseInsensitiveUnique('employees', 'employee_id', (int) $employee->id)],
            'name' => 'required|string|max:255',
            'designation' => 'nullable|string|max:255',
            // ALMS Information card (Haroon, 2026-12-04): admin-only
            // fields - the form only shows them to manage-employees.
            'specialization' => 'nullable|string|max:255',
            'date_of_birth' => 'nullable|date|before:today',
            'category' => 'nullable|in:Faculty,Staff',
            'email' => ['nullable', 'email', 'max:255', new CaseInsensitiveUnique('employees', 'email', (int) $employee->id)],
            'department_id' => 'nullable|exists:departments,id',
            'shift_id' => 'nullable|exists:shifts,id',
            'campus' => 'nullable|string|max:255',
            'role' => ($isAdmin ? 'required' : 'nullable') . '|in:employee,hr,it,department_manager,admin,super_admin',
            'is_active' => 'nullable|boolean',
            // Biometric consent (Haroon, 2026-12-06 - E1): Admin/HR
            // form se (neeche boolean() se pakka kiya jata hai).
            'biometric_consent' => 'nullable|boolean',
            'joining_date' => 'nullable|date|before_or_equal:today',
            // Schedule (2026-12-05): employee ka weekly off-days
            // override (ISO 1-7). NULL = shift ke off days.
            'off_days' => 'nullable|array',
            'off_days.*' => 'integer|between:1,7',
            // Schedule form teen states bhejta hai (default/custom/
            // none) - off_days_mode form-only hai, save nahi hota.
            'off_days_mode' => 'nullable|in:default,custom,none',
            // Per-employee auto check-out (Haroon, 2026-12-06):
            // NULL = shift ke peeche chalo (ON jaisa), false =
            // kabhi auto check-out nahi.
            'auto_checkout_enabled' => 'nullable|boolean',
            // My Record check (2026-12-04): the edit form HAS a photo
            // input, but update() never validated or saved it - same
            // silent loss as store().
            'photo' => ProfilePhotoService::rules(),
            'remove_photo' => 'nullable|boolean',
        ]);

        // Schedule (2026-12-05): mode ko off_days mein badlo.
        // Mode aur off_days dono na milein to stored value rehti
        // hai (purana caller / bina field ke update wipe na kare).
        // DM/self-edit ka protected block neeche phir bhi stored
        // value force karta hai.
        $data['off_days'] = static::normaliseOffDaysInput($request, $employee->off_days);
        unset($data['off_days_mode']);

        // Per-employee auto check-out (Haroon, 2026-12-06): field
        // ho to wohi save karo, warna stored value rehti hai -
        // bina field ke update wipe na kare (off_days jaisa hi
        // rule). Form mein hidden 0 hota hai, is liye field
        // hamesha aata hai jab form mein dikh raha ho.
        if ($request->has('auto_checkout_enabled')) {
            $data['auto_checkout_enabled'] = $request->boolean('auto_checkout_enabled');
        } else {
            $data['auto_checkout_enabled'] = $employee->auto_checkout_enabled;
        }

        // Protected fields, by editor (Haroon, voice call 2026-12-04):
        // role and active status are admin-only for everyone else -
        // deactivation / role changes stay with Admin (the guards
        // below still apply). HR and IT edit any record's working
        // fields; a Department Manager edits only their own
        // department's people and never moves anyone out of it (no
        // department / joining-date / ALMS-field changes); and NOBODY
        // non-admin changes their OWN identity or membership fields
        // (employee_id, department, active status, joining date,
        // ALMS fields). Whatever a crafted form sends, the stored
        // values win server-side.
        $isSelfEdit = $this->actorEmployeeId() === (int) $employee->id;
        $isDm = auth()->user()->isDepartmentManager();
        if (! $isAdmin) {
            $data['role'] = $employee->role;
            $data['is_active'] = $employee->is_active;
            // Employee ID (Haroon, 2026-12-07): sirf Admin aur HR
            // badal sakte hain - IT / DM / apna record kabhi nahi.
            // DM aur self-edit neeche wale block mein pehle hi
            // wapas hote hain; yeh line IT ko pakadti hai, jo form
            // mein field kabhi nahi dekhta (view gate) lekin
            // crafted request bhej sakta tha.
            if (! auth()->user()->isHr()) {
                $data['employee_id'] = $employee->employee_id;
            }
            if ($isDm || $isSelfEdit) {
                $data['employee_id'] = $employee->employee_id;
                $data['department_id'] = $employee->department_id;
                $data['joining_date'] = $employee->joining_date;
                // Guard roster (2026-12-06): Department Head APNE
                // department ke guard ka weekly off_days badal sakta
                // hai - sirf off_days, baaki protected fields waisay
                // hi force-back hote hain. Self-edit par off_days ab
                // bhi force-back (apna off khud nahi badal sakta).
                $isOwnDeptGuard = $isDm && ! $isSelfEdit
                    && (int) $employee->department_id === (int) auth()->user()->managedDepartmentId();
                if (! $isOwnDeptGuard) {
                    $data['off_days'] = $employee->off_days;
                }
                // Per-employee auto check-out (Haroon, 2026-12-06):
                // apna khud ka toggle kabhi nahi badal sakta; DM
                // sirf apne department ke guard ka badal sakta hai
                // (off_days jaisa hi rule).
                if (! $isOwnDeptGuard) {
                    $data['auto_checkout_enabled'] = $employee->auto_checkout_enabled;
                }
                // ALMS fields are admin-only too - a non-admin editing
                // their own record must not set them, whatever the form sent.
                $data['specialization'] = $employee->specialization;
                $data['date_of_birth'] = $employee->date_of_birth;
                $data['category'] = $employee->category;
            }
            // Master Report 8 P2: a privileged user (HR/IT/DM)
            // editing their OWN record must not rewrite their own
            // identity - name, email and shift are forced back to
            // the stored values, whatever a crafted form sent. (A
            // DM editing SOMEBODY ELSE in their department may still
            // change those fields - this block is self-edits only.)
            if ($isSelfEdit) {
                $data['name'] = $employee->name;
                $data['email'] = $employee->email;
                $data['shift_id'] = $employee->shift_id;
            }
        } else {
            $data['is_active'] = $request->boolean('is_active');
        }

        // Biometric consent (Haroon, 2026-12-06 - E1): Admin aur HR
        // set kar sakte hain; IT / DM / self-edit nahi - unke liye
        // stored value rehti hai, chahe form kuch bhej de. Pehli baar
        // grant ho to waqt darj karo; wapas lene par waqt saaf.
        $canSetConsent = $isAdmin || auth()->user()->isHr();
        if ($canSetConsent) {
            $data['biometric_consent'] = $request->boolean('biometric_consent');
            if ($data['biometric_consent'] && ! $employee->biometric_consent) {
                $data['biometric_consent_at'] = now();
            } elseif (! $data['biometric_consent']) {
                $data['biometric_consent_at'] = null;
            } else {
                $data['biometric_consent_at'] = $employee->biometric_consent_at;
            }
        } else {
            $data['biometric_consent'] = $employee->biometric_consent;
            $data['biometric_consent_at'] = $employee->biometric_consent_at;
        }

        // Fix (Review P1-10): same back-door as UserController - a plain
        // admin could silently demote a super_admin whose power lives only
        // on the LINKED LOGIN (employee.role = 'employee', users.role =
        // 'super_admin'): saving role 'employee' here syncs the login down
        // too. Only a super_admin may lower an admin role held on the
        // linked login (last-admin guards below still apply on top).
        $linkedUserRole = $employee->user?->role;
        if ($isAdmin && ! auth()->user()->isSuperAdmin()
            && in_array($linkedUserRole, ['admin', 'super_admin'], true)
            && ! in_array($data['role'] ?? $employee->role, ['admin', 'super_admin'], true)) {
            return back()->withInput()->withErrors(['role' => 'This employee\'s admin role lives on the linked login account - only a super_admin can lower it.']);
        }

        // Master Report 7 (Team 4 P1-1): the mirror hole - the guard
        // above only checks the LINKED LOGIN's role. If the admin power
        // lives ONLY on the EMPLOYEE record (Employee.role = 'admin',
        // users.role = 'employee' - the Dec 2026 403 fix explicitly
        // allows power to live on either record), a plain admin could
        // save role = 'employee' and syncLinkedUserRole() would
        // propagate the demotion. Only a super_admin may lower an
        // admin role held on the employee record itself (same rule
        // UserController@update already enforces for the other
        // direction). The last-admin / last-super_admin guards below
        // still apply on top, so this cannot remove the last admin.
        if ($isAdmin && ! auth()->user()->isSuperAdmin()
            && in_array($employee->role, ['admin', 'super_admin'], true)
            && ! in_array($data['role'] ?? $employee->role, ['admin', 'super_admin'], true)) {
            return back()->withInput()->withErrors(['role' => 'This employee holds an admin role on their own record - only a super_admin can lower it.']);
        }

        // Same escalation guard as store(): only a super_admin may
        // SET a role to admin/super_admin. Lowering a role is always
        // allowed (demotion is safe).
        // Standalone admin (Haroon, 2026-12-06): admin / super_admin
        // can NEVER be set from the employee form - not even by a
        // super_admin. A record that ALREADY holds admin/super_admin
        // (Haroon's 7044) submits its current role back unchanged
        // via the hidden input, so only a CHANGE to one of these
        // roles is rejected here.
        if (in_array($data['role'] ?? '', ['admin', 'super_admin'], true)
            && $data['role'] !== $employee->role) {
            return back()->withInput()->withErrors(['role' => 'Admin and super_admin roles cannot be set from the employee form - create a standalone login on the Users page instead.']);
        }
        // Department Manager (2026-12-03): 'department_manager' is
        // super_admin-only to assign, same as admin.
        if ($isAdmin && in_array($data['role'] ?? '', ['admin', 'super_admin', 'department_manager'], true)
            && $data['role'] !== $employee->role && ! auth()->user()->isSuperAdmin()) {
            return back()->withInput()->withErrors(['role' => 'Only a super_admin can make someone an admin, super_admin or department_manager.']);
        }

        // Last-super_admin demote guard (Round 4 P0 #5): never demote
        // the last super_admin. NOTE - at HEAD there was NO demote guard
        // in update() at all, only the destroy() last-admin guard, so
        // this guard is added here, not extended. It counts EFFECTIVE
        // super_admins: Employee.role super_admin OR users.role
        // super_admin on the linked login (User::countSuperAdmins()
        // does not exist at HEAD, so the count is done here - see
        // countEffectiveSuperAdmins()). An employee whose Employee.role
        // is only 'admin' but whose users.role is 'super_admin' is
        // still the last super_admin and cannot be demoted, because
        // syncLinkedUserRole() below would lower users.role with it.
        if ($isAdmin && ($data['role'] ?? $employee->role) !== 'super_admin'
            && ($employee->role === 'super_admin'
                || ($employee->user && $employee->user->role === 'super_admin'))
            && $this->countEffectiveSuperAdmins() <= 1) {
            return back()->withInput()->withErrors(['role' => 'The last super_admin role cannot be changed - make someone else a super_admin first.']);
        }

        // Plain-admin self-demotion hole (Admin fix, role testing
        // 2026-12-03): the old comment said "lowering a role is always
        // allowed (demotion is safe)" - it is not. An admin must never
        // demote their OWN record out of admin (another admin must do
        // it), and the LAST effective admin (Employee.role OR linked
        // users.role, either source - same union count as destroy())
        // must never be demoted to a non-admin role, or the system is
        // left with zero admins. Both are blocked here.
        $newRole = $data['role'] ?? $employee->role;
        $holdsAdmin = in_array($employee->role, ['admin', 'super_admin'], true)
            || ($employee->user && in_array($employee->user->role, ['admin', 'super_admin'], true));
        if ($isAdmin && $holdsAdmin && ! in_array($newRole, ['admin', 'super_admin'], true)) {
            if ($employee->user && (int) $employee->user->id === (int) auth()->id()) {
                return back()->withInput()->withErrors(['role' => 'You cannot change your own admin role - ask another admin to do it.']);
            }
            if ($this->countEffectiveAdmins() <= 1) {
                return back()->withInput()->withErrors(['role' => 'The last admin role cannot be changed - make someone else an admin first.']);
            }
        }

        // Round 3 (Team 4 P1): deactivation bypassed every destroy()
        // guard - deactivating the last admin/super_admin removes the
        // last admin just as surely as deleting them (deactivation also
        // demotes the linked login below). Refuse deactivating the last
        // effective admin / super_admin.
        $deactivating = $isAdmin && $employee->is_active && ! ($data['is_active'] ?? true);
        if ($deactivating && $holdsAdmin && $this->countEffectiveAdmins() <= 1) {
            return back()->withInput()->withErrors(['is_active' => 'The last admin cannot be deactivated - make someone else an admin first.']);
        }
        if ($deactivating
            && ($employee->role === 'super_admin'
                || ($employee->user && $employee->user->role === 'super_admin'))
            && $this->countEffectiveSuperAdmins() <= 1) {
            return back()->withInput()->withErrors(['is_active' => 'The last super_admin cannot be deactivated - make someone else a super_admin first.']);
        }

        // Two-step approval (2026-12-04, P1-2): same fail-closed rule
        // as store() - a Department Head must end up with a
        // department. Covers promoting a record to department_manager
        // without one, and removing the department from an existing
        // manager. ($data['department_id'] is the effective value in
        // every path: non-admins have it forced back to the stored
        // value above, so they cannot strip it either.)
        if ($newRole === 'department_manager' && empty($data['department_id'])) {
            return back()->withInput()->withErrors(['department_id' => 'A Department Head must belong to a department - without one the manager sees nothing and cannot approve.']);
        }

        // Round 3 (Team 4 P1 - step-up auth): lowering an admin role
        // needs the acting admin's own current password (same rule as
        // UserController@update). The edit form carries a "Your current
        // password" field for exactly this; it is required only here.
        if ($isAdmin && $holdsAdmin && ! in_array($newRole, ['admin', 'super_admin'], true)) {
            $request->validate(['current_password' => ['required', 'current_password']]);
        }

        $data['campus'] = $data['campus'] ?? 'CFD Campus';

        // Round 6: Employee::$fillable no longer contains 'role', so
        // update($data) would silently drop it - assign explicitly
        // instead. Non-admins never reach a role change: the branch
        // above forced $data['role'] back to the stored value, and
        // authorizeEmployeeEdit() already blocks a department manager
        // editing outside their own department. ($newRole was already read
        // above for the self-demotion / last-admin guards.)
        unset($data['role']);
        unset($data['photo']);
        $removePhoto = $request->boolean('remove_photo');

        // Round 6 P2: the whole update (record + role + photo + role
        // sync + demote + audit) lands in ONE transaction. File
        // deletes happen after the commit, on both old paths
        // (employee + linked login, deduplicated) so a drifted file
        // can never be orphaned.
        $wasActive = (bool) $employee->is_active;
        $old = $employee->toArray();
        $oldPhoto = $employee->photo_path;
        $oldUserPhoto = $employee->user?->photo_path;
        // Bulk photo skip list (Haroon, 2026-12-07): save ke baad bhi
        // photo nahi hai to yahan bhar jata hai.
        $photoSkipped = [];

        $redirect = DB::transaction(function () use ($request, $employee, $data, $isAdmin, $newRole, $wasActive, $old, $removePhoto, &$photoSkipped) {
            // Master Report 10: the last-admin / last-super_admin
            // guards above are check-then-act - two concurrent updates
            // demoting/deactivating the last two admins both read
            // count 2, both passed and left zero admins (the same hole
            // UserController::update() had, and destroy() already
            // closed). Re-check the counts HERE, inside the write
            // transaction, behind a lock on the admin user/employee
            // rows, before any write lands. On SQLite lockForUpdate()
            // is a no-op (documented in config/database.php) and the
            // re-check is still the correct second read.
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
                    return back()->withInput()->withErrors(['role' => 'The last admin role cannot be changed - make someone else an admin first.']);
                }
                if ($freshHoldsSuper && $newRole !== 'super_admin'
                    && $this->countEffectiveSuperAdmins() <= 1) {
                    return back()->withInput()->withErrors(['role' => 'The last super_admin role cannot be changed - make someone else a super_admin first.']);
                }
                $freshDeactivating = $freshEmployee !== null && $freshEmployee->is_active && ! ($data['is_active'] ?? true);
                if ($freshDeactivating && $freshHoldsAdmin && $this->countEffectiveAdmins() <= 1) {
                    return back()->withInput()->withErrors(['is_active' => 'The last admin cannot be deactivated - make someone else an admin first.']);
                }
                if ($freshDeactivating && $freshHoldsSuper && $this->countEffectiveSuperAdmins() <= 1) {
                    return back()->withInput()->withErrors(['is_active' => 'The last super_admin cannot be deactivated - make someone else a super_admin first.']);
                }
            }

            // Employee ID badla (Haroon, 2026-12-07): punches
            // employee_id STRING se bandhe hain (AttendancePunch
            // belongsTo Employee employee_id par, FK bhi hai). FK
            // ON UPDATE CASCADE hai (migration 2026_12_07_000003),
            // is liye code badalte hi punches khud naye code par
            // chali jati hain - yahan haath se move karna FK ko
            // gira dega (naya code abhi parent par nahi hai).
            // Dedup key (device, code, time, type) takra jaye to
            // change mana karo, warna cascade unique index par
            // gire ga. Alert dedup ka koi FK nahi, woh haath se
            // move hota hai. Leaves / balances / corrections
            // employee PK se bandhe hain, un ko kuch nahi chahiye.
            $oldCode = (string) ($old['employee_id'] ?? '');
            $newCode = (string) ($data['employee_id'] ?? $oldCode);
            if ($newCode !== $oldCode) {
                $collision = DB::table('attendance_punches as new')
                    ->join('attendance_punches as old', function ($join) {
                        $join->on(DB::raw("COALESCE(old.device_serial, '__null_device__')"), '=', DB::raw("COALESCE(new.device_serial, '__null_device__')"))
                            ->on('old.punch_time', '=', 'new.punch_time')
                            ->on('old.punch_type', '=', 'new.punch_type');
                    })
                    ->where('old.employee_id', $oldCode)
                    ->where('new.employee_id', $newCode)
                    ->exists();
                if ($collision) {
                    return back()->withInput()->withErrors(['employee_id' => 'This Employee ID already has punches at the same time on the same device. Pick a different ID.']);
                }
                // Staged photo purane code par hai to naye code par
                // le jao, taake is save par attach ho jaye.
                BulkPhotoService::renameStaged($oldCode, $newCode);
                SentAttendanceAlert::where('employee_id', $oldCode)->update(['employee_id' => $newCode]);
            }

            $employee->update($data);
            if ($isAdmin && $newRole !== $employee->role) {
                $employee->role = $newRole;
                $employee->save();
            }

            // My Record check (2026-12-04): save / remove the photo the
            // edit form submitted.
            if ($request->hasFile('photo')) {
                $employee->photo_path = ProfilePhotoService::store($request->file('photo'), 'employee', (int) $employee->id);
                $employee->save();
                // Round 6 P1: keep users.photo_path in sync with the
                // employee record - same file on both sides.
                $this->syncPhotoToUser($employee);
                // Bulk photo (Haroon, 2026-12-07): direct photo jeet-ti
                // hai, is employee ki staged photo ab bekar hai.
                BulkPhotoService::discardStaged((string) $employee->employee_id);
            } elseif ($removePhoto) {
                if ($employee->photo_path) {
                    $employee->photo_path = null;
                    $employee->save();
                    $this->syncPhotoToUser($employee);
                }
                // Bulk photo (Haroon, 2026-12-07): photo hatayi hai to
                // staged bhi nahi chahiye, warna agle save par wapas
                // lag jati.
                BulkPhotoService::discardStaged((string) $employee->employee_id);
            } else {
                // Bulk photo (Haroon, 2026-12-07): direct photo nahi
                // aayi to staged photo (employee ID se) attach karo,
                // na mile to skip.
                BulkPhotoService::attachStaged($employee);
            }

            $this->syncLinkedUserRole($employee);

            // P1 Security: deactivation must disable the linked login's
            // privileges too. Login itself is already blocked for a
            // deactivated employee (LoginRequest::authenticate + every Gate
            // requires isActiveAccount()), but the linked users.role must
            // not stay 'admin'/'hr' while the record is inactive - that is
            // the orphan-admin hole. Demote AFTER syncLinkedUserRole(), or
            // the sync would restore the admin role from the employee
            // record. Reactivation restores the role on the next update
            // via the same sync.
            if ($wasActive && ! $employee->fresh()->is_active) {
                $this->demoteLinkedUser($employee);
                // Leaver (Haroon, 2026-12-06 - E2): deactivation par
                // checklist kholo + photo delete karo (file post-commit
                // loop delete karta hai - yahan sirf path null karo).
                $this->startLeaverProcess($employee);
            }

            // Team 7 adversarial (2026-12-15): employee email hi
            // email-fallback identity hai (actorEmployeeId) - email
            // badle to linked login ki purani sessions maren, warna
            // chori shuda session purani identity ke flags ke saath
            // zinda rehti hai aur fallback kisi aur login ko owner
            // bana sakta hai. Sirf asal change par, har save par nahi.
            if (($old['email'] ?? null) !== $employee->fresh()->email && $employee->user) {
                $employee->user->invalidateAllSessions(); // driver-independent (Team 2 session_version)
            }

            AuditLog::record('employee.updated', $employee, $old, $employee->fresh()->toArray());

            // Bulk photo (Haroon, 2026-12-07): save ke baad bhi photo
            // nahi hai to skip list mein daalo.
            if ($employee->photo_path === null) {
                $photoSkipped = [['employee_id' => $employee->employee_id, 'name' => $employee->name]];
            }

            return redirect()->route($isAdmin ? 'employees.index' : 'dashboard')
                ->with('success', 'Employee updated.');
        });

        if ($photoSkipped !== []) {
            $redirect->with('photo_skipped', $photoSkipped);
        }

        foreach (array_unique(array_filter([$oldPhoto, $oldUserPhoto])) as $stale) {
            if ($stale !== $employee->fresh()->photo_path) {
                ProfilePhotoService::delete($stale);
            }
        }

        return $redirect;
    }

    public function destroy(Employee $employee)
    {
        Gate::authorize('manage-employee-records');

        // Maker-checker (Haroon, 2026-12-06, Phase 3): deleting an
        // employee needs a SECOND admin's approval. This only FILES
        // the request - nothing is deleted here. The guards run now
        // (so a bad request is refused up front) and again at
        // execution time (EmployeeDeletionService::delete, when the
        // second admin approves). The request + both decisions are
        // audited; the delete itself audits as employee.deleted.
        if (($error = EmployeeDeletionService::check($employee, (int) auth()->id())) !== null) {
            return back()->withErrors(['employee' => $error]);
        }

        ApprovalRequest::request(
            'employee.delete',
            auth()->user(),
            'Delete employee '.$employee->name.' ('.$employee->employee_id.')',
            ['employee_id' => (int) $employee->id],
            Employee::class,
            (int) $employee->id
        );

        // HR full responsibilities (Haroon, 2026-12-07): HR files
        // the request like an admin, but the approvals queue is
        // admin-only - HR lands back on the directory instead of a
        // page that would only 403.
        if (auth()->user()->can('manage-employees')) {
            return redirect()->route('approvals.index')
                ->with('success', 'Delete sent for a second admin - '.$employee->name.' is NOT deleted until it is approved in the queue.');
        }

        return redirect()->route('employees.index')
            ->with('success', 'Delete sent for a second admin - '.$employee->name.' is NOT deleted until an admin approves it.');
    }

    /**
     * My Record attendance (My Record check, 2026-12-04): the old
     * show page was 9 identity fields only - no punches, no leaves,
     * no balances, no month summary. An employee opening "My Record"
     * saw nothing about their attendance. This builds the owner's own
     * summary only (their punches/leaves, never anyone else's) with
     * the SAME status rules as DashboardController::mySummary -
     * Present needs an 'in' punch, weekend is "Weekend" not Absent,
     * a working day is "Not yet" until the shift ends, night-shift
     * Out before noon belongs to the previous day, holidays and
     * approved leave are never Absent, half-day leave = 0.5.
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
                        // H-9 fix, myRecordSummary half (review
                        // 2026-12-07): fetch 'in' too, not only 'out'
                        // - a post-midnight In belongs to the previous
                        // shift-day, and fetching 'out' only dropped
                        // it. The recordShiftDayKey filter below keeps
                        // only rows of today, so a next-day In from
                        // another shift-day never leaks in here. The
                        // re-keying of that In to the previous
                        // shift-day lives in WorkSchedule::shiftDayKey.
                        $q2->whereBetween('punch_time', [$nextDay->copy()->startOfDay(), $nextDay->copy()->setTime(12, 0, 0)])
                            ->whereIn('punch_type', ['in', 'out']);
                    });
                }
            })
            ->orderBy('punch_time')
            ->get();
        // Night shift: aaj subah 12 se pehle ka 'Out' pichle din
        // ki shift ka hai (shiftDayKey) - aaj ke hisaab mein na
        // aaye, warna out-only din 'Absent' dikhta hai jabke aaj
        // ki shift 20:00 se shuru hoti hai, aur pichle din ka
        // check-out aaj ka dikhta hai. Day shift par ye filter
        // no-op hai (shiftDayKey = calendar date).
        $mine = $mine->filter(fn ($p) => $this->recordShiftDayKey($p, $shift) === $today->toDateString())->values();
        $firstIn = $mine->where('punch_type', 'in')->sortBy('punch_time')->first();
        $lastOut = $mine->where('punch_type', 'out')->sortByDesc('punch_time')->first();
        // M-21 fix (review 2026-12-07): a Head-approved leave is a
        // live leave too - 'head_approved' counts as on leave, not
        // only fully 'approved'. Otherwise the employee shows as
        // Absent while their Head already approved the leave.
        $onLeaveToday = Leave::where('employee_id', $employee->id)
            ->whereIn('status', ['approved', 'head_approved'])
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $today->toDateString())
            ->exists();
        // Aaj ka status - WorkSchedule::dayStatus() ek hi jagah se
        // (leave > holiday > off day > no punch > Late/Present).
        // Sirf ek khaas case: punch hain lekin koi 'in' nahi (sirf
        // 'out') to din 'Absent' hi rehta hai - out-only din present
        // nahi hota.
        $dayEndedToday = $this->recordShiftDayEnded($today, $shift);
        $halfLeaveToday = Leave::where('employee_id', $employee->id)
            ->whereIn('status', ['approved', 'head_approved'])
            ->where('half_day', true)
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $today->toDateString())
            ->exists();
        if ($mine->isNotEmpty() && ! $firstIn) {
            $status = 'Absent';
        } else {
            $status = WorkSchedule::dayStatus($employee, $today, [
                'has_punch' => (bool) $firstIn,
                'is_late' => $this->recordIsLate($firstIn?->punch_time, $shift),
                'on_leave' => $onLeaveToday,
                'half_leave' => $halfLeaveToday,
                'day_ended' => $dayEndedToday,
            ]);
        }
        $todayHours = DayHours::calculate($mine);
        $myToday = [
            'employee' => $employee,
            'shift' => $shift,
            'first_in' => $firstIn?->punch_time,
            'last_out' => $lastOut?->punch_time,
            // Auto check-out (Haroon, 2026-12-04): the employee sees
            // "Auto check-out" next to today's check-out when the last
            // Out was system-generated, never a biometric time.
            'last_out_auto' => $lastOut?->source === 'auto',
            'status' => $status,
            'early_out' => $this->recordIsEarlyOut($lastOut?->punch_time, $shift, $today),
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
        foreach (Leave::where('employee_id', $employee->id)->whereIn('status', ['approved', 'head_approved'])->where('half_day', true)->where('from_date', '<=', $today->toDateString())->where('to_date', '>=', $monthStart->toDateString())->get() as $hl) {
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
            ->whereIn('status', ['approved', 'head_approved'])
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $monthStart->toDateString())
            ->get();
        foreach ($monthLeaves as $leave) {
            $from = $leave->from_date->greaterThan($monthStart) ? $leave->from_date->toDateString() : $monthStart->toDateString();
            $to = $leave->to_date->lessThan($today) ? $leave->to_date->toDateString() : $today->toDateString();
            // Leave ke din - WorkSchedule ek hi hisaab: sirf is
            // employee ke working days ginte hain (off day / holiday /
            // joining se pehle ka din leave mein nahi). Half-day = 0.5.
            $working = WorkSchedule::workingDaysInRange($employee, $from, $to, (bool) $leave->half_day, $monthHolidays);
            for ($d = Carbon::parse($from); $d->lte(Carbon::parse($to)); $d->addDay()) {
                if (WorkSchedule::isWorkingDay($employee, $d, $monthHolidays)) {
                    $leaveDateSet[$d->toDateString()] = true;
                    if ($leave->half_day) {
                        $halfLeaveDateSet[$d->toDateString()] = true;
                    }
                }
            }
            $leaveDays += $working;
        }

        $absentDays = 0;
        $earlyOutDays = 0;
        $missingOutDays = 0;
        for ($d = $monthStart->copy(); $d->lte($today); $d->addDay()) {
            // Absent sirf working day par - off day, holiday aur
            // joining se pehle ka din kabhi Absent nahi (WorkSchedule).
            if (! WorkSchedule::isWorkingDay($employee, $d, $monthHolidays) || isset($leaveDateSet[$d->toDateString()])) {
                continue;
            }
            $key = $d->toDateString();
            $day = $byDay[$key] ?? null;
            $dayEnded = $this->recordShiftDayEnded($d, $shift);
            if (! ($day['first_in'] ?? null)) {
                if ($dayEnded) {
                    $absentDays++;
                }
                continue;
            }
            if ($this->recordIsEarlyOut($day['last_out'] ?? null, $shift, $d)) {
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
            // Off din ka poora kaam OT hai (WorkSchedule) - shift end
            // se koi lena-dena nahi; working day par pehle wala
            // after-shift hisaab hi rehta hai.
            if (WorkSchedule::isOffDay($employee, $d)) {
                $dayOtMinutes = WorkSchedule::weekendWorkMinutes($employee, $d, $punchesByDay[$key] ?? collect());
            } elseif ($shift && $dayLastOut && $shift->end_time) {
                // Full-function audit 2026-12-05: after-shift minutes
                // shared rule se (WorkSchedule::afterShiftMinutes) -
                // end_time ko Out ki apni date par lagane se night
                // shift (20:00-04:00) par shaam 23:00 wala Out ~19
                // ghante ka farzi OT banata tha.
                $dayOtMinutes = WorkSchedule::afterShiftMinutes($dayLastOut, $d, $shift);
            } else {
                $dayOtMinutes = 0;
            }
            $otMinutesTotal += $dayOtMinutes;
            $dayHours = DayHours::calculate($punchesByDay[$key] ?? collect());
            $dayEnded = $this->recordShiftDayEnded($d, $shift);
            $dayStatus = WorkSchedule::dayStatus($employee, $d, [
                'has_punch' => (bool) $dayFirstIn,
                'is_late' => $this->recordIsLate($dayFirstIn, $shift),
                'on_leave' => isset($leaveDateSet[$key]),
                'half_leave' => isset($halfLeaveDateSet[$key]),
                'day_ended' => $dayEnded,
                'holidays' => $monthHolidays,
            ]);
            $monthDays[] = [
                'date' => $key,
                'status' => $dayStatus,
                'check_in_status' => $dayFirstIn ? ($this->recordIsLate($dayFirstIn, $shift) ? 'Late' : 'OnTime') : null,
                'check_out_status' => $dayLastOut ? ($this->recordIsEarlyOut($dayLastOut, $shift, $d) ? 'Early Leave' : ($dayOtMinutes > 0 ? 'Extra Time' : 'OnTime')) : null,
                'first_in' => $dayFirstIn ? Carbon::parse($dayFirstIn)->format('h:i A') : null,
                'last_out' => $dayLastOut ? Carbon::parse($dayLastOut)->format('h:i A') : null,
                'ot_hours' => round($dayOtMinutes / 60, 1),
                'gross_hours' => $dayHours['gross'],
                'effective_hours' => $dayHours['effective'],
                'missing_out' => $dayHours['missing_out'],
                // Auto check-out (Haroon, 2026-12-04): the day's last
                // Out was system-generated at shift end.
                'auto_checkout' => (bool) ($day['last_out_auto'] ?? false),
            ];
        }

        // ALMS weekly report (Haroon, 2026-12-04): Monday–Sunday of
        // the requested week (?week=0 this week, -1 last week...).
        // Punch data is fetched for the whole week so a week
        // straddling the month boundary is still complete.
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
        foreach (Leave::where('employee_id', $employee->id)->whereIn('status', ['approved', 'head_approved'])->where('from_date', '<=', $weekEnd->toDateString())->where('to_date', '>=', $weekStart->toDateString())->get() as $leave) {
            $wFrom = $leave->from_date->greaterThan($weekStart) ? $leave->from_date->toDateString() : $weekStart->toDateString();
            $wTo = $leave->to_date->lessThan($weekEnd) ? $leave->to_date->toDateString() : $weekEnd->toDateString();
            for ($wd = Carbon::parse($wFrom); $wd->lte(Carbon::parse($wTo)); $wd->addDay()) {
                // Leave sirf working day par mark hoti hai - off day
                // par leave balance kharch nahi hota (WorkSchedule).
                if (WorkSchedule::isWorkingDay($employee, $wd, $weekHolidays)) {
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
            // Off din ka poora kaam OT hai (WorkSchedule); working day
            // par pehle wala after-shift hisaab hi rehta hai.
            if (WorkSchedule::isOffDay($employee, $d)) {
                $dayOtMinutes = WorkSchedule::weekendWorkMinutes($employee, $d, $dayPunches);
            } elseif ($shift && $dayLastOut && $shift->end_time) {
                // Full-function audit 2026-12-05: shared rule
                // (WorkSchedule::afterShiftMinutes) - night shift par
                // shaam wala Out farzi OT banata tha (month loop jaisa).
                $dayOtMinutes = WorkSchedule::afterShiftMinutes($dayLastOut->punch_time, $d, $shift);
            } else {
                $dayOtMinutes = 0;
            }
            $dayHours = DayHours::calculate($dayPunches);
            // check_out_status ka formula pehle jaisa hi hai - sirf
            // working day par bina punch ke 'Absent'/'Not yet' dinon
            // mein null rehta hai (pehle wali branch ka hisaab).
            $weekCheckOutStatus = $dayLastOut ? ($this->recordIsEarlyOut($dayLastOut->punch_time, $shift, $d) ? 'Early Leave' : ($dayOtMinutes > 0 ? 'Extra Time' : 'OnTime')) : null;
            if ($d->gt($today)) {
                $dayStatus = 'Future';
                $checkOutStatus = null;
            } else {
                $dayEnded = $this->recordShiftDayEnded($d, $shift);
                $dayStatus = WorkSchedule::dayStatus($employee, $d, [
                    'has_punch' => (bool) $dayFirstIn,
                    'is_late' => $dayFirstIn ? $this->recordIsLate($dayFirstIn->punch_time, $shift) : false,
                    'on_leave' => isset($weekLeaveDateSet[$key]),
                    'half_leave' => isset($weekHalfDateSet[$key]),
                    'day_ended' => $dayEnded,
                    'holidays' => $weekHolidays,
                ]);
                // Weekly report mein leave 'Leave' likhi jati hai.
                if ($dayStatus === 'On leave') {
                    $dayStatus = 'Leave';
                }
                $checkOutStatus = in_array($dayStatus, ['Absent', 'Not yet'], true) ? null : $weekCheckOutStatus;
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
                // Auto check-out (Haroon, 2026-12-04): the day's last
                // Out was system-generated at shift end. ($dayLastOut
                // is the punch model here, not a $byDay row.)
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

    /**
     * Schedule (2026-12-05): form ka off_days_mode teen states
     * mein aata hai - 'default' = NULL (shift ke off days),
     * 'none' = [] (7 din kaam), 'custom' = chune hue din.
     * Mode na bheja ho (purana caller / test): off_days mila ho
     * to custom, warna $keep (update par stored value, store
     * par NULL) - bina field ke update kabhi override wipe
     * nahi karta.
     */
    protected static function normaliseOffDaysInput(Request $request, $keep = null): ?array
    {
        $mode = $request->input('off_days_mode');
        if ($mode === 'none') {
            return [];
        }
        if ($mode === 'custom') {
            return \App\Services\WorkSchedule::normaliseOffDays(array_map('intval', (array) $request->input('off_days', [])));
        }
        if ($mode === 'default') {
            return null;
        }
        if ($request->has('off_days')) {
            return \App\Services\WorkSchedule::normaliseOffDays(array_map('intval', (array) $request->input('off_days', [])));
        }

        return $keep !== null ? \App\Services\WorkSchedule::normaliseOffDays((array) $keep) : null;
    }

    /** Late rule, same as DashboardController::isLate (late_time + grace). */
    protected function recordIsLate($firstIn, $shift): bool
    {
        // Rule WorkSchedule mein hai - ye sirf delegation hai.
        return WorkSchedule::isLate($firstIn, $shift);
    }

    /** Early-out rule, same as DashboardController::isEarlyOut. */
    protected function recordIsEarlyOut($lastOut, $shift, $shiftDay = null): bool
    {
        // Rule WorkSchedule mein hai - ye sirf delegation hai.
        // $shiftDay milay to night-shift min_exit us shift-day ki
        // timeline par lagta hai (WorkSchedule::isEarlyOut).
        return WorkSchedule::isEarlyOut($lastOut, $shift, $shiftDay);
    }

    /** Night-shift day key, same as DashboardController::shiftDayKey. */
    protected function recordShiftDayKey($punch, $shift): string
    {
        // Rule WorkSchedule mein hai - ye sirf delegation hai.
        return WorkSchedule::shiftDayKey($punch, $shift);
    }

    /**
     * Kya is shift-day ka waqt khatam ho chuka hai? Day shift:
     * usi date ke end_time par; night shift: AGLE din ke
     * end_time par (20:00–04:00 shift-day kal subah 04:00
     * khatam hota hai, aaj subah 04:00 par nahi - warna night
     * staff subah 10 baje hi 'Absent' dikhta, jabke uski shift
     * raat 20:00 se shuru hoti hai). Koi shift/end_time na ho
     * to sirf guzra hua calendar din ended mana jata hai.
     */
    protected function recordShiftDayEnded(Carbon $date, $shift): bool
    {
        $end = WorkSchedule::shiftDayEnd($date, $shift);
        if ($end === null) {
            return ! $date->copy()->startOfDay()->isSameDay(Carbon::today());
        }

        return Carbon::now()->gte($end);
    }

    /**
     * IDOR scope check: admin may open any record; a department
     * manager may open only records of their OWN department (direct
     * URL / IDOR included), otherwise 403; anyone else only their
     * own linked employee record.
     */
    protected function authorizeEmployeeAccess(Employee $employee): void
    {
        if (auth()->user()->isAdmin()) {
            return;
        }

        // Round 3 (Team 1 P1): HR gets READ-ONLY directory access
        // (Gate view-department-employees, AppServiceProvider) - show()
        // was a 403 for HR because no HR branch existed here, and the
        // employees list showed HR an Edit link that only ever 403'd.
        // HR may VIEW any record; edits still go through
        // authorizeEmployeeEdit() (admin + own record only).
        if (auth()->user()->isHr()) {
            return;
        }

        if (auth()->user()->isDepartmentManager() || auth()->user()->hasActiveDelegation()) {
            if (auth()->user()->isHeadForDepartment((int) $employee->department_id)) {
                return;
            }
            abort(403, 'You can only view/edit employees of your own department.');
        }

        // Round 5 fix (live-test failure #1 root cause): strict !== on
        // employee_id vs the employee PK - int-cast both sides, like
        // every other owner check (EmployeeController::show() already
        // did). Same fix in authorizeEmployeeEdit() below.
        // Role Testing Round 8 (F-EMP-1): ownership via
        // actorEmployeeId() - the resolved id, including the email
        // fallback - or an unlinked owner 403s here even though
        // myRecord() resolved their record.
        if ($this->actorEmployeeId() !== (int) $employee->id) {
            abort(403, 'You can only view/edit your own record.');
        }
    }

    /**
     * Kya is employee record par admin/super_admin power hai - ya
     * to employee record par (Employee.role), ya linked login par
     * (users.role, effectiveRole se - dono sources ka union)?
     * R5 (red-team 2026-12-09): power kisi bhi taraf ho, record
     * privileged hai. Yeh sirf CHECK hai - koi faisla nahi karta,
     * canEditEmployee() is se poochta hai.
     */
    protected function employeeHoldsAdminRole(Employee $employee): bool
    {
        if (in_array($employee->role, ['admin', 'super_admin'], true)) {
            return true;
        }

        $linkedRole = $employee->user?->effectiveRole();

        return in_array($linkedRole, ['admin', 'super_admin'], true);
    }

    /**
     * Who may EDIT an employee record (Haroon, voice call 2026-12-04):
     * a plain Employee NEVER edits - not even their own record, not
     * even via direct URL (My Record is VIEW-ONLY for them). Editing
     * belongs to the people who manage the record: Admin (any record),
     * HR and IT (any record - HR owns the staff record), and the
     * Department Manager, but ONLY employees of their OWN department.
     * A plain Employee gets 403 on edit/update.
     *
     * R5 (red-team 2026-12-09): privileged record (admin/super_admin
     * employee record par ya linked login par) sirf super_admin edit
     * kar sakta hai - HR/IT/Head apne department ke super_admin ka
     * naam/email/designation badal dete the, jabke role wapas hota
     * tha. Plain admin bhi kisi doosre admin ka record nahi badal
     * sakta; apna record badalne ke liye bhi super_admin hona
     * lazmi hai.
     */
    protected function canEditEmployee(Employee $employee): bool
    {
        $user = auth()->user();

        if ($this->employeeHoldsAdminRole($employee) && ! $user->isSuperAdmin()) {
            return false;
        }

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
     * IDOR scope check (EDIT/UPDATE): stricter than view - a plain
     * Employee gets 403 even on their own record (My Record is
     * read-only for them; see canEditEmployee()). Only an admin may
     * edit any record; HR / IT may edit any record; a Department
     * Manager may edit only employees of their own department.
     * R5: privileged record (admin/super_admin) par yeh sab nahi
     * chalta - woh sirf super_admin edit kar sakta hai
     * (canEditEmployee() dekho).
     */
    protected function authorizeEmployeeEdit(Employee $employee): void
    {
        if (! $this->canEditEmployee($employee)) {
            abort(403, 'Only HR, IT, Department Manager or Admin can edit employee records. Your record is read-only.');
        }
    }

    /**
     * Count DISTINCT effective super_admin holders (Round 4 P0 #5).
     * A holder is an employee whose Employee.role is super_admin, or a
     * login whose users.role is super_admin (linked via employee_id, or
     * unlinked - an unlinked super_admin login still counts, it still
     * administers the system). Unioned on employee id so one person
     * holding the role on both records counts once.
     */
    protected function countEffectiveSuperAdmins(): int
    {
        $employeeIds = Employee::where('role', 'super_admin')->pluck('id');
        $userEmployeeIds = User::where('role', 'super_admin')->whereNotNull('employee_id')->pluck('employee_id');
        $unlinkedSuperAdminUsers = User::where('role', 'super_admin')->whereNull('employee_id')->count();

        return $employeeIds->merge($userEmployeeIds)->unique()->count() + $unlinkedSuperAdminUsers;
    }

    /**
     * Count DISTINCT effective admin/super_admin holders (Round 5).
     * Same union logic as countEffectiveSuperAdmins(), but for both
     * admin roles: Employee.role OR users.role (linked or unlinked).
     */
    protected function countEffectiveAdmins(): int
    {
        $employeeIds = Employee::whereIn('role', ['admin', 'super_admin'])->pluck('id');
        $userEmployeeIds = User::whereIn('role', ['admin', 'super_admin'])->whereNotNull('employee_id')->pluck('employee_id');
        $unlinkedAdminUsers = User::whereIn('role', ['admin', 'super_admin'])->whereNull('employee_id')->count();

        return $employeeIds->merge($userEmployeeIds)->unique()->count() + $unlinkedAdminUsers;
    }

    /**
     * Demote the linked login account to plain 'employee' (explicit
     * assignment - users.role is not mass-assignable). Used on employee
     * delete and on deactivation so no orphan admin login survives
     * without its employee record (P1 Security).
     */
    protected function demoteLinkedUser(Employee $employee): void
    {
        $user = $employee->user;
        if ($user && $user->role !== 'employee') {
            $user->role = 'employee';
            $user->save();
            // Security retest (2026-12-12): role girne par purani
            // sessions bhi marni hain, warna chori shuda session
            // 2FA/password-confirm flag ke saath zinda rehti hai.
            // Yeh sirf session khatam karta hai, role ka faisla
            // upar wali line ka hai.
            $user->invalidateAllSessions();
        }
    }

    /**
     * Leaver process (Haroon, 2026-12-06 - E2): deactivation par
     * checklist kholo, photo delete karo, audit karo. Transaction
     * ke ANDAR chalta hai (update() se) - rollback ho to checklist
     * bhi wapas jati hai.
     *
     * - Photo: path null karo (employee + linked login) - FILE
     *   post-commit loop delete karta hai (update() ke baad wala
     *   stale-file loop, jo old path ko fresh null se compare kar
     *   ke delete karta hai). Isi request mein nayi upload hui photo
     *   orphan reh sakti hai (kabhi reference nahi hogi) - wohi
     *   class jo failed transaction par pehle se accepted hai.
     * - Checklist: photo + login AUTO done; device template MANUAL
     *   rehta hai (K40 Pro par ja kar delete kar ke tick karna hai).
     */
    protected function startLeaverProcess(Employee $employee): void
    {
        $checklist = LeaverChecklist::openFor($employee);
        $checklist->markAutoDone('login_deactivated');

        if ($employee->photo_path || $employee->user?->photo_path) {
            $employee->photo_path = null;
            $employee->save();
            $this->syncPhotoToUser($employee);
        }
        $checklist->markAutoDone('photo_deleted');

        AuditLog::record('employee.leaver_checklist_opened', $employee, null, [
            'items' => $checklist->fresh()->items,
            'note' => 'Device fingerprint template abhi pending hai - K40 Pro machine par ja kar delete kar ke checklist par tick karo.',
        ]);
    }

    /**
     * Round 6 P1: keep the linked login's photo in step with the
     * employee record - users.photo_path and employees.photo_path
     * hold the SAME file, so photoUrl() never has to fall back and
     * the two columns can never drift apart (drift is what orphaned
     * files on replace/remove).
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
     * Sync the linked login account's Gate role (users.role) with the
     * HR role on the employee record. users.role is the Gate authority;
     * Employee.role is the HR record - they must not drift apart.
     */
    protected function syncLinkedUserRole(Employee $employee): void
    {
        // Round 5 P0 #3: users.role is NOT mass-assignable any more, so
        // $user->update(['role' => ...]) would silently drop the write.
        // Explicit assignment only.
        $user = $employee->user;
        if ($user && $user->role !== $employee->role) {
            $user->role = $employee->role;
            $user->save();
            // Security retest (2026-12-12): employee form se role
            // badle to linked login ki saari sessions khatam karo,
            // bilkul UserController wale role change ki tarah.
            // Pehle yeh rasta session zinda chhod deta tha - gate
            // to naya role parh leta tha, lekin purani session ke
            // 2FA/password-confirm flag phir bhi bache rehte thay.
            // Yeh sirf session saaf karta hai, role sync nahi badalta.
            $user->invalidateAllSessions();
        }
    }
}
