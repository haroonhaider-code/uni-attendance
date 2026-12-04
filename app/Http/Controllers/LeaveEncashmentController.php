<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveEncashment;
use App\Models\LeaveEncashmentSetting;
use App\Services\LeaveEncashmentCalculator;
use Illuminate\Http\Request;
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
            $employeeIds = $user->employee_id !== null ? [(int) $user->employee_id] : [];
            $scopeNote = 'Showing only your own encashment (read-only). Ask Admin/HR if your record is not linked.';
        }

        $report = LeaveEncashmentCalculator::report($year, $employeeIds);
        $setting = LeaveEncashmentSetting::effectiveFor($year);

        return view('leave-encashment.index', [
            'report' => $report,
            'setting' => $setting,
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
        $existing = LeaveEncashment::where('employee_id', $data['employee_id'])
            ->where('year', $data['year'])->where('type', $data['type'])->first();
        $oldValues = $existing?->toArray();

        $encashment = LeaveEncashment::updateOrCreate(
            ['employee_id' => $data['employee_id'], 'year' => $data['year'], 'type' => $data['type']],
            [
                'encashable_days' => $row['encashable_days'],
                'rate_per_day' => $row['rate_per_day'],
                'amount' => $row['amount'],
                'status' => 'paid',
                'paid_by' => auth()->id(),
                'paid_at' => now(),
            ]
        );

        AuditLog::record('leave-encashment.marked-paid', $encashment, $oldValues, $encashment->fresh()->toArray());

        $employee = Employee::find($data['employee_id']);

        return back()->with('success', 'Marked Paid: '.($employee?->name ?? 'Employee').' — '.$row['encashable_days'].' '.$data['type'].' day(s), Rs '.number_format($row['amount'], 2).'. Balances were not changed.');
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

        $encashment = LeaveEncashment::where('employee_id', $data['employee_id'])
            ->where('year', $data['year'])->where('type', $data['type'])->first();
        if (! $encashment || $encashment->status !== 'paid') {
            return back()->withErrors(['encashment' => 'This encashment is not marked Paid — nothing to undo.']);
        }

        $oldValues = $encashment->toArray();
        $encashment->update(['status' => 'unpaid', 'paid_by' => null, 'paid_at' => null]);

        AuditLog::record('leave-encashment.marked-unpaid', $encashment, $oldValues, $encashment->fresh()->toArray());

        return back()->with('success', 'Marked back to Unpaid. No money was moved by this app — this only corrects the payment marker.');
    }
}
