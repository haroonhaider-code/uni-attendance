<?php
// Yeh file overtime (OT) approvals ko manage karti hai — payroll export mein sirf APPROVED OT gini jati hai; minutes hamesha asal after-shift stay (punches) se capped hote hain aur koi apni entry khud decide nahi karta.
namespace App\Http\Controllers;

use App\Models\AttendancePunch;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\OvertimeApproval;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Overtime approvals (Payroll Export, Haroon 2026-12-04).
 *
 * Admin/HR kisi bhi employee ki OT entry record kar ke approve ya reject
 * karte hain; plain employee (ya DM / IT) sirf APNI OT entry file kar sakta
 * hai (gate file-overtime — store() employee_id ko filer ki apni record par
 * force karta hai aur kisi aur employee par 403 deta hai).
 *
 * Payroll export mein sirf APPROVED entries gini jati hain — pending ya
 * rejected entry kabhi hours nahi jodti. Approve/reject sirf Admin/HR
 * karte hain (manage-overtime) aur koi kabhi apni entry khud decide nahi
 * karta (blockSelfDecision).
 */
class OvertimeApprovalController extends Controller
{
    /**
     * OT entries ki list dikhata hai — diye gaye mahine ki, status filter ke
     * saath. Admin/HR (manage-overtime) sab entries dekhte hain; baaki sab
     * (file-overtime) sirf apni entries dekhte hain. Approve/reject yahan se
     * nahi hota — woh alag actions hain. Route: overtime-approvals.index.
     */
    public function index(Request $request)
    {
        // Koi bhi active login yeh page KHOL sakta hai — Admin/HR (manage-overtime)
        // ko har entry dikhti hai, baaki sab (file-overtime) ko sirf APNI entries.
        // Approve/reject sirf manage-overtime wale karte hain (dekhein approve()/
        // reject()).
        $isManager = Gate::allows('manage-overtime');
        if (! $isManager && ! Gate::allows('file-overtime')) {
            abort(403);
        }

        $request->validate([
            'month' => 'nullable|date_format:Y-m',
            'status' => 'nullable|in:pending,approved,rejected',
        ]);

        $month = $request->input('month', Carbon::now()->format('Y-m'));
        $status = $request->input('status');
        $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $approvals = OvertimeApproval::with(['employee', 'decider'])
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->when($status, fn ($q) => $q->where('status', $status))
            // Non-manager ko sirf apni entries dikhti hain — gate akele kabhi
            // doosre employee ki OT na dikhaye. Unlinked login (actor id 0) kisi
            // se match nahi karta (fail closed) — poori list dekhne ke bajaye
            // kuch nahi dekhta.
            ->when(! $isManager, fn ($q) => $q->where('employee_id', $this->actorEmployeeId()))
            ->orderBy('date', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();

        // Record form ka employee dropdown: Admin/HR kisi bhi active employee ko
        // chun sakte hain; self-filer ko sirf apni record milti hai.
        // (Login linked na ho to list khaali hoti hai — view phir "admin se link
        // karne ko kahein" dikhata hai, aisi dropdown ke bajaye jo kabhi submit
        // hi na ho sake.)
        $employees = $isManager
            ? Employee::where('is_active', true)->orderBy('name')->get()
            : Employee::where('id', $this->actorEmployeeId())->where('is_active', true)->orderBy('name')->get();

        return view('overtime-approvals.index', [
            'month' => $month,
            'status' => $status,
            'approvals' => $approvals,
            'employees' => $employees,
        ]);
    }
    /**
     * OT entry file karta hai — Admin/HR kisi ke liye, baaki sirf apne liye.
     * Aik din mein aik live entry; minutes asal after-shift stay se zyada
     * nahi ho sakte. Route: overtime-approvals.store.
     */
    public function store(Request $request)
    {
        // Admin/HR (manage-overtime) kisi bhi employee ke liye file karte hain;
        // baaki sab (file-overtime) sirf APNE liye — neeche wala employee_id
        // check yahi enforce karta hai.
        $isManager = Gate::allows('manage-overtime');
        if (! $isManager && ! Gate::allows('file-overtime')) {
            abort(403);
        }

        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'date' => [
                'required', 'date', 'before_or_equal:today',
                // Har employee ke liye har din sirf AIK LIVE OT record — doosri
                // entry usi din ki duplicate hai, doosra OT block nahi.
                // DB ka unique partial hai (sirf pending + approved, migration
                // 2026_12_04_000010), is liye yeh rule bhi unhi live statuses
                // par lagti hai — REJECTED entry usi din ki nayi filing kabhi
                // nahi rokti. (Pending ya approved entry ho to dobara file
                // karna mana hai.)
                Rule::unique('overtime_approvals')->where(fn ($q) => $q->where('employee_id', $request->input('employee_id'))->whereIn('status', ['pending', 'approved'])),
            ],
            'minutes' => ['required', 'integer', 'min:1', 'max:720'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'date.unique' => 'An overtime entry for this employee on this date already exists.',
        ]);

        // Inactive (ja chuke) employee ki OT entry mana hai — index dropdown mein
        // sirf active employees hote hain, lekin aik crafted request phir bhi
        // file kar sakti thi.
        $targetEmployee = Employee::find((int) $validated['employee_id']);
        if (! $targetEmployee || ! $targetEmployee->is_active) {
            return back()->withInput()->withErrors([
                'employee_id' => 'This employee is inactive — overtime cannot be recorded for them.',
            ]);
        }

        // Self-filing: non-manager sirf APNI OT file karta hai. Unlinked login
        // kuch own nahi karta (fail closed); kisi aur employee ke liye file
        // karna 403 hai, chhup kar re-scope nahi.
        // Filer ko mana nazar aana chahiye, kisi aur ke naam par mystery
        // entry nahi.
        if (! $isManager) {
            $actorId = $this->actorEmployeeId();
            if ($actorId <= 0) {
                return back()->withInput()->withErrors([
                    'employee_id' => 'Your login is not linked to an employee record — ask an admin to link it before filing overtime.',
                ]);
            }
            if ($actorId !== (int) $validated['employee_id']) {
                abort(403, 'You can only file overtime for yourself.');
            }
        }

        // ADMIN/HR user kabhi apne liye overtime record nahi karta — apni OT
        // record karna khud approve karne ki taraf pehla qadam hota.
        // Doosra admin/HR un ke liye record kar sakta hai (approve() phir bhi
        // owner ko 403 deta hai — dekhein blockSelfDecision()).
        // Yeh block sirf manager par lagta hai: plain employee ki APNI entry
        // self-filing hai, yeh mana nahi hai.
        // (Khud ke liye record karna aur khud approve karna aik hi baat hai.)
        if ($isManager && $this->actorEmployeeId() > 0 && $this->actorEmployeeId() === (int) $validated['employee_id']) {
            return back()->withInput()->withErrors([
                'employee_id' => 'You cannot record overtime for yourself — ask another admin or HR to record it.',
            ]);
        }

        // Minutes, employee ke ASAL after-shift stay (punches) se capped hote
        // hain, typed number se kabhi nahi.
        // Asal stay se zyada claim seedha mana hota hai — ReportController
        // pehle hi sirf approved OT ginta hai, is liye inflated approved entry
        // un hours ki payment karwa deti jo kisi ne kaam hi nahi kiye.
        // (Cap rawAfterShiftMinutes() se aata hai — dekhein neeche.)
        $rawMinutes = $this->rawAfterShiftMinutes($targetEmployee, $validated['date']);
        // rawAfterShiftMinutes() null deta hai jab stay verify hi nahi ho sakta
        // (koi shift nahi, ya shift par koi end_time nahi) — purana code phir
        // cap poora skip kar deta tha, is liye bina shift wala employee zero
        // punches par bhi 720-minute form max tak record kar sakta tha.
        // Cap kabhi invent nahi kiya jata: bina verifiable after-shift stay ke
        // entry seedha mana hoti hai.
        // (Null ka matlab hai "pata nahi", zero ka matlab hai "koi OT nahi".)
        if ($rawMinutes === null) {
            return back()->withInput()->withErrors([
                'minutes' => 'overtime cannot be verified - employee has no shift end time',
            ]);
        }
        if ((int) $validated['minutes'] > $rawMinutes) {
            return back()->withInput()->withErrors([
                'minutes' => "Overtime exceeds the actual stay: this employee stayed {$rawMinutes} minute(s) after shift end on {$validated['date']} (last check-out punch), but {$validated['minutes']} minute(s) were entered. Record the missing punch (or a correction) first, then record overtime.",
            ]);
        }

        // Create, oopar wale Rule::unique check se race kar sakta hai (do filings
        // aik saath) — 23xxx violation par friendly duplicate error aata hai,
        // kabhi 500 nahi.
        try {
            $approval = OvertimeApproval::create([
                'employee_id' => $validated['employee_id'],
                'date' => $validated['date'],
                'minutes' => $validated['minutes'],
                'note' => $validated['note'] ?? null,
            ]);
            // 'status' mass-assignable NAHI hai (OvertimeApproval::$fillable) —
            // create() ke baad seedha set karo.
            // (DB default bhi 'pending' hai, lekin explicit assignment hi
            // auditable intent hai.)
            $approval->status = 'pending';
            $approval->save();
        } catch (\Illuminate\Database\QueryException $e) {
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withInput()->withErrors([
                    'date' => 'An overtime entry for this employee on this date already exists.',
                ]);
            }
            throw $e;
        }

        AuditLog::record('overtime.created', $approval, null, $approval->toArray());

        return redirect()->route('overtime-approvals.index', ['month' => Carbon::parse($validated['date'])->format('Y-m')])
            ->with('success', 'Overtime entry recorded as pending — approve it for the hours to count in payroll.');
    }
    /**
     * OT entry approve karta hai — sirf Admin/HR (gate manage-overtime),
     * khud ki entry kabhi nahi. Transaction + row lock ke andar pending
     * status, active employee aur minutes cap dobara check hota hai.
     */
    public function approve(OvertimeApproval $overtimeApproval)
    {
        Gate::authorize('manage-overtime');
        $this->blockSelfDecision($overtimeApproval);

        if (! $overtimeApproval->isPending()) {
            return back()->with('error', 'Only a pending overtime entry can be approved.');
        }

        // Aik hi transaction mein decide karo, row lock ke peeche, aur sab kuch
        // andar dobara check karo — pending status, employee ab bhi active hai,
        // aur minutes ka cap ASAL after-shift stay se.
        // (Entry record hone ke baad punches badal gaye hon to bhi cap taaza
        // stay se check hota hai.)
        return DB::transaction(function () use ($overtimeApproval) {
            $locked = OvertimeApproval::where('id', $overtimeApproval->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isPending()) {
                return back()->with('error', 'Only a pending overtime entry can be approved — this entry was already decided.');
            }
            $employee = Employee::where('id', $locked->employee_id)->lockForUpdate()->first();
            if (! $employee || ! $employee->is_active) {
                return back()->with('error', 'This employee is inactive — the overtime entry cannot be approved.');
            }
            $rawMinutes = $this->rawAfterShiftMinutes($employee, $locked->date->toDateString());
            if ($rawMinutes === null) {
                return back()->with('error', 'Overtime cannot be verified — the employee has no shift end time.');
            }
            if ((int) $locked->minutes > $rawMinutes) {
                return back()->with('error', "Overtime exceeds the actual stay: this employee stayed {$rawMinutes} minute(s) after shift end on {$locked->date->toDateString()}, but {$locked->minutes} minute(s) were recorded.");
            }

            $old = $locked->toArray();
            // 'status' / decided_* mass-assignable nahi hain — LOCKED row par
            // seedha assignment.
            $locked->status = 'approved';
            $locked->decided_by = auth()->id();
            $locked->decided_at = now();
            $locked->save();

            AuditLog::record('overtime.approved', $overtimeApproval, $old, $locked->fresh()->toArray());

            return back()->with('success', 'Overtime approved — the hours now count in the payroll export.');
        });
    }
    /**
     * OT entry reject karta hai — sirf Admin/HR, khud ki entry kabhi nahi.
     * Reject hamesha mumkin hai (cap/active check yahan nahi hota); sirf
     * pending re-check aur row lock rehta hai.
     */
    public function reject(Request $request, OvertimeApproval $overtimeApproval)
    {
        Gate::authorize('manage-overtime');
        $this->blockSelfDecision($overtimeApproval);

        if (! $overtimeApproval->isPending()) {
            return back()->with('error', 'Only a pending overtime entry can be rejected.');
        }

        $validated = $request->validate([
            'decision_note' => ['required', 'string', 'max:500'],
        ]);

        // Reject hamesha mumkin hona chahiye. Purana code yahan bhi minutes cap
        // + employee-active check dobara karta tha (approve() jaisa), is liye
        // aik pending entry jis ka employee tab se deactivate ho gaya ho, ya jis
        // ke recorded minutes ab punches se match na karte hon, woh na approve
        // ho sakti thi na reject — hamesha ke liye undecidable — jab ke pending
        // row usi date ki dobara filing bhi rokti rehti thi.
        // Reject karna yeh record karta hai ke entry count NAHI karti; us ke
        // liye na verifiable stay chahiye na active employee.
        // Cap/active checks sirf store() aur approve() mein hain. Transaction +
        // row lock + pending re-check rehte hain: aik decision doosri decision
        // se race kare to bhi locked row ki sachai nazar aani chahiye.
        return DB::transaction(function () use ($overtimeApproval, $validated) {
            $locked = OvertimeApproval::where('id', $overtimeApproval->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isPending()) {
                return back()->with('error', 'Only a pending overtime entry can be rejected — this entry was already decided.');
            }

            $old = $locked->toArray();
            // 'status' / decided_* mass-assignable nahi hain — LOCKED row par
            // seedha assignment.
            $locked->status = 'rejected';
            $locked->decision_note = $validated['decision_note'];
            $locked->decided_by = auth()->id();
            $locked->decided_at = now();
            $locked->save();

            AuditLog::record('overtime.rejected', $overtimeApproval, $old, $locked->fresh()->toArray());

            return back()->with('success', 'Overtime rejected — the hours do not count in payroll.');
        });
    }

    /**
     * Koi apni OT entry khud approve ya reject nahi karta — wahi self-decision
     * rule jo LeaveController::blockSelfDecision() mein hai.
     * Row ka employee_id actor ke resolved employee id se compare hota hai
     * (linked users.employee_id, warna email se match hone wali record).
     * 403 milta hai, bilkul cross-department decision ki tarah.
     * (Yeh approve() aur reject() dono ke shuru mein call hota hai.)
     */
    protected function blockSelfDecision(OvertimeApproval $overtimeApproval): void
    {
        $actorEmployeeId = $this->actorEmployeeId();
        if ($actorEmployeeId > 0 && $actorEmployeeId === (int) $overtimeApproval->employee_id) {
            abort(403, 'You cannot approve or reject your own overtime entry — ask another admin or HR to decide it.');
        }
    }

    /**
     * Kaun act kar raha hai — bilkul waisa hi resolve hota hai jaisa
     * LeaveController::actorEmployeeId() mein hai:
     * pehle linked users.employee_id (taaza DB read, hydrated model nahi),
     * warna woh employee record jis ki email login ki email se match kare.
     * Jis login ka na link ho na matching record, use 0 milta hai aur woh
     * kuch own nahi karta (fail closed).
     * (0 ka matlab hai "koi employee nahi" — is se koi list nahi khulti.)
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
     * Employee ka ASAL after-shift stay, $date par, minutes mein, punches se —
     * woh cap jis se store() claimed minutes ko check karta hai.
     * Us din ki aakhri 'out' punch (night shift ke din ki agli subah wali
     * pre-noon Out bhi usi din ki hai, wahi rule jo
     * ReportController::nightShiftDayKey() mein hai) minus shift ki end_time;
     * 0 jab employee waqt par ya jaldi chala gaya ho, ya kabhi check-out hi
     * na kiya ho.
     * Null deta hai jab stay verify hi nahi ho sakta (koi shift nahi, ya
     * shift par koi end_time nahi) — tab enforce karne ko koi honest cap
     * nahi hota aur store() entry seedha mana kar deta hai, cap invent
     * karne ke bajaye.
     *
     * Schedule (2026-12-05): an OFF day has no "after shift" —
     * the WHOLE day is Weekend Work, so the cap is the effective
     * minutes actually worked that day (WorkSchedule::
     * weekendWorkMinutes), not minutes after end_time. A Saturday
     * 09:00–17:00 shift is 480 minutes of OT, not 0.
     */
    protected function rawAfterShiftMinutes(Employee $employee, string $date): ?int
    {
        // Off day (Weekend Work): the cap is the whole day's
        // effective worked minutes — no shift end_time needed.
        if (\App\Services\WorkSchedule::isOffDay($employee, $date)) {
            return \App\Services\WorkSchedule::weekendWorkMinutes($employee, $date);
        }

        $shift = $employee->shift;
        if (! $shift || empty($shift->end_time)) {
            return null;
        }

        $day = Carbon::parse($date)->startOfDay();
        $windowEnd = $shift->is_night_shift
            ? $day->copy()->addDay()->setTime(12, 0, 0)
            : $day->copy()->endOfDay();

        $lastOut = AttendancePunch::where('employee_id', $employee->employee_id)
            ->where('punch_type', 'out')
            ->whereBetween('punch_time', [$day->copy()->startOfDay(), $windowEnd])
            ->orderByDesc('punch_time')
            ->first();
        if (! $lastOut) {
            return 0;
        }

        $endAt = $day->copy()->setTimeFromTimeString($shift->end_time);
        if ($shift->is_night_shift) {
            $endAt->addDay();
        }
        $outAt = Carbon::parse($lastOut->punch_time);

        return $outAt->gt($endAt) ? $endAt->diffInMinutes($outAt) : 0;
    }
}
