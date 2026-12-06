<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveEncashment;
use App\Models\LeaveEncashmentSetting;
use App\Services\LeaveEncashmentCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Carbon;

/**
 * Year-End Leave Encashment (Haroon, 2026-12-04) — OPTIONAL, OFF by default.
 *
 * Default rule (unchanged): casual/sick lapse at year end, earned
 * carries max 5, NO encashment. This controller only adds the opt-in
 * layer on top; it never touches LeaveBalance rows.
 *
 * - index(): the encashment REPORT — calculated live from balances +
 *   the year's setting, never stored, never paid automatically.
 *   Admin/HR see everyone; a Department Head sees only their own
 *   department (read-only); a plain employee (or IT login) sees only
 *   their OWN row (read-only). When the setting is OFF the page shows
 *   the default-rule notice and no amounts at all.
 * - settings()/updateSettings(): Admin + HR ONLY (gate
 *   manage-leave-encashment). Every change is audit-logged.
 * - markPaid()/markUnpaid(): Admin + HR ONLY, one employee/type at a
 *   time, by hand. Marking Paid only writes a leave_encashments row
 *   (payment marker + snapshot) — it never changes any balance, never
 *   pays anything itself, and is audit-logged. There is no bulk-pay,
 *   no auto-pay, no cron.
 */
class LeaveEncashmentController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('view-leave-encashment');

        $year = (int) ($request->input('year', Carbon::now()->year));
        if ($year < 2020 || $year > 2100) {
            $year = Carbon::now()->year;
        }

        $user = auth()->user();
        $employeeIds = null;
        $scopeNote = null;

        if ($user->isDepartmentManager()) {
            // Department Head: own department only, read-only.
            $employeeIds = $user->departmentEmployeeIds();
            $scopeNote = 'Showing your department only (read-only).';
        } elseif (! $user->isAdmin() && ! $user->isHr()) {
            // Plain employee / IT login: own row only, read-only.
            // Master Report 8 P1-18: actorEmployeeId() (linked id,
            // else the email-matched record), never the hydrated
            // $user->employee_id — an unlinked owner would otherwise
            // see no row at all.
            $actorId = $this->actorEmployeeId();
            $employeeIds = $actorId > 0 ? [$actorId] : [];
            $scopeNote = 'Showing only your own encashment (read-only). Ask Admin/HR if your record is not linked.';
        }

        $report = LeaveEncashmentCalculator::report($year, $employeeIds);
        $setting = LeaveEncashmentSetting::effectiveFor($year);
        // F60: OFF-state preview — who would have encashable days if
        // encashment were turned ON (default rule). Read-only estimate,
        // no amounts, nothing payable.
        $preview = $report['enabled'] ? null : LeaveEncashmentCalculator::preview($year, $employeeIds);

        return view('leave-encashment.index', [
            'report' => $report,
            'setting' => $setting,
            'preview' => $preview,
            'year' => $year,
            'scopeNote' => $scopeNote,
        ]);
    }

    /** Year-End Settings form (Admin + HR only). */
    public function settings(Request $request)
    {
        Gate::authorize('manage-leave-encashment');

        $year = (int) ($request->input('year', Carbon::now()->year));
        if ($year < 2020 || $year > 2100) {
            $year = Carbon::now()->year;
        }

        return view('leave-encashment.settings', [
            'setting' => LeaveEncashmentSetting::effectiveFor($year),
            'year' => $year,
        ]);
    }

    /** Save the year's encashment setting (Admin + HR only, audit-logged). */
    public function updateSettings(Request $request)
    {
        Gate::authorize('manage-leave-encashment');

        $data = $request->validate([
            'year' => 'required|integer|min:2020|max:2100',
            'is_enabled' => 'nullable|boolean',
            'encashable_types' => 'nullable|array',
            'encashable_types.*' => 'in:casual,earned,sick',
            'max_encashable_days' => 'required|numeric|min:0|max:365',
            'rate_per_day' => 'nullable|numeric|min:0|max:999999.99',
        ]);
        if (fmod((float) $data['max_encashable_days'] * 2, 1) !== 0.0) {
            return back()->withInput()->withErrors([
                'max_encashable_days' => 'Max encashable days must be a whole or half day (e.g. 5 or 5.5).',
            ]);
        }

        $enabled = (bool) ($data['is_enabled'] ?? false);
        $types = array_values(array_unique($data['encashable_types'] ?? []));
        if ($enabled && $types === []) {
            return back()->withInput()->withErrors([
                'encashable_types' => 'Pick at least one encashable leave type (earned is the default) before turning encashment ON.',
            ]);
        }
        if (! $enabled) {
            // OFF keeps the stored types/rate for next time, but the
            // report stays empty and no amount is ever shown or paid.
            $types = $types === [] ? LeaveEncashmentSetting::DEFAULT_TYPES : $types;
        }
        if ($enabled && $data['rate_per_day'] === null) {
            return back()->withInput()->withErrors([
                'rate_per_day' => 'Enter the per-day encashment rate (Rs) before turning encashment ON — it is never guessed from salary.',
            ]);
        }

        $old = LeaveEncashmentSetting::forYear((int) $data['year']);
        $oldValues = $old?->toArray();

        $setting = LeaveEncashmentSetting::updateOrCreate(
            ['year' => (int) $data['year']],
            [
                'is_enabled' => $enabled,
                'encashable_types' => $types,
                'max_encashable_days' => (float) $data['max_encashable_days'],
                'rate_per_day' => $data['rate_per_day'] !== null ? (float) $data['rate_per_day'] : null,
            ]
        );

        AuditLog::record('leave-encashment.settings.updated', $setting, $oldValues, $setting->fresh()->toArray());

        return redirect()->route('year-end-encashment.index', ['year' => $setting->year])
            ->with('success', $enabled
                ? 'Encashment is ON for '.$setting->year.'. This only enables the report — nothing is paid automatically.'
                : 'Encashment is OFF for '.$setting->year.'. Default year-end rule applies (casual/sick lapse, earned carries max 5).');
    }

    /** Mark ONE employee/type Paid, by hand (Admin + HR only, audit-logged). */
    public function markPaid(Request $request)
    {
        Gate::authorize('manage-leave-encashment');

        $data = $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'year' => 'required|integer|min:2020|max:2100',
            'type' => 'required|in:casual,earned,sick',
        ]);

        // Master Report 8 P1: nobody marks their OWN encashment
        // Paid — the same self-decision rule as leaves / OT. The
        // row's employee_id is compared against the actor's resolved
        // employee id (linked users.employee_id, else the
        // email-matched record). Another admin/HR marks it instead.
        if ($this->actorEmployeeId() > 0 && $this->actorEmployeeId() === (int) $data['employee_id']) {
            abort(403, 'You cannot mark your own encashment Paid — ask another admin or HR to mark it.');
        }

        // Master Report 8 P1-19 (fixed 2026-12-05, LeaveBusinessLogicTest
        // failure 9): closed-year guard — encashment is a YEAR-END
        // settlement for a CLOSED year only. The old guard compared
        // the calendar year alone ($year >= now()->year), so it refused
        // the current year even AFTER the 1 January rollover had run:
        // the test calls LeaveBalance::rolloverYear(2026, 2027) and
        // then marks 2026 Paid in Dec 2026, and the guard silently
        // bounced it back with errors — assertRedirect() still passed
        // (back() is a redirect) while leave_encashments stayed EMPTY.
        // The calendar year alone cannot tell whether the settlement
        // is ready; the rollover is what settles it. So the guard now
        // keys on the rollover (isYearSettled() below): a past year is
        // settled, a future year never is, and the current year is
        // settled ONLY once rolloverYear() has run for it (its
        // footprint is the next-year LeaveBalance row it opens).
        // A current year with no rollover is still refused, exactly
        // as before — December stays for past-year corrections only
        // until the rollover runs.
        $year = (int) $data['year'];
        if (! $this->isYearSettled($year, (int) $data['employee_id'], $data['type'])) {
            return back()->withErrors(['encashment' => $year > Carbon::now()->year
                ? 'Encashment for '.$year.' cannot be marked Paid yet — that year is in the future.'
                : 'Encashment for '.$year.' cannot be marked Paid yet — the year is still in progress. Mark Paid only once the year has closed and the 1 January rollover has run.']);
        }

        // Master Report 8 P2: an inactive (left) employee's
        // encashment cannot be marked Paid — they hold no encashable
        // days (the report already excludes them).
        $targetEmployee = Employee::find((int) $data['employee_id']);
        if (! $targetEmployee || ! $targetEmployee->is_active) {
            return back()->withErrors(['encashment' => 'This employee is inactive — their encashment cannot be marked Paid.']);
        }

        // Encashment must be ON for that year, with a rate set — else
        // there is nothing lawful to mark Paid.
        if (! LeaveEncashmentSetting::isEnabledFor((int) $data['year'])) {
            return back()->withErrors(['encashment' => 'Encashment is OFF for '.$data['year'].' — turn it ON in Year-End Settings first.']);
        }

        $report = LeaveEncashmentCalculator::report((int) $data['year'], [(int) $data['employee_id']]);
        $row = collect($report['rows'])->first(
            fn ($r) => $r['type'] === $data['type'] && (int) $r['employee']->id === (int) $data['employee_id']
        );
        if (! $row || $row['encashable_days'] <= 0) {
            return back()->withErrors(['encashment' => 'No encashable days for this employee/type/year — nothing to mark Paid.']);
        }
        if ($row['rate_per_day'] === null || $row['amount'] === null) {
            return back()->withErrors(['encashment' => 'No per-day rate is set for '.$data['year'].' — set the rate in Year-End Settings first.']);
        }
        if ($row['status'] === 'paid') {
            return back()->withErrors(['encashment' => 'This encashment is already marked Paid.']);
        }

        // Snapshot the report figures at marking time. LeaveBalance is
        // never touched here — the earned carry stays granted in full.
        // Master Report 10: the write + audit land in ONE transaction
        // behind a row lock on the encashment row — two admins marking
        // the same row Paid at once both passed the 'already paid'
        // check above and both wrote, so the audit trail showed two
        // mark-paid events for one payment. The lock serialises them
        // and the status is re-checked inside it.
        return DB::transaction(function () use ($data, $row) {
            $existing = LeaveEncashment::where('employee_id', $data['employee_id'])
                ->where('year', $data['year'])->where('type', $data['type'])->lockForUpdate()->first();
            $oldValues = $existing?->toArray();
            if ($existing && $existing->status === 'paid') {
                return back()->withErrors(['encashment' => 'This encashment was just marked Paid by someone else.']);
            }

            // Master Report 10: 'status' / 'paid_by' / 'paid_at'
            // are NOT mass-assignable any more — updateOrCreate()
            // would silently drop them and save an 'unpaid' row
            // while reporting Paid. firstOrCreate() only the
            // fillable snapshot, then explicit assignment + save.
            $encashment = LeaveEncashment::firstOrCreate(
                ['employee_id' => $data['employee_id'], 'year' => $data['year'], 'type' => $data['type']],
                [
                    'encashable_days' => $row['encashable_days'],
                    'rate_per_day' => $row['rate_per_day'],
                    'amount' => $row['amount'],
                ]
            );
            $encashment->encashable_days = $row['encashable_days'];
            $encashment->rate_per_day = $row['rate_per_day'];
            $encashment->amount = $row['amount'];
            $encashment->status = 'paid';
            $encashment->paid_by = auth()->id();
            $encashment->paid_at = now();
            $encashment->save();

            AuditLog::record('leave-encashment.marked-paid', $encashment, $oldValues, $encashment->fresh()->toArray());

            $employee = Employee::find($data['employee_id']);

            return back()->with('success', 'Marked Paid: '.($employee?->name ?? 'Employee').' — '.$row['encashable_days'].' '.$data['type'].' day(s), Rs '.number_format($row['amount'], 2).'. Balances were not changed.');
        });
    }

    /** Mark ONE employee/type back to Unpaid (Admin + HR only, audit-logged). */
    public function markUnpaid(Request $request)
    {
        Gate::authorize('manage-leave-encashment');

        $data = $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'year' => 'required|integer|min:2020|max:2100',
            'type' => 'required|in:casual,earned,sick',
        ]);

        // Round 8 fix (Panel + Role): nobody undoes their OWN Paid
        // marker — the same self-decision rule as markPaid() above.
        // An admin/HR undoing their own Paid marker would be
        // self-deciding the payment record. Another admin/HR marks
        // it back instead.
        if ($this->actorEmployeeId() > 0 && $this->actorEmployeeId() === (int) $data['employee_id']) {
            abort(403, 'You cannot mark your own encashment Unpaid — ask another admin or HR to undo it.');
        }

        // Master Report 8 P1-4: markUnpaid() gets the SAME guards as
        // markPaid() — a closed-year guard (see isYearSettled():
        // settled only once the rollover has run for that year), an
        // inactive-employee refusal, and the encashment-enabled +
        // rate checks. Undoing a Paid marker for a year that was
        // never lawfully payable must not be possible through the
        // back door.
        $year = (int) $data['year'];
        if (! $this->isYearSettled($year, (int) $data['employee_id'], $data['type'])) {
            return back()->withErrors(['encashment' => $year > Carbon::now()->year
                ? 'Encashment for '.$year.' cannot be changed yet — that year is in the future.'
                : 'Encashment for '.$year.' cannot be changed yet — the year is still in progress. Only a closed year (after the 1 January rollover) may be marked.']);
        }
        $targetEmployee = Employee::find((int) $data['employee_id']);
        if (! $targetEmployee || ! $targetEmployee->is_active) {
            return back()->withErrors(['encashment' => 'This employee is inactive — their encashment cannot be changed.']);
        }
        if (! LeaveEncashmentSetting::isEnabledFor((int) $data['year'])) {
            return back()->withErrors(['encashment' => 'Encashment is OFF for '.$data['year'].' — turn it ON in Year-End Settings first.']);
        }
        $setting = LeaveEncashmentSetting::effectiveFor((int) $data['year']);
        if (($setting['rate_per_day'] ?? null) === null) {
            return back()->withErrors(['encashment' => 'No per-day rate is set for '.$data['year'].' — set the rate in Year-End Settings first.']);
        }

        // Master Report 10: same transaction + lock as markPaid() —
        // two admins undoing the same Paid marker at once both passed
        // the 'is paid' check above and both wrote, so the audit trail
        // showed two mark-unpaid events for one undo. The lock
        // serialises them and the status is re-checked inside it.
        return DB::transaction(function () use ($data) {
            $encashment = LeaveEncashment::where('employee_id', $data['employee_id'])
                ->where('year', $data['year'])->where('type', $data['type'])->lockForUpdate()->first();
            if (! $encashment || $encashment->status !== 'paid') {
                return back()->withErrors(['encashment' => 'This encashment is not marked Paid — nothing to undo.']);
            }

            $oldValues = $encashment->toArray();
            // Master Report 10: 'status' / 'paid_by' / 'paid_at' are
            // NOT mass-assignable — update([...]) would silently drop
            // them and leave the row Paid. Explicit assignment.
            $encashment->status = 'unpaid';
            $encashment->paid_by = null;
            $encashment->paid_at = null;
            $encashment->save();

            AuditLog::record('leave-encashment.marked-unpaid', $encashment, $oldValues, $encashment->fresh()->toArray());

            return back()->with('success', 'Marked back to Unpaid. No money was moved by this app — this only corrects the payment marker.');
        });
    }

    /**
     * Is a year's encashment settlement ready to be marked Paid /
     * Unpaid? (Fix 2026-12-05, LeaveBusinessLogicTest failure 9.)
     *
     * - A past year is settled.
     * - A future year is never settled.
     * - The current year is settled ONLY once the year-end rollover
     *   has run for it. LeaveBalance::rolloverYear($year, $year + 1)
     *   opens a next-year LeaveBalance row for every employee/type
     *   (even when nothing carries), so a ($year + 1) row for this
     *   employee/type is the rollover's footprint — no such row
     *   means the year is still in progress and its figures are not
     *   final yet. The old calendar-only check ($year >= this year)
     *   refused the current year even after the rollover, which is
     *   exactly the sequence the mark-paid test (and the real
     *   year-end flow) uses: rollover first, then mark Paid.
     */
    protected function isYearSettled(int $year, int $employeeId, string $type): bool
    {
        $currentYear = Carbon::now()->year;
        if ($year < $currentYear) {
            return true;
        }
        if ($year > $currentYear) {
            return false;
        }

        return LeaveBalance::where('employee_id', $employeeId)
            ->where('year', $year + 1)
            ->where('type', $type)
            ->exists();
    }

    /**
     * Who is acting, resolved the same way as
     * LeaveController::actorEmployeeId() (Master Report 7,
     * Technical P1-1): the linked users.employee_id first (fresh
     * DB read, not the hydrated model), else the employee record
     * whose email matches the login's email. A login with neither
     * a link nor a matching record gets 0 and owns nothing (fail
     * closed).
     */
    protected function actorEmployeeId(): int
    {
        $linked = (int) (\Illuminate\Support\Facades\DB::table('users')->where('id', auth()->id())->value('employee_id') ?? 0);
        if ($linked > 0) {
            return $linked;
        }

        $email = auth()->user()?->email;

        // Full-function audit 2026-12-05: email fallback is
        // case-insensitive (LOWER(TRIM())) — isLeaveOwner() already
        // compares this way; a login whose email case differs from
        // the employee email resolved as owner in destroy() but as
        // nobody here (show/edit/approve/scope), a 403 for the owner.
        return $email
            ? (int) (Employee::whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower(trim($email))])->value('id') ?? 0)
            : 0;
    }
}
