<?php
// Yeh file punch correction requests (missed-punch / regularisation flow) ko manage karti hai — employee chhoota hua punch claim karta hai; two-step approval hoti hai (pehle Department Head forward karta hai, phir HR/Admin final approval par punch banata hai); history kabhi edit nahi hoti.

namespace App\Http\Controllers;

use App\Models\AttendancePunch;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\PunchCorrectionRequest;
use App\Notifications\PunchCorrectionDecisionNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Punch Correction Requests — missed-punch flow.
 *
 * Jis employee ka fingerprint punch miss ho gaya ho, woh correction maangta
 * hai (date + claimed In aur/ya Out time + reason).
 * TWO-STEP approval (Regularisation Flow, 2026-12-04 — wahi flow jo leaves
 * ke liye chuna gaya tha): department head PEHLE approve kar ke request HR
 * ko forward karta hai (step 1, koi punch nahi banta); HR/Admin FINAL
 * approval dete hain (step 2), jo missing punch(es) BANATA hai. Admin/HR
 * fresh pending request ko seedha final-approve bhi kar sakte hain (bina head
 * wali department atakni nahi chahiye). Punches append-only rehte hain,
 * history kabhi edit ya delete nahi hoti. Dono steps par koi apni request
 * khud decide nahi karta (self-decision block, leaves wali rule), aur head
 * approver kabhi final approval bhi nahi de sakta. Har step audit-log mein
 * jata hai. Gate: 'manage-punch-corrections'.
 */
class PunchCorrectionRequestController extends Controller
{
    /**
     * Correction requests ki list dikhata hai — decider (admin/HR) sab dekhta
     * hai; baaki sirf apni. Department manager sirf apni department ki.
     * Status filter: pending (head ka wait), forwarded (head se HR ko gayi),
     * approved, rejected. Route: punch-corrections.index.
     */
    public function index(Request $request)
    {
        $user = auth()->user();
        // Decider (admin ya HR) har request dekhta hai taa ke corrections mil
        // jayein aur decide ho jayein; baaki sab sirf apni requests dekhte hain.
        $canDecide = Gate::allows('manage-punch-corrections');
        // Unlinked login users.employee_id (NULL) se kuch own nahi karta — lekin
        // request phir bhi us ki ho sakti hai: actorEmployee() employee record
        // ko login ki email se bhi resolve karta hai (LeaveController::
        // actorEmployeeId() wala fallback), is liye unlinked owner apni
        // corrections file karta hai aur list mein dekhta hai, khaali list
        // ke bajaye.
        $myEmployee = $this->actorEmployee();
        // ?status= bina validation ke use hota tha — ghalat value chhup kar sab
        // kuch filter kar deti thi. Sirf asal statuses filter karte hain; kuch
        // aur ho to ignore hota hai (koi filter nahi).
        // Two-step mein 'forwarded' chautha filter hai — pending requests jinhein
        // department head approve kar ke HR ko bhej chuka hai (status 'pending'
        // hi rehta hai, head decision head_decided_* mein hoti hai). Yahan
        // 'pending' ka matlab hai head ka wait abhi baaki hai; HR queue ke liye
        // 'forwarded' use karo.
        $status = $request->input('status');
        if ($status !== null && ! in_array($status, ['pending', 'forwarded', 'approved', 'rejected'], true)) {
            $status = null;
        }
        // Department Manager (2026-12-03): sirf apni department ki correction
        // requests dekhta/decide karta hai.
        $isDeptManager = $user->isDepartmentManager();
        $managedDepartmentId = $isDeptManager ? $user->managedDepartmentId() : null;

        $requests = PunchCorrectionRequest::with(['employee', 'decidedBy'])
            ->when(! $canDecide, function ($query) use ($myEmployee) {
                $query->where('employee_id', $myEmployee?->id ?? 0);
            })
            ->when($isDeptManager && $managedDepartmentId !== null, function ($query) use ($managedDepartmentId) {
                $query->whereHas('employee', fn ($q) => $q->where('department_id', $managedDepartmentId));
            })
            ->when($isDeptManager && $managedDepartmentId === null, fn ($query) => $query->whereRaw('1 = 0'))
            ->when($status === 'pending', fn ($query) => $query->where('status', 'pending')->whereNull('head_decided_at'))
            ->when($status === 'forwarded', fn ($query) => $query->where('status', 'pending')->whereNotNull('head_decided_at'))
            ->when($status === 'approved' || $status === 'rejected', function ($query) use ($status) {
                $query->where('status', $status);
            })
            ->orderByDesc('date')
            ->paginate(20)
            ->withQueryString();

        return view('punch-corrections.index', [
            'requests' => $requests,
            'status' => $status,
            'canDecide' => $canDecide,
            'noLinkedEmployee' => ! $canDecide && ! $myEmployee,
            // View ka own-request check bhi controller wali resolved id use kare,
            // warna unlinked decider ko apni request par bhi Approve/Reject
            // buttons nazar aate hain.
            'actorEmployeeId' => $this->actorEmployeeId(),
            // Two-step mein view head ke button par "Approve & Forward to HR"
            // likhta hai aur already-forwarded rows par head ke buttons chhupa
            // deta hai.
            'isDeptManager' => $isDeptManager,
        ]);
    }

    /**
     * Correction request ka form dikhata hai. Decider kisi bhi employee ke
     * liye file kar sakta hai; baaki sirf apne liye; department manager sirf
     * apni department ke employees ke liye.
     */
    public function create()
    {
        $user = auth()->user();
        // Decider kisi bhi employee ke liye correction file kar sakta hai (admin
        // jaisa); baaki sirf apne liye file karte hain.
        $canDecide = Gate::allows('manage-punch-corrections');

        return view('punch-corrections.create', [
            'canDecide' => $canDecide,
            'myEmployee' => $user->employee,
            // Department manager sirf apni department ke employees ke liye
            // corrections file karta hai.
            'employees' => $canDecide
                ? ($user->isDepartmentManager()
                    ? Employee::where('department_id', $user->managedDepartmentId() ?? 0)->orderBy('name')->get()
                    : Employee::orderBy('name')->get())
                : collect(),
        ]);
    }

    /**
     * Correction request save karta hai — employee active hona chahiye, kam se
     * kam aik claimed time zaroori hai, punch_type claimed times se match karni
     * chahiye, aur usi din/punch ki pending ya approved correction hote hue
     * dobara file nahi ho sakti. Transaction + employee row lock ke andar
     * duplicate check hota hai. Audit-log hota hai.
     */
    public function store(Request $request)
    {
        $user = auth()->user();
        $canDecide = Gate::allows('manage-punch-corrections');

        // Unlinked user ko friendly error validate() se PEHLE — warna validate()
        // khaali employee_id par pehle fail ho jata.
        // Ownership actorEmployeeId() se resolve hoti hai — linked id, warna
        // email se match hone wali employee record — is liye unlinked employee
        // bhi apni correction file kar sakta hai.
        $actorEmployeeId = $this->actorEmployeeId();
        if (! $canDecide && $actorEmployeeId <= 0) {
            return back()->withInput()->withErrors([
                'employee_id' => 'Your account is not linked to any employee yet — ask an admin to link it first.',
            ]);
        }

        $data = $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'date' => 'required|date|before_or_equal:today',
            'claimed_in' => 'nullable|date_format:H:i',
            'claimed_out' => 'nullable|date_format:H:i',
            // Konsa punch correct ho raha hai — 'in', 'out' ya 'both'. Na bheja
            // jaye to claimed times se derive hota hai (dono times => 'both').
            'punch_type' => 'nullable|in:in,out,both',
            'reason' => 'required|string|max:1000',
        ]);

        if (! $canDecide) {
            // Resolved id (linked ya email-matched), kabhi raw linked id akele nahi.
            $data['employee_id'] = $actorEmployeeId;
        }

        // Department Manager (2026-12-03): sirf apni department ke employee ke
        // liye correction file kar sakta hai.
        if ($user->isDepartmentManager()) {
            $target = Employee::find($data['employee_id']);
            if (! $target || (int) $target->department_id !== (int) ($user->managedDepartmentId() ?? 0)) {
                abort(403, 'You can only file corrections for your own department.');
            }
        }

        // Deactivated employee ke liye correction nahi hoti.
        $targetEmployee = Employee::find($data['employee_id']);
        if (! $targetEmployee || ! $targetEmployee->is_active) {
            return back()->withInput()->withErrors([
                'employee_id' => 'This employee is inactive — a correction cannot be requested for them.',
            ]);
        }

        if (empty($data['claimed_in']) && empty($data['claimed_out'])) {
            return back()->withInput()->withErrors([
                'claimed_in' => 'At least one claimed time is required — In time, Out time, or both.',
            ]);
        }

        // punch_type claimed times se derive karo jab form ne na bheja ho — dono
        // times => 'both', sirf In => 'in', sirf Out => 'out'. Jo punch_type
        // claimed times se contradict kare (masalan sirf claimed Out par 'in'),
        // woh mana hai: type wohi bataye jo asal mein claim ho raha hai.
        // Maujooda rows DB level par 'both' default karti hain (migration
        // 2026_12_04_000010).
        $derivedType = ! empty($data['claimed_in']) && ! empty($data['claimed_out'])
            ? 'both'
            : (! empty($data['claimed_in']) ? 'in' : 'out');
        if (! empty($data['punch_type']) && $data['punch_type'] !== $derivedType) {
            return back()->withInput()->withErrors([
                'punch_type' => 'The punch type does not match the claimed times — with only an In time claimed the type must be "in", with only an Out time "out", with both times "both".',
            ]);
        }
        // 'both' sirf tab honest hai jab dono times claim hon; aik time wala
        // claim hamesha apni hi type hoti hai, form ne jo bhi bheja ho.
        $data['punch_type'] = $derivedType;

        if (! empty($data['claimed_in']) && ! empty($data['claimed_out'])
            && $data['claimed_out'] <= $data['claimed_in']) {
            // Night-shift Out AGLI subah ki hoti hai, is liye Out <= In night
            // shifts ke liye normal hai (masalan In 22:00, Out 06:00) — purani
            // rule har night-shift correction reject kar deti thi. Sirf
            // day-shift employees par Out > In (usi date) lagta hai.
            $target = Employee::find($data['employee_id']);
            $isNightShift = (bool) ($target?->shift?->is_night_shift ?? false);
            if (! $isNightShift) {
                return back()->withInput()->withErrors([
                    'claimed_out' => 'Out time must be after In time.',
                ]);
            }
        }

        // SAFE RULE: dobara file karna BLOCK hai jab usi employee + date ki
        // PENDING request ho (jaise pehle) AUR jab APPROVED correction us date
        // ko cover kar chuki ho — doosri approved correction warna usi din ka
        // doosra in/out pair bana deti. Dobara file karna sirf tab allowed hai
        // jab pichli decided request REJECTED hui ho (employee theek kar ke
        // dobara file kar sakta hai). Partial unique index pehle design se
        // pending-only tha (migration 210000) aur approved block sirf app-level
        // tha — 2026-12-04 ki live testing ne dikhaya ke app check miss kar
        // sakta hai, is liye migration 2026_12_04_000002 index ko pending +
        // approved tak extend karti hai: DB ab dono branches ka backstop hai,
        // aur approve() pehle hi woh punch banana skip karta hai jis ka time +
        // type maujood hai.
        // Check + create pehle check-then-act the, bina lock aur APPROVED branch
        // ke liye bina DB backstop — APPROVED correction ke baad do aik saath
        // filings dono check pass kar ke dono pending request bana leti thin.
        // Check ab transaction ke andar employee row par lock ke peeche chalta
        // hai (LeaveController::store() wala pattern), is liye doosri filing
        // wait karti hai, phir pehli wali dekh kar mana ho jati hai. Rule wahi
        // hai: dobara file sirf REJECTION ke baad, APPROVAL ke baad (aur PENDING
        // rehte hue) block. Mana hui re-file ValidationException deti hai, jise
        // Laravel wahi back-with-errors redirect bana deta hai.
        try {
            $correction = DB::transaction(function () use ($data) {
                Employee::where('id', $data['employee_id'])->lockForUpdate()->first();

                // Purana where('date', $data['date']) raw request string ko stored
                // value se compare karta tha — aur stored value DATETIME-shaped
                // thi ('2026-12-03 00:00:00'): purana 'date' cast Carbon ko
                // 'Y-m-d H:i:s' bandhta tha aur SQLite ki DATE column sirf TEXT
                // hai, is liye APPROVED correction is check se slip ho jati thi
                // (re-file mana hone ke bajaye ban gayi) aur test ki count query
                // ko 0 rows mili thin. Model ab plain 'Y-m-d' string store karta
                // hai (date mutator), is liye Y-m-d string ke saath plain where()
                // dobara exact hai — aur index-friendly rehta hai (whereDate()
                // date("date") = ? bana kar index skip kar deta). Asal date
                // (Y-m-d mein parse kar ke) aur int employee id se compare karo,
                // taa ke check har shape par qaim rahe. DB backstop (partial
                // unique index, migration 2026_12_04_000002) approved rows ko ab
                // bhi cover karta hai — agar yeh check phir kabhi miss kare to
                // insert khud 23xxx code se fail hoga aur neeche wala catch use
                // 500 ke bajaye wahi 'date' error bana dega.
                // Dedup punch_type ke hisaab se hai — aik hi din ki In-only aur
                // Out-only correction alag corrections hain aur dono reh sakti
                // hain — LEKIN 'both' correction din ke DONO punches cover karti
                // hai, is liye woh har type se overlap karti hai: APPROVED (ya
                // pending) 'both' single-type re-file ko us date ke liye rokti
                // hai, aur nayi 'both' kisi bhi live single-type row se block
                // hoti hai. Purana code punch_type = nayi type filter karta tha,
                // is liye 'both' row kabhi 'in'/'out' re-file se match nahi hoti
                // thi aur duplicate slip ho jata tha (DB partial unique bhi per
                // punch_type hai, is liye us ne bhi nahi pakda).
                $existing = PunchCorrectionRequest::live()
                    ->where('employee_id', (int) $data['employee_id'])
                    ->where('date', Carbon::parse($data['date'])->toDateString())
                    ->orderByDesc('id')
                    ->get()
                    ->first(fn ($row) => $row->punch_type === 'both'
                        || $data['punch_type'] === 'both'
                        || $row->punch_type === $data['punch_type']);
                if ($existing) {
                    throw ValidationException::withMessages([
                        'date' => $existing->status === 'approved'
                            ? "This employee already has an APPROVED correction for this date ({$existing->punch_type}) — it covers the {$data['punch_type']} punch, so a second correction for the same day and punch is not allowed."
                            : "This employee already has a pending correction request for this date ({$existing->punch_type}) — it covers the {$data['punch_type']} punch.",
                    ]);
                }

                // 'status' mass-assignable NAHI hai (PunchCorrectionRequest::
                // $fillable) — create() use chhup kar drop kar deta hai, is liye
                // create() ke baad seedha set karo, column default par bharosa
                // kar ke nahi (wahi silent drop jis se approve()/reject() kabhi
                // decision persist nahi karte the).
                $correction = PunchCorrectionRequest::create($data);
                $correction->status = 'pending';
                $correction->save();

                return $correction;
            });
        } catch (\Illuminate\Database\QueryException $e) {
            // Partial unique index (migration 210000) pending race ka backstop
            // hai; yahan violation pakdi jati hai aur 500 ke bajaye wahi
            // friendly duplicate error dikhaya jata hai.
            // Purana message hamesha "pending" kehta tha — migration
            // 2026_12_04_000002 ke baad index APPROVED rows ko bhi cover karta
            // hai, is liye violation kisi bhi branch se aa sakti hai. Dono ka
            // naam lo, jaise oopar wala app-level check karta hai.
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withInput()->withErrors([
                    'date' => 'This employee already has a pending or approved correction request for this date and punch type.',
                ]);
            }
            throw $e;
        }

        AuditLog::record('punch-correction.created', $correction, null, $correction->toArray());

        return redirect()->route('punch-corrections.index')
            ->with('success', 'Correction request submitted — an admin or HR will review it.');
    }

    /**
     * Approve — TWO-STEP (Regularisation Flow, 2026-12-04).
     *
     * Department manager ki approval sirf STEP 1 hai: woh request HR ko
     * forward karta hai aur KUCH nahi banata. Admin/HR FINAL approval dete
     * hain (step 2), jo claimed punches banata hai. Admin/HR fresh pending
     * request ko seedha final-approve bhi kar sakte hain (bina head wali
     * department atakni nahi chahiye). Self-decision aur department scope
     * yahan aik dafa check hote hain, DONO steps ke liye — step methods sirf
     * apna kaam karte hain.
     */
    public function approve(Request $request, PunchCorrectionRequest $punchCorrection)
    {
        // HR bhi corrections decide karta hai — pehle manage-employees
        // (sirf admin) tha, is liye HR kabhi approve nahi kar sakta tha.
        Gate::authorize('manage-punch-corrections');
        $this->blockSelfDecision($punchCorrection);
        // Department scope: doosri department ki request par 403 milta hai.
        $this->authorizeDepartmentScope($punchCorrection);

        $data = $request->validate([
            'decision_note' => 'nullable|string|max:1000',
        ]);

        // Department manager ka effective role bilkul 'department_manager' hai
        // (User::effectiveRole), is liye admin ya HR login kabhi head step
        // mein nahi ja sakta.
        if (auth()->user()->isDepartmentManager()) {
            return $this->headApprove($punchCorrection, $data['decision_note'] ?? null);
        }

        return $this->finalApprove($punchCorrection, $data);
    }

    /**
     * STEP 1 — department head approval (Regularisation Flow).
     *
     * Head decision head_decided_* mein record hoti hai aur request HR ko
     * forward ho jati hai. Status JAAN BOOJH kar 'pending' rehta hai: row
     * abhi bhi live request hai (duplicate rule + partial unique index use
     * cover karte rehte hain), status enum ko chauthi value nahi chahiye
     * (SQLite/PG-safe, koi enum alter nahi), aur HR/Admin ki final approval
     * tak KOI punch nahi banta. Doosri head approval mana hai — request
     * pehle hi HR ke paas hai.
     */
    protected function headApprove(PunchCorrectionRequest $punchCorrection, ?string $note)
    {
        $employee = $punchCorrection->employee;
        if (! $employee || ! $employee->is_active) {
            return back()->withErrors(['correction' => 'This employee is inactive — the correction cannot be approved.']);
        }
        if (Carbon::parse($punchCorrection->date)->isFuture()) {
            return back()->withErrors(['correction' => 'This correction is dated in the future — it cannot be approved.']);
        }

        return DB::transaction(function () use ($punchCorrection, $note) {
            $locked = PunchCorrectionRequest::where('id', $punchCorrection->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['correction' => 'Only a pending request can be approved.']);
            }
            if ($locked->head_decided_at !== null) {
                throw ValidationException::withMessages(['correction' => 'This request was already approved by the department head and forwarded to HR — final approval is with HR/Admin now.']);
            }
            if (Carbon::parse($locked->date)->isFuture()) {
                throw ValidationException::withMessages(['correction' => 'This correction is dated in the future — it cannot be approved.']);
            }
            // Employee ki active state LOCKED row par dobara check karo — head
            // step se race karti deactivation use mana kare, sirf
            // transaction se pehle wala check nahi.
            $lockedEmployee = Employee::where('id', $locked->employee_id)->lockForUpdate()->first();
            if (! $lockedEmployee || ! $lockedEmployee->is_active) {
                throw ValidationException::withMessages(['correction' => 'This employee is inactive — the correction cannot be approved.']);
            }

            $old = $locked->toArray();
            // head_* mass-assignable nahi hain (status/decided_* wali rule) —
            // sirf explicit assignment, update() kabhi nahi.
            $locked->head_decided_by = auth()->id();
            $locked->head_decided_at = now();
            $locked->head_decision_note = $note;
            $locked->save();

            AuditLog::record('punch-correction.head_approved', $punchCorrection, $old, $locked->fresh()->toArray());
            $this->notifyCorrectionOwner($punchCorrection, 'head_approved');

            return redirect()->route('punch-corrections.index')
                ->with('success', 'Approved — forwarded to HR for final approval. No punch was created yet.');
        });
    }

    /**
     * STEP 2 — FINAL approval, Admin/HR se (Regularisation Flow).
     * Claimed punch(es) banata hai jo abhi tak maujood nahi hain. Yeh purana
     * approve() body hai, sirf head-approver check ke saath: jis ne head ke
     * tor par approve kiya ho, woh final approval kabhi nahi de sakta — aik
     * shakhs request ko dono steps se nahi guzaar sakta.
     */
    protected function finalApprove(PunchCorrectionRequest $punchCorrection, array $data)
    {
        // $data (decision_note) approve() mein pehle hi validate ho chuka hai,
        // yahan dispatch se pehle.
        $employee = $punchCorrection->employee;
        // Deactivated employee ki correction kabhi approve nahi hoti, aur future
        // date wali correction bhi nahi (store() filing ke waqt date validate
        // karta hai, lekin record tab se badal gaya ho to bhi mana hona chahiye).
        if (! $employee || ! $employee->is_active) {
            return back()->withErrors(['correction' => 'This employee is inactive — the correction cannot be approved.']);
        }
        if (Carbon::parse($punchCorrection->date)->isFuture()) {
            return back()->withErrors(['correction' => 'This correction is dated in the future — it cannot be approved.']);
        }
        // Punch creation + request decision transactional nahi the — aadhe mein
        // fail ho jaye to punches ban jate lekin request pending rehti (ya ulta).
        // Dono ab aik saath land karte hain.
        // Night shift par In ke barabar ya us se pehle wali Out AGLI subah ki
        // hoti hai, is liye Out punch +1 din ki date par banta hai.
        $isNightShift = (bool) ($employee->shift?->is_night_shift ?? false);
        $nightOutNextDay = $isNightShift
            && ! empty($punchCorrection->claimed_in) && ! empty($punchCorrection->claimed_out)
            && $punchCorrection->claimed_out <= $punchCorrection->claimed_in;

        // Neeche wala punch create check-then-act tha, bina 23xxx catch — do
        // approvers do alag corrections approve karte hue wahi employee/time/type
        // claim karein, ya exists() check aur insert ke beech manual punch aa
        // jaye, to punches_dedup_unique index raw 500 deta tha (poori transaction
        // rollback ho jati thi, safe, lekin user ko 500 dikhta tha aur correction
        // bina wajah pending rehti thi). AttendancePunchController::store() wala
        // catch ab transaction ko wrap karta hai.
        try {
            return DB::transaction(function () use ($punchCorrection, $employee, $nightOutNextDay, $data) {
        // Pending check transaction ke ANDAR honi chahiye, row lock ke peeche —
        // warna aik hi second mein do approvers pre-check pass kar ke do dafa
        // decide (aur notify) kar lete hain. LeaveController::approve() wala pattern.
        $locked = PunchCorrectionRequest::where('id', $punchCorrection->id)->lockForUpdate()->firstOrFail();
        if ($locked->status !== 'pending') {
            throw \Illuminate\Validation\ValidationException::withMessages(['correction' => 'Only a pending request can be approved.']);
        }
        // Two-step: head approver kabhi final approval bhi nahi de sakta — aik
        // shakhs request ko dono steps se nahi guzaar sakta.
        // (Aaj roles se yeh mumkin hi nahi hai — department manager ka effective
        // role kabhi admin/HR nahi hota — lekin rule phir bhi enforce hai, taa
        // ke future mein role badalne se dono steps aik mein na mil jayein.)
        if ($locked->head_decided_by !== null && (int) $locked->head_decided_by === (int) auth()->id()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['correction' => 'You already approved this request as department head — final approval must come from another HR approver or admin.']);
        }
        // Oopar wale is_active / future-date checks transaction se pehle unlocked
        // model par chalte hain — decision se race karti deactivation phir bhi
        // punches bana deti thi. Dono ko employee-row lock ke neeche, transaction
        // ke andar dobara check karo. Future-date re-check LOCKED row ki date
        // ($locked->date) parhe, stale route-bound model ki date par nahi — warna
        // binding aur lock ke beech concurrent edit exclude nahi hoti.
        $lockedEmployee = Employee::where('id', $punchCorrection->employee_id)->lockForUpdate()->first();
        if (! $lockedEmployee || ! $lockedEmployee->is_active) {
            throw \Illuminate\Validation\ValidationException::withMessages(['correction' => 'This employee is inactive — the correction cannot be approved.']);
        }
        if (Carbon::parse($locked->date)->isFuture()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['correction' => 'This correction is dated in the future — it cannot be approved.']);
        }
        $created = [];
        foreach (['in' => $punchCorrection->claimed_in, 'out' => $punchCorrection->claimed_out] as $type => $time) {
            if (empty($time)) {
                continue;
            }
            $punchDate = $punchCorrection->date->toDateString();
            if ($type === 'out' && $nightOutNextDay) {
                $punchDate = Carbon::parse($punchDate)->addDay()->toDateString();
            }
            // claimed_in / claimed_out ab datetime:H:i casts hain (Carbon), raw
            // strings nahi — unhein format karo, object ko kabhi concatenate na
            // karo (warna unparseable 'YYYY-MM-DD YYYY-MM-DD HH:MM:SS' string
            // ban jati hai).
            $timeValue = $time instanceof \DateTimeInterface ? $time->format('H:i') : (string) $time;
            $punchTime = Carbon::parse($punchDate . ' ' . $timeValue)->format('Y-m-d H:i:s');
            // Usi time + type ka duplicate punch kabhi na banao.
            if (AttendancePunch::where('employee_id', $employee->employee_id)
                ->where('punch_time', $punchTime)
                ->where('punch_type', $type)
                ->exists()) {
                continue;
            }
            $punch = AttendancePunch::create([
                'employee_id' => $employee->employee_id,
                'punch_time' => $punchTime,
                'punch_type' => $type,
                // Source enum mein ab asal 'correction' value hai (migration
                // 210100) — correction punch 'correction' save hota hai, kabhi
                // 'mobile' nahi aur kabhi biometric punch samajh kar nahi.
                'source' => 'correction',
                'device_serial' => null,
                'note' => 'Punch correction #' . $punchCorrection->id . ' approved by ' . auth()->user()->name,
            ]);
            // Correction se bana punch ki koi device verification hoti hi nahi —
            // use 'not_applicable' seedha mark karo, NULL kabhi nahi (NULL ka
            // matlab "unknown" hota hai aur verification label '—' par gir jata
            // hai). verification_* mass-assignable nahi hain, is liye yeh
            // create() ke baad explicit assignment hai, create() array ke andar
            // kabhi nahi.
            $punch->verification_factors = null;
            $punch->verification_status = 'not_applicable';
            $punch->save();
            AuditLog::record('punch.created', $punch, null, $punch->toArray());
            $created[] = $type . ' ' . $punchTime;
        }

        $old = $locked->toArray();
        // 'status' / decided_* mass-assignable NAHI hain — purana
        // $punchCorrection->update([...]) har decision field chhup kar drop kar
        // deta tha (Eloquent fill() non-fillable keys bina error ke discard kar
        // deta hai), is liye row hamesha 'pending' rehti thi jab ke UI "approved"
        // dikhata tha aur punches ban chuke hote the. LOCKED row par explicit
        // assignment, bilkul LeaveController::approve() ki tarah — yahan
        // update() kabhi nahi.
        $locked->status = 'approved';
        $locked->decided_by = auth()->id();
        $locked->decided_at = now();
        $locked->decision_note = $data['decision_note'] ?? null;
        $locked->save();

        AuditLog::record('punch-correction.approved', $punchCorrection, $old, $punchCorrection->fresh()->toArray());
            // Request ke owner ko decision ki notification milti hai (leave
            // decisions wala pattern) — pehle approvals bina notification ke
            // aa jati thin.
        $this->notifyCorrectionOwner($punchCorrection, 'approved');

        return redirect()->route('punch-corrections.index')
            ->with('success', 'Correction request approved.' . ($created ? ' Created punch(es): ' . implode(', ', $created) . '.' : ' (Claimed punches already existed — nothing new created.)'));
        });
        } catch (\Illuminate\Database\QueryException $e) {
            // Concurrent approval / manual punch exists() check ke baad bhi
            // punches_dedup_unique trip kar sakta hai — raw 500 ke bajaye friendly
            // "already exists" error dikhao. Koi aur DB error phir bhi throw hota hai.
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withErrors(['correction' => 'A punch for this employee at the claimed time was just created by another approval or a manual punch — please reload the list and check. The correction is still pending.']);
            }
            throw $e;
        }
    }

    /** Reject: decision note lazmi hai, taa ke employee ko pata ho kyun. */
    public function reject(Request $request, PunchCorrectionRequest $punchCorrection)
    {
        // HR bhi corrections decide karta hai (dekhein approve()).
        Gate::authorize('manage-punch-corrections');
        $this->blockSelfDecision($punchCorrection);
        // Department scope: doosri department ki request par 403 milta hai.
        $this->authorizeDepartmentScope($punchCorrection);

        $data = $request->validate([
            'decision_note' => 'required|string|max:1000',
        ]);

        // Department Head woh request reject nahi kar sakta jo woh pehle
        // head-approve kar ke HR ko forward kar chuka hai — us ka decision
        // step 1 par ho chuka hai. Ab sirf HR/admin forwarded request reject
        // kar sakte hain (head_approved leaves wali LeaveController::reject()
        // ki rule).
        if ($punchCorrection->head_decided_at !== null && auth()->user()->isDepartmentManager()) {
            return back()->withErrors(['correction' => 'This request was already approved by the department head and forwarded to HR — only HR can reject it now (final decision).']);
        }

        // Pending check AUR decision AIK transaction mein honi chahiye, row lock
        // ke peeche, taa ke do deciders aik hi request ko do dafa decide na
        // kar sakein (approve() wali race).
        return DB::transaction(function () use ($punchCorrection, $data) {
            $locked = PunchCorrectionRequest::where('id', $punchCorrection->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                throw \Illuminate\Validation\ValidationException::withMessages(['correction' => 'Only a pending request can be rejected.']);
            }
            // head_decided_at guard, LOCKED row par dobara check — head approver
            // khud apni forwarded request kabhi reject nahi kar sakta, chahe
            // head step ke baad us ka role badal gaya ho.
            if ($locked->head_decided_by !== null && (int) $locked->head_decided_by === (int) auth()->id()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['correction' => 'You already approved this request as department head — final rejection must come from another HR approver or admin.']);
            }

            $old = $punchCorrection->toArray();
            // Wahi silent-drop trap jo approve() mein hai — 'status' / decided_*
            // mass-assignable nahi hain, is liye update() rejection ko discard kar
            // deta tha aur row 'pending' rehti thi (aur rejected correction kabhi
            // dobara file nahi ho sakti thi). LOCKED row par explicit assignment,
            // LeaveController::reject() ki tarah.
            $locked->status = 'rejected';
            $locked->decided_by = auth()->id();
            $locked->decided_at = now();
            $locked->decision_note = $data['decision_note'];
            $locked->save();

            AuditLog::record('punch-correction.rejected', $punchCorrection, $old, $punchCorrection->fresh()->toArray());
            // Request ke owner ko notify karo (dekhein approve()).
            $this->notifyCorrectionOwner($punchCorrection, 'rejected');

            return redirect()->route('punch-corrections.index')
                ->with('success', 'Correction request rejected.');
        });
    }

    /**
     * Correction decisions (approve / reject) ke liye department scope:
     * doosri department ki request decide karne wale department manager ko
     * 403 milta hai. Admin aur global HR unscoped hain.
     */
    protected function authorizeDepartmentScope(PunchCorrectionRequest $punchCorrection): void
    {
        $user = auth()->user();
        if (! $user->isDepartmentManager()) {
            return;
        }

        $managed = $user->managedDepartmentId();
        if ($managed === null || (int) ($punchCorrection->employee?->department_id ?? 0) !== $managed) {
            abort(403, 'You can only decide correction requests of your own department.');
        }
    }

    /**
     * Correction decision ki in-app notification (LeaveController::
     * notifyLeaveOwner() wala pattern). Request ke owner ke login account ko
     * notify karta hai jab woh linked ho. Best-effort hai: notification fail
     * ho jaye to bhi decision rollback nahi hota.
     */
    protected function notifyCorrectionOwner(PunchCorrectionRequest $punchCorrection, string $action): void
    {
        try {
            $owner = \App\Models\User::where('employee_id', $punchCorrection->employee_id)->first();
            if ($owner) {
                $owner->notify(new PunchCorrectionDecisionNotification($punchCorrection->fresh(), $action));
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Punch correction decision notification failed: '.$e->getMessage());
        }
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
     * Koi apni correction request khud approve ya reject nahi karta — wahi
     * self-decision rule jo LeaveController mein hai. Self-decision 403 hai,
     * bilkul cross-department decision ki tarah (authorizeDepartmentScope) —
     * purana redirect-with-error inconsistent tha. Request ka koi edit path
     * nahi hai (koi update route nahi), is liye employee_id filing ke baad
     * dobara nahi likha ja sakta; current-employee check hi poora lock hai,
     * us decider sameet jis ne apne liye request file ki ho.
     */
    protected function blockSelfDecision(PunchCorrectionRequest $punchCorrection): void
    {
        // Ownership actorEmployeeId() se aati hai — resolved id, unlinked login
        // ke liye email fallback sameet. Unlinked decider jis ki email applicant
        // ki employee record se match kare, woh phir bhi applicant hai, aur
        // apni correction khud decide nahi kar sakta.
        $actorEmployeeId = $this->actorEmployeeId();
        if ($actorEmployeeId > 0 && $actorEmployeeId === (int) $punchCorrection->employee_id) {
            abort(403, 'You cannot approve or reject your own correction request — ask another admin or HR to decide it.');
        }
    }
}
