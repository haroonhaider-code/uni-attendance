<?php
// Yeh file shift change requests ko manage karti hai — employee aik shift se doosri shift par jaane ki request karta hai; two-step approval hoti hai (pehle Department Head, phir HR/Admin final), aur shift sirf final approval par lagti hai.

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\ShiftChangeRequest;
use App\Models\User;
use App\Notifications\ShiftChangeDecisionNotification;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Shift Change Requests (Haroon, 2026-12-04).
 *
 * Employee apni current shift se doosri shift par jaane ki request karta hai,
 * aik effective date se. Two-step approval — wahi flow jo leave ke liye chuna
 * gaya tha:
 *   pending -> head_approved (Department Head, sirf apni department)
 *   -> approved (HR/Admin, FINAL — sirf yeh step employee ki shift badalta hai).
 * HR/Admin 'pending' request ko seedha approve bhi kar sakte hain — woh final
 * authority hain, is liye request Head ka wait nahi karti jab HR khud decide
 * kar raha ho. Department Head kabhi final approval nahi de sakta. Rejection
 * dono steps par final hai. Koi apni request khud decide nahi karta
 * (self-decision block, leaves aur corrections wali rule). Har step audit-log
 * mein jata hai.
 *
 * Shift lagana: final approval par shift foran lag jati hai jab effective date
 * aa chuki ho (aaj ya guzri hui); future date ho to request approved aur
 * unapplied rehti hai, aur daily `shift-changes:apply-due` command use us
 * date par lagata hai (applied_at batata hai kab lagi).
 * Approved requests hi shift history hain — from -> to, effective date aur
 * dono deciders hamesha rehte hain, aur employee ki shift_id sirf final-approval
 * transaction (ya apply-due command) ke andar badalti hai, audit entry ke saath
 * (old -> new). Kuch chhup kar overwrite nahi hota.
 */
class ShiftChangeRequestController extends Controller
{
    /**
     * Shift change requests ki list dikhata hai — decider (admin/HR/Head) woh
     * requests dekhta hai jo woh decide kar sakta hai; baaki sab sirf apni.
     * Department manager sirf apni department ki dekhta hai.
     * Route: shift-changes.index.
     */
    public function index(Request $request)
    {
        $user = auth()->user();
        // Decider (admin, HR ya Department Head) woh requests dekhta hai jo woh
        // decide kar sakta hai; baaki sab sirf apni requests dekhte hain.
        $canDecide = Gate::allows('manage-shift-changes');
        $myEmployee = $this->actorEmployee();
        // Sirf chaar asal statuses filter karte hain; kuch aur ho to ignore hota
        // hai (koi filter nahi) — leaves / corrections wali rule.
        $status = $request->input('status');
        if ($status !== null && ! in_array($status, ['pending', 'head_approved', 'approved', 'rejected'], true)) {
            $status = null;
        }
        // Department Manager: sirf apni department ki requests dekhta/decide
        // karta hai.
        $isDeptManager = $user->isDepartmentManager();
        $managedDepartmentId = $isDeptManager ? $user->managedDepartmentId() : null;

        $requests = ShiftChangeRequest::with(['employee', 'fromShift', 'toShift', 'decidedBy', 'headDecidedBy'])
            ->when(! $canDecide, function ($query) use ($myEmployee) {
                $query->where('employee_id', $myEmployee?->id ?? 0);
            })
            ->when($isDeptManager && $managedDepartmentId !== null, function ($query) use ($managedDepartmentId) {
                $query->whereHas('employee', fn ($q) => $q->where('department_id', $managedDepartmentId));
            })
            ->when($isDeptManager && $managedDepartmentId === null, fn ($query) => $query->whereRaw('1 = 0'))
            ->when($status, function ($query) use ($status) {
                $query->where('status', $status);
            })
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('shift-changes.index', [
            'requests' => $requests,
            'status' => $status,
            'canDecide' => $canDecide,
            'noLinkedEmployee' => ! $canDecide && ! $myEmployee,
            // View ka own-request check bhi controller wali resolved id use kare,
            // warna unlinked decider ko apni request par bhi Approve/Reject
            // buttons nazar aate hain (corrections wali fix).
            'actorEmployeeId' => $this->actorEmployeeId(),
        ]);
    }

    /**
     * Shift change request ka form dikhata hai. Decider kisi bhi employee ke
     * liye file kar sakta hai; baaki sirf apne liye; department manager sirf
     * apni department ke employees ke liye.
     */
    public function create()
    {
        $user = auth()->user();
        // Decider kisi bhi employee ke liye shift change file kar sakta hai
        // (jaise admin/HR leave ya correction file karte hain); baaki sirf
        // apne liye file karte hain.
        $canDecide = Gate::allows('manage-shift-changes');

        return view('shift-changes.create', [
            'canDecide' => $canDecide,
            'myEmployee' => $user->employee,
            // Department manager sirf apni department ke employees ke liye
            // file karta hai.
            'employees' => $canDecide
                ? ($user->isDepartmentManager()
                    ? Employee::where('department_id', $user->managedDepartmentId() ?? 0)->orderBy('name')->get()
                    : Employee::orderBy('name')->get())
                : collect(),
            'shifts' => Shift::orderBy('name')->get(),
        ]);
    }

    /**
     * Shift change request save karta hai — employee active hona chahiye,
     * target shift current shift se alag honi chahiye, aur aik employee ki
     * doosri live request nahi ho sakti. Transaction + employee row lock ke
     * andar duplicate check hota hai. Audit-log hota hai.
     */
    public function store(Request $request)
    {
        $user = auth()->user();
        $canDecide = Gate::allows('manage-shift-changes');

        // Unlinked user ko friendly error validate() se PEHLE — warna validate()
        // khaali employee_id par pehle fail ho jata.
        $actorEmployeeId = $this->actorEmployeeId();
        if (! $canDecide && $actorEmployeeId <= 0) {
            return back()->withInput()->withErrors([
                'employee_id' => 'Your account is not linked to any employee yet — ask an admin to link it first.',
            ]);
        }

        $data = $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'to_shift_id' => 'required|integer|exists:shifts,id',
            'effective_from' => 'required|date|after_or_equal:today',
            'reason' => 'required|string|max:1000',
        ]);

        if (! $canDecide) {
            $data['employee_id'] = $actorEmployeeId;
        }

        // Department Manager: sirf apni department ke employee ke liye file
        // kar sakta hai.
        if ($user->isDepartmentManager()) {
            $target = Employee::find($data['employee_id']);
            if (! $target || (int) $target->department_id !== (int) ($user->managedDepartmentId() ?? 0)) {
                abort(403, 'You can only file shift changes for your own department.');
            }
        }

        $targetEmployee = Employee::find($data['employee_id']);
        if (! $targetEmployee || ! $targetEmployee->is_active) {
            return back()->withInput()->withErrors([
                'employee_id' => 'This employee is inactive — a shift change cannot be requested for them.',
            ]);
        }

        // Requested shift, employee ki CURRENT shift se alag honi chahiye —
        // jis shift par woh pehle se hai, us ki request be-maani hai.
        if ((int) $targetEmployee->shift_id === (int) $data['to_shift_id']) {
            return back()->withInput()->withErrors([
                'to_shift_id' => 'This employee is already on the selected shift — choose a different shift.',
            ]);
        }

        $data['from_shift_id'] = $targetEmployee->shift_id;

        // Duplicate rule: aik employee ki doosri LIVE request nahi ho sakti.
        // Shift change open-ended hoti hai (koi end date nahi), is liye koi bhi
        // do in-flight (pending / head_approved) requests asar mein overlap
        // karti hain — doosri, pehli se larh padti ke konsi shift lagay. APPROVED
        // request sirf USI effective date ko rokti hai (baad ki change jaiz hai —
        // masalan December ki change, phir February ki). REJECTION ke baad dobara
        // file kar sakte hain. Check transaction ke andar employee row par lock
        // ke peeche chalta hai: do aik saath filings dono check pass kar ke dono
        // request bana leti hain warna. Partial unique index (migration
        // 2026_12_04_000008) same-effective-date case ka DB backstop hai.
        try {
            $change = DB::transaction(function () use ($data) {
                Employee::where('id', $data['employee_id'])->lockForUpdate()->first();

                $inFlight = ShiftChangeRequest::where('employee_id', (int) $data['employee_id'])
                    ->whereIn('status', ['pending', 'head_approved'])
                    ->orderByDesc('id')
                    ->first();
                if ($inFlight) {
                    throw ValidationException::withMessages([
                        'effective_from' => 'This employee already has a ' . ($inFlight->status === 'head_approved' ? 'head-approved (awaiting HR)' : 'pending') . ' shift change request — wait for it to be decided first.',
                    ]);
                }

                $sameDateApproved = ShiftChangeRequest::where('employee_id', (int) $data['employee_id'])
                    ->where('status', 'approved')
                    ->where('effective_from', Carbon::parse($data['effective_from'])->toDateString())
                    ->first();
                if ($sameDateApproved) {
                    throw ValidationException::withMessages([
                        'effective_from' => 'This employee already has an APPROVED shift change effective on this date — choose a different effective date.',
                    ]);
                }

                // 'status' mass-assignable NAHI hai — create() ke baad seedha
                // set karo (leaves aur corrections wala silent-drop trap).
                $change = ShiftChangeRequest::create($data);
                $change->status = 'pending';
                $change->save();

                return $change;
            });
        } catch (QueryException $e) {
            // Partial unique index hi same-effective-date race ka backstop hai —
            // 500 ke bajaye friendly duplicate error dikhao.
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withInput()->withErrors([
                    'effective_from' => 'This employee already has a live shift change request for this effective date.',
                ]);
            }
            throw $e;
        }

        AuditLog::record('shift-change.created', $change, null, $change->toArray());

        return redirect()->route('shift-changes.index')
            ->with('success', 'Shift change request submitted — your department head reviews it first, then HR gives the final approval.');
    }

    /**
     * Approve — TWO steps, aik hi action mein:
     * - Department Head 'pending' request par: sirf pehla step, status
     *   'head_approved' ho jati hai. Shift NAHI badalti.
     * - HR / Admin 'pending' request par: seedha final approval (woh final
     *   authority hain — request Head ka wait nahi karti jab HR decide kar
     *   raha ho).
     * - HR / Admin 'head_approved' request par: final approval.
     * - Department Head 'head_approved' request par: mana hai — Head ka step
     *   ho chuka, aage HR decide karega.
     * Sirf FINAL approval employee ki shift badalti hai (aur sirf tab jab
     * effective date aa chuki ho — warna daily apply-due command us date
     * par lagata hai).
     */
    public function approve(Request $request, ShiftChangeRequest $shiftChange)
    {
        Gate::authorize('manage-shift-changes');
        $this->blockSelfDecision($shiftChange);
        // Department scope: doosri department ki request par 403 milta hai.
        $this->authorizeDepartmentScope($shiftChange);

        $data = $request->validate([
            'decision_note' => 'nullable|string|max:1000',
        ]);

        $user = auth()->user();
        $isHead = $user->isDepartmentManager();

        // Department Head sirf PEHLA step le sakta hai, aur sirf 'pending' se.
        // HR/Admin final step 'pending' ya 'head_approved' dono se le sakte hain.
        if ($isHead) {
            if ($shiftChange->status !== 'pending') {
                return back()->withErrors(['shift-change' => 'This request was already approved by the department head — HR gives the final approval now.']);
            }
        } elseif (! in_array($shiftChange->status, ['pending', 'head_approved'], true)) {
            return back()->withErrors(['shift-change' => 'Only a pending or head-approved request can be approved.']);
        }

        // Head approver kabhi final approval bhi nahi de sakta — aik shakhs
        // request ko dono steps se nahi guzaar sakta (leaves aur corrections
        // wali rule). Aaj roles se yeh mumkin hi nahi hai (department manager
        // ka effective role kabhi admin/HR nahi hota), lekin phir bhi enforce
        // hai taa ke future mein role badalne se dono steps aik mein na mil
        // jayein. Locked row par transaction ke andar dobara check hota hai.
        if (! $isHead && $shiftChange->head_decided_by !== null
            && (int) $shiftChange->head_decided_by === (int) auth()->id()) {
            return back()->withErrors(['shift-change' => 'You already approved this request as department head — final approval must come from another HR approver or admin.']);
        }

        // Request live rehte hue target shift delete ho jaye to to_shift_id NULL
        // ho jata hai — use kabhi 0 na banao, employee ki shift kabhi 0 na karo,
        // kabhi applied mark na karo. Final approval mana karo; request approved
        // aur unapplied rehti hai (applyShift() bhi use mana karta hai, audit
        // entry ke saath) jab tak koi human live shift par nayi request na
        // file kare.
        if ($shiftChange->to_shift_id === null || (int) $shiftChange->to_shift_id <= 0) {
            return back()->withErrors(['shift-change' => 'The target shift for this request was deleted — the change cannot be applied. Ask the employee to file a new request against a live shift.']);
        }

        $employee = $shiftChange->employee;
        if (! $employee || ! $employee->is_active) {
            return back()->withErrors(['shift-change' => 'This employee is inactive — the shift change cannot be approved.']);
        }

        try {
            return DB::transaction(function () use ($shiftChange, $employee, $data, $isHead) {
                // Status check transaction ke ANDAR honi chahiye, row lock ke
                // peeche — warna aik hi second mein do approvers pre-check pass
                // kar ke do dafa decide kar lete hain (LeaveController::approve()
                // wali race).
                $locked = ShiftChangeRequest::where('id', $shiftChange->id)->lockForUpdate()->firstOrFail();

                if ($isHead) {
                    if ($locked->status !== 'pending') {
                        throw ValidationException::withMessages(['shift-change' => 'Only a pending request can be head-approved — this request was already decided.']);
                    }

                    // Employee ki active state LOCKED row par dobara check karo —
                    // head step se race karti hui deactivation use mana kare,
                    // sirf transaction se pehle wala check nahi.
                    $lockedHeadEmployee = Employee::where('id', $locked->employee_id)->lockForUpdate()->first();
                    if (! $lockedHeadEmployee || ! $lockedHeadEmployee->is_active) {
                        throw ValidationException::withMessages(['shift-change' => 'This employee is inactive — the shift change cannot be approved.']);
                    }

                    $old = $locked->toArray();
                    // 'head_decided_*' mass-assignable nahi hain — LOCKED row par
                    // seedha assignment.
                    $locked->status = 'head_approved';
                    $locked->head_decided_by = auth()->id();
                    $locked->head_decided_at = now();
                    $locked->head_decision_note = $data['decision_note'] ?? null;
                    $locked->save();

                    AuditLog::record('shift-change.head-approved', $shiftChange, $old, $locked->fresh()->toArray());
                    $this->notifyOwner($locked->fresh(), 'head-approved');

                    return redirect()->route('shift-changes.index')
                        ->with('success', 'Shift change approved by the department head — sent to HR for the final approval.');
                }

                if (! in_array($locked->status, ['pending', 'head_approved'], true)) {
                    throw ValidationException::withMessages(['shift-change' => 'Only a pending or head-approved request can be approved — this request was already decided.']);
                }

                // Head != final check, LOCKED row par dobara (head approval jo
                // final approval se race kare, woh pre-check se slip na ho).
                if ($locked->head_decided_by !== null && (int) $locked->head_decided_by === (int) auth()->id()) {
                    throw ValidationException::withMessages(['shift-change' => 'You already approved this request as department head — final approval must come from another HR approver or admin.']);
                }

                // Employee lock ke neeche dobara check: decision se race karti
                // hui deactivation approval ko mana kare.
                $lockedEmployee = Employee::where('id', $locked->employee_id)->lockForUpdate()->first();
                if (! $lockedEmployee || ! $lockedEmployee->is_active) {
                    throw ValidationException::withMessages(['shift-change' => 'This employee is inactive — the shift change cannot be approved.']);
                }
                // Target shift LOCKED row par dobara check karo — pre-check ke
                // baad delete hui shift to_shift_id NULL chhor jati hai; use
                // kabhi 0 na banao, employee ki shift kabhi 0 na karo, kabhi
                // applied mark na karo.
                if ($locked->to_shift_id === null || (int) $locked->to_shift_id <= 0) {
                    throw ValidationException::withMessages(['shift-change' => 'The target shift for this request was deleted — the change cannot be applied. Ask the employee to file a new request against a live shift.']);
                }
                // Employee pehle se requested shift par ho sakta hai (filing ke
                // baad koi aur approved change lag gayi ho) — doosri application
                // no-op hoti jo phir bhi history dobara likh deti, is liye use
                // mana karo.
                if ((int) $lockedEmployee->shift_id === (int) $locked->to_shift_id) {
                    throw ValidationException::withMessages(['shift-change' => 'This employee is already on the requested shift — the change is no longer needed.']);
                }

                $old = $locked->toArray();
                // 'status' / decided_* mass-assignable nahi hain — LOCKED row par
                // seedha assignment.
                $locked->status = 'approved';
                $locked->decided_by = auth()->id();
                $locked->decided_at = now();
                $locked->decision_note = $data['decision_note'] ?? null;
                $locked->save();

                // Shift abhi lagao jab effective date aa chuki ho; future date
                // daily apply-due command ka wait karegi.
                if (Carbon::parse($locked->effective_from)->isPast() || Carbon::parse($locked->effective_from)->isToday()) {
                    $this->applyShift($locked->fresh(), $lockedEmployee);
                }

                AuditLog::record('shift-change.approved', $shiftChange, $old, $locked->fresh()->toArray());
                $this->notifyOwner($locked->fresh(), 'approved');

                return redirect()->route('shift-changes.index')
                    ->with('success', Carbon::parse($locked->effective_from)->isFuture()
                        ? 'Shift change approved — the new shift applies on ' . Carbon::parse($locked->effective_from)->format('d M Y') . '.'
                        : 'Shift change approved — the employee is now on the new shift.');
            });
        } catch (QueryException $e) {
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withErrors(['shift-change' => 'This shift change could not be approved — another live request for the same employee and date was just filed. Please reload the list and check.']);
            }
            throw $e;
        }
    }

    /**
     * Reject: decision note lazmi hai, taa ke employee ko pata ho kyun.
     * Department Head sirf 'pending' request reject kar sakta hai; HR/Admin
     * 'pending' ya 'head_approved' reject kar sakte hain. Rejection final hai —
     * employee baad mein nayi request file kar sakta hai.
     */
    public function reject(Request $request, ShiftChangeRequest $shiftChange)
    {
        Gate::authorize('manage-shift-changes');
        $this->blockSelfDecision($shiftChange);
        // Department scope: doosri department ki request par 403 milta hai.
        $this->authorizeDepartmentScope($shiftChange);

        $data = $request->validate([
            'decision_note' => 'required|string|max:1000',
        ]);

        $user = auth()->user();
        if ($user->isDepartmentManager() && $shiftChange->status !== 'pending') {
            return back()->withErrors(['shift-change' => 'A department head can only reject a pending request — this one is already with HR.']);
        }

        return DB::transaction(function () use ($shiftChange, $data) {
            $locked = ShiftChangeRequest::where('id', $shiftChange->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, ['pending', 'head_approved'], true)) {
                throw ValidationException::withMessages(['shift-change' => 'Only a pending or head-approved request can be rejected.']);
            }
            // Head rules + employee ki active state LOCKED row par dobara check
            // karo, sirf pre-transaction nahi — rejection se race karti head
            // approval (ya deactivation) use mana kare.
            if ($locked->status === 'head_approved' && auth()->user()->isDepartmentManager()) {
                throw ValidationException::withMessages(['shift-change' => 'A department head can only reject a pending request — this one is already with HR.']);
            }
            $lockedEmployee = Employee::where('id', $locked->employee_id)->lockForUpdate()->first();
            if (! $lockedEmployee || ! $lockedEmployee->is_active) {
                throw ValidationException::withMessages(['shift-change' => 'This employee is inactive — the shift change cannot be rejected.']);
            }

            $old = $locked->toArray();
            // 'status' / decided_* mass-assignable nahi hain — LOCKED row par
            // seedha assignment.
            $locked->status = 'rejected';
            $locked->decided_by = auth()->id();
            $locked->decided_at = now();
            $locked->decision_note = $data['decision_note'];
            $locked->save();

            AuditLog::record('shift-change.rejected', $shiftChange, $old, $locked->fresh()->toArray());
            $this->notifyOwner($locked->fresh(), 'rejected');

            return redirect()->route('shift-changes.index')
                ->with('success', 'Shift change request rejected.');
        });
    }

    /**
     * Approved shift change ko employee par lagata hai. Final approval se call
     * hota hai (jab date aa chuki ho) aur daily `shift-changes:apply-due`
     * command se (future-dated approvals ke liye).
     * Purani shift employee row se FRESH parhi jati hai, caller ki transaction
     * ke andar — filing ke waqt wali from_shift_id stale ho sakti hai agar
     * beech mein koi aur change lag gayi ho. Idempotent hai: apply ho chuki
     * request dobara kuch nahi karti.
     */
    public static function applyShift(ShiftChangeRequest $change, ?Employee $employee = null): void
    {
        if ($change->applied_at !== null) {
            return;
        }

        // Target shift approval ke baad delete ho gayi ho to to_shift_id
        // nullOnDelete hai (migration 2026_12_04_000009) — NULL target ko kabhi
        // 0 na banao, employee ki shift_id kabhi 0 na karo, aur request ko kabhi
        // applied mark na karo. Audit entry ke saath skip karo; human live shift
        // par request dobara file karega.
        if ($change->to_shift_id === null || (int) $change->to_shift_id <= 0) {
            AuditLog::record('shift-change.apply_skipped', $change, $change->toArray(), array_merge($change->toArray(), ['reason' => 'Target shift was deleted (to_shift_id is NULL) — request left unapplied, never set to shift 0.']));
            return;
        }

        $employee ??= Employee::where('id', $change->employee_id)->lockForUpdate()->first();
        if (! $employee || ! $employee->is_active) {
            return;
        }

        $oldShiftId = (int) $employee->shift_id;
        $old = $change->toArray();

        $employee->shift_id = (int) $change->to_shift_id;
        $employee->save();

        $change->applied_at = now();
        $change->save();

        AuditLog::record('shift-change.applied', $change, array_merge($old, ['old_shift_id' => $oldShiftId]), array_merge($change->fresh()->toArray(), ['old_shift_id' => $oldShiftId, 'new_shift_id' => (int) $change->to_shift_id]));
    }

    /**
     * Shift-change decisions ke liye department scope: doosri department ki
     * request decide karne wale department manager ko 403 milta hai.
     * Admin aur global HR unscoped hain.
     */
    protected function authorizeDepartmentScope(ShiftChangeRequest $shiftChange): void
    {
        $user = auth()->user();
        if (! $user->isDepartmentManager()) {
            return;
        }

        $managed = $user->managedDepartmentId();
        if ($managed === null || (int) ($shiftChange->employee?->department_id ?? 0) !== $managed) {
            abort(403, 'You can only decide shift change requests of your own department.');
        }
    }

    /**
     * Shift-change decision ki in-app notification (LeaveController::
     * notifyLeaveOwner() wala pattern). Request ke owner ke login account ko
     * notify karta hai jab woh linked ho. Best-effort hai: notification fail
     * ho jaye to bhi decision rollback nahi hota.
     */
    protected function notifyOwner(ShiftChangeRequest $shiftChange, string $action): void
    {
        try {
            $owner = User::where('employee_id', $shiftChange->employee_id)->first();
            if ($owner) {
                $owner->notify(new ShiftChangeDecisionNotification($shiftChange->fresh(), $action));
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Shift change decision notification failed: '.$e->getMessage());
        }
    }

    /**
     * Kaun act kar raha hai — bilkul waisa hi resolve hota hai jaisa
     * LeaveController::actorEmployeeId() mein hai: pehle linked
     * users.employee_id (taaza DB read, hydrated model nahi), warna woh
     * employee record jis ki email login ki email se match kare. Jis login ka
     * na link ho na matching record, use 0 milta hai aur woh kuch own nahi
     * karta (fail closed).
     */
    /**
     * Acting user ka Employee record deta hai — pehle linked users.employee_id
     * se, warna actorEmployeeId() (email match) se. Kuch na mile to null.
     * index() aur create() mein use hota hai.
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
     * Koi apni shift change request khud approve ya reject nahi karta — leaves
     * aur corrections wali self-decision rule. 403 milta hai, bilkul
     * cross-department decision ki tarah. Request ka koi edit path nahi hai
     * (koi update route nahi), is liye employee_id filing ke baad dobara nahi
     * likha ja sakta; current-employee check hi poora lock hai.
     */
    protected function blockSelfDecision(ShiftChangeRequest $shiftChange): void
    {
        $actorEmployeeId = $this->actorEmployeeId();
        if ($actorEmployeeId > 0 && $actorEmployeeId === (int) $shiftChange->employee_id) {
            abort(403, 'You cannot approve or reject your own shift change request — ask another approver to decide it.');
        }
    }
}
