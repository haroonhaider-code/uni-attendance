<?php
// Yeh file attendance punches (In/Out) dikhati aur manual punch record karti hai — list role ke hisaab se scope hoti hai (employee sirf apne, manager sirf apni department), manual punch sirf HR/Admin ki correction hoti hai aur history kabhi edit nahi hoti.
namespace App\Http\Controllers;

use App\Models\AttendancePunch;
use App\Models\AuditLog;
use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
/**
 * Punches ka controller — list (role-scoped) aur manual punch (HR correction).
 * Punches append-only hain: koi edit/delete route nahi; ghalat entry nayi,
 * audited entry se theek hoti hai.
 */
class AttendancePunchController extends Controller
{
    /**
     * Punches ki list dikhata hai — filters: employee_id, date, month, from/to.
     * Role ke hisaab se scope hoti hai: employee/IT sirf apne punches dekhte
     * hain, department manager sirf apni department ke, HR sab dekhte hain,
     * admin ko default apne punches dikhte hain jab koi filter na ho.
     * Route: punches.index.
     */
    public function index(Request $request)
    {
        // Pehle month filter seedha substr() kar ke whereYear/whereMonth mein
        // daal diya jata tha — ghalat ?month= (masalan 'abc') chhup kar sab kuch
        // filter kar deta tha (ya us se bura). Pehle validate karte hain: ghalat
        // filter par ghalat/khaali list ke bajaye error ke saath wapas bhejte hain.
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

        // Admin/HR ke ilawa (employee / IT) ko zabardasti apna hi employee code
        // dikhaya jata hai, request mein jo bhi manga ho. HR ko saare punches
        // dikhte hain (un ka kaam hai); IT ko sirf apne, employee ki tarah.
        // Unlinked account: khaali list + notice.
        $user = auth()->user();
        $noLinkedEmployee = false;
        // Department Manager (2026-12-03): sirf apni department ke punches
        // (employee code se). Unlinked manager (koi department nahi) ko kuch
        // nahi dikhta — kabhi saari departments nahi.
        $deptEmployeeCodes = null;
        if ($user->isDepartmentManager()) {
            $managed = $user->managedDepartmentId();
            $deptEmployeeCodes = $managed !== null
                ? Employee::where('department_id', $managed)->pluck('employee_id')->all()
                : [];
        }
        if (! $user->isAdmin() && ! $user->isHr() && ! $user->isDepartmentManager()) {
            $myEmployee = $user->employee;
            if ($myEmployee) {
                $employeeId = $myEmployee->employee_id;
            } else {
                $noLinkedEmployee = true;
                $employeeId = '__no_linked_employee__';
            }
        } elseif ($user->isAdmin() && ! $employeeId && ! $date && ! $month && ! $from && ! $to) {
            // Admin ka default filter: jab koi filter na diya ho aur account
            // linked ho to logged-in user ka apna employee code lagta hai.
            // Pehle yeh default HR par bhi lagta tha, is liye HR Punches kholte
            // hi sirf apne punches dekhta tha jab tak filter na hataye. Ab HR
            // ko koi default filter nahi milta — saare punches dikhte hain, aur
            // employee filter dikhaya jata hai (dekhein punches/index.blade.php)
            // taa ke HR khud narrow down kar sake.
            // (Yeh default sirf tab lagta hai jab account linked ho.)
            $employeeId = $user->employee?->employee_id;
        }

        // Department manager kisi doosri department ke employee ka
        // ?employee_id= mange to 403 milta hai — leaves wale apply form jaisi
        // rule (LeaveController::create()) — chhup kar khaali list ke bajaye,
        // jo "no punches" jaisi lagti. Koi code jo kisi employee se match na
        // kare, woh khaali list hi rehta hai (us ka koi scope nahi hota); sirf
        // doosri department ka asal employee 403 deta hai.
        // Is se manager ko saaf pata chalta hai ke yeh scope ka masla hai, data ka nahi.
        if ($user->isDepartmentManager() && $employeeId) {
            $requestedEmployee = Employee::where('employee_id', $employeeId)->first();
            if ($requestedEmployee && (int) $requestedEmployee->department_id !== (int) ($user->managedDepartmentId() ?? 0)) {
                abort(403, 'You can only view punches of your own department.');
            }
        }

        $punches = AttendancePunch::with(['employee', 'employee.shift'])
            ->when($deptEmployeeCodes !== null, function ($query) use ($deptEmployeeCodes) {
                $query->whereIn('employee_id', $deptEmployeeCodes);
            })
            ->when($employeeId, function ($query) use ($employeeId) {
                // Exact match: '704' ko '7044' se match nahi hona chahiye.
                $query->where('employee_id', $employeeId);
            })
            // whereDate()/whereYear()/whereMonth() punch_time par date(punch_time) /
            // DATE(punch_time) bana dete hain, is liye punch_time ka index kabhi use
            // nahi hota aur har list poori table dobara scan karti hai. Day/month ki
            // range whereBetween se index use kar sakti hai (wahi pattern jo
            // ReportController::compute() pehle se use karta hai).
            // (Yeh index use karne ke liye zaroori hai — poori table scan nahi hoti.)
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
                // date(punch_time) <= $to ka matlab hai punch_time < ($to + 1 din).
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
            // Item 11: chhup kar Shift::first() fallback nahi — null ka matlab hai
            // "koi shift assign nahi"; view employee->shift ko tarjeeh deta hai aur
            // jab dono na hon to kuch judge nahi karta.
            'shift' => null,
            // Department manager ke filter dropdown mein sirf us ki apni
            // department ke employees hote hain (staff list leak nahi hoti).
            // Pehle dropdown har role ke liye POORI staff list thi (naam +
            // code), bina limit ke — view use sirf approvers ko dikhata tha,
            // lekin controller zyada share kar raha tha.
            // Ab plain employee / IT user ko sirf apna record milta hai;
            // admin/HR ko list 500 par capped milti hai (list khud 50 par
            // paginated hai, dropdown nahi thi).
            // Is se koi role doosre ki staff list nahi dekh sakta.
            'employees' => ($user->isDepartmentManager()
                ? Employee::where('department_id', $user->managedDepartmentId() ?? 0)
                : (($user->isAdmin() || $user->isHr())
                    ? Employee::query()
                    : Employee::where('employee_id', $user->employee?->employee_id ?? '__none__')))
                ->orderBy('name')->limit(500)->get(['employee_id', 'name']),
        ]);
    }
    /**
     * Manual punch save karta hai — sirf Admin/HR (gate manage-punches).
     * In/Out ki tartib, duplicate aur active-employee check ke baad hi save
     * hota hai. Har punch audit-log mein jata hai. Route: punches.store.
     */
    public function store(Request $request)
    {
        // Manual punch HR ki correction hai — admin ya HR (gate 'manage-punches').
        // Pehle manage-employees (sirf admin) tha, is liye HR correction punch
        // record nahi kar sakta tha.
        Gate::authorize('manage-punches');

        $data = $request->validate([
            'employee_id' => 'required|string|max:50|exists:employees,employee_id',
            // Future punches mana hain — manual punch kabhi ab se aage ki date
            // par nahi hona chahiye.
            'punch_time' => 'required|date|before_or_equal:now',
            'punch_type' => 'required|in:in,out',
            // max:240 hai, 255 nahi — store() har note ke aage 15-char ka
            // 'HR correction: ' prefix lagata hai, is liye 255-char ka note 270
            // chars ka ho jata aur PostgreSQL varchar(255) mein insert karne se
            // 22001 error ke saath mana kar deta (valid input par raw 500;
            // SQLite length enforce hi nahi karta, is liye test suite ne kabhi
            // dekha hi nahi). Neeche prefix + truncate isi liye belt-and-braces hai.
            // (Validation max:240 hai, isi liye prefix ke baad bhi 255 se neeche rehta hai.)
            'note' => 'nullable|string|max:240',
        ]);

        // Employee ACTIVE hona chahiye — deactivated (ja chuke) employee ke liye
        // manual punch record nahi hota.
        $targetEmployee = Employee::where('employee_id', $data['employee_id'])->first();
        if (! $targetEmployee || ! $targetEmployee->is_active) {
            return back()->withInput()->withErrors([
                'employee_id' => 'This employee is inactive (or does not exist) — a manual punch cannot be recorded for them.',
            ]);
        }

        // Out punch, aakhri In punch ke BAAD aani chahiye — bina pehle wale In
        // ke Out (ya aakhri In se pehle wali Out) namumkin sequence hai aur
        // store nahi hoti, mana kar di jati hai.
        // Yeh check pehle 'Y-m-d H:i:s' normalisation se PEHLE chalta tha aur
        // raw form value ('2026-12-03T09:00') ko stored values ('2026-12-03
        // 09:00:00') se compare karta tha — SQLite par comparison lexicographic
        // hoti hai aur 'T' > ' ' hai, is liye Out ke bilkul barabar waqt wali In
        // "pehle" wali test pass kar jati thi, aur PostgreSQL par wahi comparison
        // asal timestamp comparison hoti hai (aik hi input par do drivers ka
        // farq — wahi qisam jo live tests ne pakdi thi).
        // Pehle NORMALISE karo (wahi line jo duplicate check use karta hai),
        // phir compare karo. Doosri Out, Out ke baad bhi ab mana hai: purana
        // check sirf yeh mangta tha ke Out se pehle KOI In ho, is liye
        // In 09:00 → Out 17:00 → Out 18:00 accept ho jata tha aur extra Out
        // ko DayHours::calculate() chhup kar ignore kar deta tha.
        // (Normalise karna isi liye zaroori hai — dono drivers par aik jaisa natija aaye.)
        $data['punch_time'] = Carbon::parse($data['punch_time'])->format('Y-m-d H:i:s');
        // Out wale check ka mirror — aik In punch jis se pehle wali taaza punch
        // bhi In ho, woh namumkin sequence hai (In 09:00 -> In 10:00, beech mein
        // koi Out nahi) aur store nahi hoti, mana kar di jati hai.
        // Purana code sirf Out-after-Out rokta tha, is liye double In accept
        // ho jati thi aur DayHours chhup kar sirf aakhri wali use karta tha.
        // (Dono taraf ki sequence check se In/Out ki chain hamesha alternate rehti hai.)
        if ($data['punch_type'] === 'in') {
            $latestBefore = AttendancePunch::where('employee_id', $data['employee_id'])
                ->where('punch_time', '<', $data['punch_time'])
                ->orderByDesc('punch_time')
                ->first();
            if ($latestBefore && $latestBefore->punch_type === 'in') {
                return back()->withInput()->withErrors([
                    'punch_time' => 'The latest punch before this time is already an In — record an Out punch first.',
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
                    'punch_time' => 'No In punch exists before this Out time — record the In punch first.',
                ]);
            }
            $latestBefore = AttendancePunch::where('employee_id', $data['employee_id'])
                ->where('punch_time', '<', $data['punch_time'])
                ->orderByDesc('punch_time')
                ->first();
            if ($latestBefore && $latestBefore->punch_type === 'out') {
                return back()->withInput()->withErrors([
                    'punch_time' => 'The latest punch before this time is already an Out — record an In punch first.',
                ]);
            }
        }

        // punch_time oopar hi 'Y-m-d H:i:s' mein normalise ho chuka hai (Out
        // check se pehle) — duplicate check aur neeche wala insert dono wahi
        // form use karte hain. Form datetime-local '2026-12-03T09:00' bhejta
        // hai lekin DB '2026-12-03 09:00:00' store karta hai; SQLite par raw
        // string stored value se kabhi barabar nahi hoti, is liye bina
        // normalisation wala duplicate check chhup kar miss kar jata. DB ka
        // unique index bhi nahi bacha sakta: manual punches ke liye device_serial
        // NULL hota hai aur unique index mein NULLs alag-alag hote hain, is liye
        // wahi punch do dafa save ho jata.

        // Source enum mein ab asal 'manual' value hai (migration 210100) — HR
        // correction wala punch 'manual' save hota hai, kabhi 'mobile' nahi aur
        // kabhi biometric (fingerprint) punch samajh kar nahi. Correction ki
        // wajah `note` mein jati hai. Punches append-only rehte hain: koi
        // edit/delete routes nahi — ghalat entry nayi, audited entry se theek
        // hoti hai, history edit kar ke kabhi nahi.
        $data['source'] = 'manual';
        $data['device_serial'] = null;
        // Dual verification (2026-12-04): manual HR-correction punch ki koi
        // device verification hoti hi nahi — use aisa hi mark karo, kabhi
        // verified biometric punch ke tor par nahi.
        // verification_* fields mass-assignable NAHI hain, is liye woh $data
        // mein NAHI daale jate (neeche wala create() unhein chhup kar drop kar
        // deta) — woh created punch par seedha assign kiye jate hain.
        // (Manual punch kabhi device se verified nahi hota — status 'not_applicable' hai.)
        // Punch ko `note` mein saaf HR correction likh kar label karo. Source
        // 'manual' hai (migration 210100) — kabhi 'biometric' nahi; note hi woh
        // jagah hai jahan HR user ki likhi wajah hoti hai.
        // Prefix lagane ke baad truncate karo taa ke prefix + note kabhi
        // varchar(255) column se zyada na ho, validation ne jo bhi allow kiya ho.
        $data['note'] = mb_substr('HR correction: ' . ($data['note'] ?? 'Manual punch recorded by HR/admin.'), 0, 255);

        $exists = AttendancePunch::where('employee_id', $data['employee_id'])
            ->where('punch_time', $data['punch_time'])
            ->where('punch_type', $data['punch_type'])
            ->exists();

        if ($exists) {
            return back()->withErrors(['punch_time' => 'This employee already has a punch at this time.']);
        }

        // Oopar wala exists() check check-then-act hai — aik saath aaya hua
        // duplicate (wahi employee/waqt/type) DB ke unique index se takrata hai
        // aur pehle raw 500 QueryException ban jata tha. Integrity violation
        // (SQLSTATE class 23) pakdo aur wahi friendly "already exists" error
        // dikhao.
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
            // Value-too-long error (SQLSTATE class 22, masalan PostgreSQL par
            // 22001) bhi user se theek hone wali input error hai, bilkul oopar
            // wale duplicate ki tarah — raw 500 ke bajaye friendly dikhao.
            // (Yeh usi try/catch mein pakda jata hai.)
            if (str_starts_with((string) $e->getCode(), '22')) {
                return back()->withInput()->withErrors([
                    'note' => 'A field value is too long for the database — shorten the note and try again.',
                ]);
            }
            throw $e;
        }

        AuditLog::record('punch.created', $punch, null, $punch->toArray());

        return redirect()->route('punches.index')
            ->with('success', 'Punch saved.');
    }
}
