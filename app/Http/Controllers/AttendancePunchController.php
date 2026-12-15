<?php

namespace App\Http\Controllers;

use App\Models\AttendancePunch;
use App\Models\AuditLog;
use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

class AttendancePunchController extends Controller
{
    public function index(Request $request)
    {
        // Fix (Technical P1-5): the month filter was substr()'d straight
        // into whereYear/whereMonth - a bad ?month= (e.g. 'abc') silently
        // filtered everything out (or worse). Validate first: a bad filter
        // redirects back with an error instead of a wrong/empty list.
        $request->validate([
            'employee_id' => 'nullable|string|max:50',
            'date' => 'nullable|date',
            'month' => 'nullable|date_format:Y-m',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
        ]);

        $employeeId = $request->input('employee_id');
        $date = $request->input('date');
        $month = $request->input('month');
        $from = $request->input('from');
        $to = $request->input('to');

        // Filter form khaali submit ho to saaf URL par redirect,
        // ?employee_id=&date=&month=&from=&to= wala URL na dikhe,
        // aur Filter dabane ka asar nazar aaye. Sirf tab jab filter
        // keys submit hui hon (page= wali pagination ko chhede baghair).
        // Yeh redirect list ko nahi badalta. Khaali filter ka matlab
        // "koi filter nahi" hi hai, bas URL saaf ho jata hai.
        $filterKeys = ['employee_id', 'date', 'month', 'from', 'to'];
        $submittedFilters = array_intersect_key($request->query->all(), array_flip($filterKeys));
        if ($submittedFilters !== [] && ! $employeeId && ! $date && ! $month && ! $from && ! $to) {
            return redirect()->route('punches.index');
        }

        // Non-admin, non-HR (employee / IT) is FORCED to their own
        // employee code, whatever the request asked for. HR sees all
        // punches (their job); IT sees only their own, like an
        // employee. Unlinked account: empty list + notice.
        $user = auth()->user();
        $noLinkedEmployee = false;
        // Department Manager (2026-12-03): punches of ONLY their own
        // department (by employee code). Unlinked manager (no
        // department) sees nothing - never all departments.
        // M-5 (2026-12-07): acting Head bhi yahan aata hai -
        // headDepartmentIds() mein asli department + delegated
        // departments dono hain (employees index / Daily Report /
        // directory wala pattern). Sirf managedDepartmentId()
        // dekhte to delegated acting head ko sirf apni code
        // nazar aati, us ka department nazar na aata.
        $headDepartmentIds = $user->headDepartmentIds();
        $isHeadScoped = $user->isDepartmentManager() || $user->hasActiveDelegation();
        $deptEmployeeCodes = null;
        if ($isHeadScoped) {
            $deptEmployeeCodes = $headDepartmentIds !== []
                ? Employee::whereIn('department_id', $headDepartmentIds)->pluck('employee_id')->all()
                : [];
        }
        // M-5 (2026-12-07): yeh force sirf un par hai jo Head
        // NAHI hain - acting Head (delegation) bhi is se bahar
        // hai, warna us ki $deptEmployeeCodes wali scope bekar ho
        // jati (department codes AND apni code = sirf apni row).
        // Pehle yahan sirf isDepartmentManager() check hota tha,
        // to delegated non-DM acting head ko sirf apni code nazar
        // aati thi - wahi M-5 wali shikayat.
        if (! $user->isAdmin() && ! $user->isHr() && ! $isHeadScoped) {
            $myEmployee = $user->employee;
            if ($myEmployee) {
                $employeeId = $myEmployee->employee_id;
            } else {
                $noLinkedEmployee = true;
                $employeeId = '__no_linked_employee__';
            }
        } elseif ($user->isAdmin() && ! $employeeId && ! $date && ! $month && ! $from && ! $to) {
            // Admin default filter: the logged-in user's own employee code
            // when no filter was given and the account is linked
            // (Panel Round 1, P3 #1).
            // P0 #1: this default used to apply to HR too, so an HR
            // user opening Punches saw ONLY their own punches until
            // they cleared the filter. HR now gets NO default filter -
            // all punches, with the employee filter shown (see
            // punches/index.blade.php) so HR can narrow down.
            $employeeId = $user->employee?->employee_id;
        }

        // Role Testing Round 8 (F-DM-1): a department manager asking
        // for another department's employee (?employee_id=) gets a
        // 403 - same rule as the leaves apply form
        // (LeaveController::create()) - instead of a silent empty
        // list that looks identical to "no punches". A code matching
        // no employee stays an empty list (nothing to be out of
        // scope of); only a real employee of another department 403s.
        // M-5 (2026-12-07): acting Head ke liye bhi wahi rule -
        // us ke head departments (asli + delegated) se bahar ka
        // employee manga to 403, warna silent empty list usay
        // bhi "no punches" jaisi lagti.
        if ($isHeadScoped && $employeeId) {
            $requestedEmployee = Employee::where('employee_id', $employeeId)->first();
            if ($requestedEmployee && ! in_array((int) $requestedEmployee->department_id, $headDepartmentIds, true)) {
                abort(403, 'You can only view punches of your own department.');
            }
        }

        // Reliability (Team 6, 2026-12-12): view har row par employee
        // ka department dikhati hai, is liye department bhi saath
        // eager load karo. Pehle page ki har row (50 tak) apni alag
        // department query chalati thi. Yeh sirf query kam karta
        // hai, dikhai dene wala data wahi rehta hai.
        $punches = AttendancePunch::with(['employee', 'employee.shift', 'employee.department'])
            ->when($deptEmployeeCodes !== null, function ($query) use ($deptEmployeeCodes) {
                $query->whereIn('employee_id', $deptEmployeeCodes);
            })
            ->when($employeeId, function ($query) use ($employeeId) {
                // Exact match: '704' must NOT match '7044'.
                $query->where('employee_id', $employeeId);
            })
            // Round 5 fix (Technical P1-3): whereDate()/whereYear()/
            // whereMonth() on punch_time compile to date(punch_time) /
            // DATE(punch_time), so the punch_time index is never used and
            // every list re-scans the whole table. Day/month ranges with
            // whereBetween CAN use the index (same pattern
            // ReportController::compute() already uses).
            ->when($date, function ($query) use ($date) {
                $day = Carbon::parse($date);
                $query->whereBetween('punch_time', [$day->copy()->startOfDay(), $day->copy()->endOfDay()]);
            })
            ->when($month, function ($query) use ($month) {
                $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
                $query->whereBetween('punch_time', [$start, $start->copy()->endOfMonth()]);
            })
            ->when($from, function ($query) use ($from) {
                $query->where('punch_time', '>=', Carbon::parse($from)->startOfDay());
            })
            ->when($to, function ($query) use ($to) {
                // date(punch_time) <= $to  ==  punch_time < ($to + 1 day).
                $query->where('punch_time', '<', Carbon::parse($to)->addDay()->startOfDay());
            })
            ->orderByDesc('punch_time')
            ->paginate(50)
            ->withQueryString();

        return view('punches.index', [
            'punches' => $punches,
            'employee_id' => $noLinkedEmployee ? null : $employeeId,
            'date' => $date,
            'month' => $month,
            'from' => $from,
            'to' => $to,
            'noLinkedEmployee' => $noLinkedEmployee,
            // Item 11: NO silent Shift::first() fallback - null means
            // "no shift assigned"; the view prefers employee->shift
            // and judges nothing when neither exists.
            'shift' => null,
            // Department manager's filter dropdown lists ONLY their
            // own department's employees (no staff-list leak).
            // Round 5 fix (Team 1 F-12 / Technical P2-7): the dropdown
            // was the FULL staff list for every role (names + codes),
            // unbounded - the view only renders it for approvers, but
            // the controller over-shared. A plain employee / IT user now
            // gets only their own record; admin/HR get the list capped
            // at 500 (the list itself is paginated at 50, the dropdown
            // was not).
            // M-5 (2026-12-07): dropdown bhi head departments se -
            // acting Head ko apne (asli + delegated) departments
            // ke employees dikhte hain, sirf apni code nahi.
            'employees' => ($isHeadScoped
                ? Employee::whereIn('department_id', $headDepartmentIds)
                : (($user->isAdmin() || $user->isHr())
                    ? Employee::query()
                    : Employee::where('employee_id', $user->employee?->employee_id ?? '__none__')))
                ->orderBy('name')->limit(500)->get(['employee_id', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        // Manual punch is an HR correction - admin or HR (HR Fix,
        // Team A: Gate 'manage-punches'). Was manage-employees
        // (admin-only), so HR could not record a correction punch.
        Gate::authorize('manage-punches');

        $data = $request->validate([
            'employee_id' => 'required|string|max:50|exists:employees,employee_id',
            // Fix (Technical P1-8): no future punches - a manual punch must
            // never be dated ahead of now.
            'punch_time' => 'required|date|before_or_equal:now',
            'punch_type' => 'required|in:in,out',
            // Master Report 7 (Team 1 P1-1): max:240, not 255 - store()
            // prefixes every note with the 15-char 'HR correction: ',
            // so a 255-char note became 270 chars and PostgreSQL
            // refused the insert into varchar(255) with 22001 (a raw
            // 500 on a valid input; SQLite never enforces the length,
            // so the test suite never saw it). The prefix + truncate
            // below is belt-and-braces for the same reason.
            'note' => 'nullable|string|max:240',
        ]);

        // Fix (Technical P1-8): the employee must be ACTIVE - a manual punch
        // for a deactivated (left) employee must not be recorded.
        $targetEmployee = Employee::where('employee_id', $data['employee_id'])->first();
        if (! $targetEmployee || ! $targetEmployee->is_active) {
            return back()->withInput()->withErrors([
                'employee_id' => 'This employee is inactive (or does not exist) - a manual punch cannot be recorded for them.',
            ]);
        }

        // H-1 (2026-12-07): biometric consent is ENFORCED on the
        // manual path too - ADMS ingestion wali check ka manual
        // hissa. Bina consent ke punch HR correction se bhi record
        // nahi hota; pehle employee form se consent deni hai, phir
        // punch record karein. (Manual punch ka source 'manual'
        // hai, biometric nahi - lekin yeh phir bhi attendance ka
        // record hai, aur consent ke baghair attendance record
        // karna hi woh kaam hai jo H-1 rokta hai.)
        // Team 4 (2026-12-15): joining date se pehle ka manual
        // punch bhi mana hai - us din employee tha hi nahi.
        // Correction approval par bhi yahi rule hai.
        if ($targetEmployee->joining_date
            && Carbon::parse($data['punch_time'])->startOfDay()->lt(Carbon::parse($targetEmployee->joining_date)->startOfDay())) {
            return back()->withInput()->withErrors([
                'punch_time' => 'This punch time is before the employee joining date - it cannot be recorded.',
            ]);
        }

        if (! $targetEmployee->hasBiometricConsent()) {
            return back()->withInput()->withErrors([
                'employee_id' => 'This employee has not given biometric consent - a manual punch cannot be recorded for them until consent is given on their employee record.',
            ]);
        }

        // Fix (Technical P1-8): an Out punch must come AFTER the last In
        // punch - an Out with no preceding In (or before the last In) is
        // an impossible sequence and is refused, not stored.
        // Round 5 fix (Technical P2-8): this check ran BEFORE the
        // 'Y-m-d H:i:s' normalisation below, comparing the raw form value
        // ('2026-12-03T09:00') against stored values ('2026-12-03
        // 09:00:00') - on SQLite the comparison is lexicographic and
        // 'T' > ' ', so an In at exactly the Out time passed the
        // "before" test, and on PostgreSQL the same comparison is a real
        // timestamp comparison (cross-driver behaviour differed for
        // identical input - the exact class the live tests exposed).
        // Normalise FIRST (same line as the duplicate check uses), then
        // compare. A second Out after an Out is also refused now: the
        // old check only required SOME In before the Out, so
        // In 09:00 → Out 17:00 → Out 18:00 was accepted and the extra
        // Out was silently ignored by DayHours::calculate().
        $data['punch_time'] = Carbon::parse($data['punch_time'])->format('Y-m-d H:i:s');
        // Master Report 10: mirror of the Out check below - an In
        // punch whose latest preceding punch is already an In is an
        // impossible sequence (In 09:00 -> In 10:00, with no Out in
        // between) and is refused, not stored. The old code only
        // guarded Out-after-Out, so a double In was accepted and
        // DayHours silently used only the last one.
        if ($data['punch_type'] === 'in') {
            $latestBefore = AttendancePunch::where('employee_id', $data['employee_id'])
                ->where('punch_time', '<', $data['punch_time'])
                ->orderByDesc('punch_time')
                ->first();
            if ($latestBefore && $latestBefore->punch_type === 'in') {
                return back()->withInput()->withErrors([
                    'punch_time' => 'The latest punch before this time is already an In - record an Out punch first.',
                ]);
            }
        }
        if ($data['punch_type'] === 'out') {
            $lastIn = AttendancePunch::where('employee_id', $data['employee_id'])
                ->where('punch_type', 'in')
                ->where('punch_time', '<', $data['punch_time'])
                ->orderByDesc('punch_time')
                ->first();
            if (! $lastIn) {
                return back()->withInput()->withErrors([
                    'punch_time' => 'No In punch exists before this Out time - record the In punch first.',
                ]);
            }
            $latestBefore = AttendancePunch::where('employee_id', $data['employee_id'])
                ->where('punch_time', '<', $data['punch_time'])
                ->orderByDesc('punch_time')
                ->first();
            if ($latestBefore && $latestBefore->punch_type === 'out') {
                return back()->withInput()->withErrors([
                    'punch_time' => 'The latest punch before this time is already an Out - record an In punch first.',
                ]);
            }
        }

        // Full-function audit 2026-12-05 - mirror of the checks above,
        // FORWARD: the punch AFTER the new time must alternate too. The
        // old code only looked backwards, so a manual Out at 10:00
        // landed between In 09:00 and Out 17:00 - DayHours then paired
        // In 09:00 with the FIRST Out (10:00) and the day's effective
        // hours collapsed from 8h to 1h. Same for a manual In landing
        // just before an existing In. An In followed by an Out (or no
        // punch after it) is fine, as is an Out followed by an In.
        $nextPunch = AttendancePunch::where('employee_id', $data['employee_id'])
            ->where('punch_time', '>', $data['punch_time'])
            ->orderBy('punch_time')
            ->first();
        if ($nextPunch && $nextPunch->punch_type === $data['punch_type']) {
            return back()->withInput()->withErrors([
                'punch_time' => $data['punch_type'] === 'in'
                    ? 'The next punch after this time is already an In - record an Out punch first.'
                    : 'The next punch after this time is already an Out - record an In punch first.',
            ]);
        }

        // punch_time is already normalised to 'Y-m-d H:i:s' above
        // (before the Out check) - the duplicate check and the insert
        // below both use that form. The form sends datetime-local as
        // '2026-12-03T09:00' but the DB stores '2026-12-03 09:00:00';
        // on SQLite the raw string never equals the stored value, so an
        // un-normalised duplicate check would silently miss. The DB
        // unique index can't save it either: device_serial is NULL for
        // manual punches and NULLs are distinct in unique indexes, so
        // the same punch would be saved twice.

        // Round 3 (Team 2 P2): the source enum now has a real 'manual'
        // value (migration 210100) - an HR-correction punch is saved as
        // 'manual', never as 'mobile' and never mistaken for a biometric
        // (fingerprint) punch. The correction reason goes in `note`.
        // Punches stay append-only: no edit/delete routes - a wrong entry
        // is corrected by a new, audited entry, never by editing history.
        $data['source'] = 'manual';
        $data['device_serial'] = null;
        // Dual verification (2026-12-04, Master Report 10): a manual
        // HR-correction punch has no device verification at all - mark
        // it so, never as a verified biometric punch. verification_*
        // are NOT mass-assignable, so they are NOT put in $data (the
        // create() below would silently drop them) - they are assigned
        // explicitly on the created punch instead.
        // HR Fix (Team A): label the punch clearly as an HR correction
        // in `note`. The source is 'manual' (migration 210100) - never
        // 'biometric'; the note is what carries the reason the HR user
        // typed. Master Report 7 (Team 1 P1-1): truncate after prefixing
        // so prefix + note can never exceed the varchar(255) column,
        // whatever the validation above allowed through.
        $data['note'] = mb_substr('HR correction: ' . ($data['note'] ?? 'Manual punch recorded by HR/admin.'), 0, 255);

        $exists = AttendancePunch::where('employee_id', $data['employee_id'])
            ->where('punch_time', $data['punch_time'])
            ->where('punch_type', $data['punch_type'])
            ->exists();

        if ($exists) {
            return back()->withErrors(['punch_time' => 'This employee already has a punch at this time.']);
        }

        // P2-02: the exists() check above is check-then-act - a
        // concurrent duplicate (same employee/time/type) hits the DB
        // unique index and used to surface as a raw 500 QueryException.
        // Catch the integrity violation (SQLSTATE class 23) and show
        // the same friendly "already exists" error instead.
        try {
            $punch = AttendancePunch::create($data);
            $punch->verification_factors = null;
            $punch->verification_status = 'not_applicable';
            $punch->save();
        } catch (\Illuminate\Database\QueryException $e) {
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withInput()->withErrors([
                    'punch_time' => 'This employee already has a punch at this time.',
                ]);
            }
            // Master Report 7 (Team 1 P1-1): a value-too-long error
            // (SQLSTATE class 22, e.g. 22001 on PostgreSQL) is the
            // same class of user-fixable input error as the duplicate
            // above - show it friendly instead of a raw 500.
            if (str_starts_with((string) $e->getCode(), '22')) {
                return back()->withInput()->withErrors([
                    'note' => 'A field value is too long for the database - shorten the note and try again.',
                ]);
            }
            throw $e;
        }

        AuditLog::record('punch.created', $punch, null, $punch->toArray());

        return redirect()->route('punches.index')
            ->with('success', 'Punch saved.');
    }
}
