<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Holiday;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Database\QueryException;

/**
 * HolidayController - HR Fix (Team A, 2026-12-03). Simple admin/HR
 * CRUD for the holiday calendar (date + name). Holidays are
 * non-working days: they are excluded from leave working-day counts
 * and from the monthly report's working/absent days. Every change
 * is audit-logged.
 */
class HolidayController extends Controller
{
    public function index(Request $request)
    {
        // Fix (Panel P1): employees could not view the holiday calendar -
        // index required manage-holidays (admin/HR). Any logged-in user may
        // now VIEW holidays; create/edit/delete still need manage-holidays.
        Gate::authorize('view-holidays');

        $year = (int) ($request->input('year', Carbon::now()->year));

        $holidays = Holiday::whereYear('date', $year)
            ->orderBy('date')
            ->get();

        return view('holidays.index', [
            'holidays' => $holidays,
            'year' => $year,
        ]);
    }

    public function create()
    {
        Gate::authorize('manage-holidays');

        return view('holidays.create');
    }

    public function store(Request $request)
    {
        Gate::authorize('manage-holidays');

        // Round 5 fix (Team 1 F-14): the unique:holidays,date rule
        // compared the RAW input string against the stored Y-m-d value -
        // a date string that passes the `date` rule in another format
        // slipped past the rule and died on the DB unique index as an
        // uncaught QueryException (500). Normalise to Y-m-d BEFORE the
        // unique check; an unparseable value is left alone so the `date`
        // rule below reports it normally.
        if ($request->filled('date')) {
            try {
                $request->merge(['date' => Carbon::parse($request->input('date'))->toDateString()]);
            } catch (\Throwable $e) {
                // Leave the raw value: validate() will fail it with the `date` rule.
            }
        }

        $data = $request->validate([
            'date' => 'required|date|unique:holidays,date',
            'name' => 'required|string|max:255',
        ]);

        // Team 4 (2026-12-15): nayi holiday approved/head-approved
        // leave par par jaye to woh din working se non-working ho
        // jata hai jabke consumed balance waisa hi rehta hai -
        // move/delete par confirm guard pehle se tha, add par nahi
        // tha. Wahi guard yahan bhi: pehle confirm, phir add.
        $approvedOnDate = \App\Models\Leave::whereIn('status', ['approved', 'head_approved'])
            ->where('from_date', '<=', $data['date'])->where('to_date', '>=', $data['date'])->count();
        if ($approvedOnDate > 0 && ! $request->boolean('confirm_create')) {
            return back()->withInput()
                ->withErrors([
                    'holiday' => 'Adding a holiday on '.$data['date'].' changes history: '
                        .$approvedOnDate.' approved leave(s) cover this date. '
                        .'Working-day counts will change while consumed balance days stay as they were. '
                        .'Tick the confirmation below only if you are sure.',
                ])
                ->with('holiday_create_confirm', [
                    'date' => $data['date'],
                    'name' => $data['name'],
                ]);
        }

        try {
            $holiday = Holiday::create($data);
        } catch (QueryException $e) {
            // Master Report 10: the unique:holidays,date rule above is
            // check-then-act - a concurrent insert for the same date
            // still trips the DB unique index as a raw 500. Show the
            // friendly duplicate error instead (same pattern as the
            // OT/punch controllers).
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withInput()->withErrors(['date' => 'A holiday already exists on this date.']);
            }
            throw $e;
        }

        AuditLog::record('holiday.created', $holiday, null, $holiday->toArray());
        if ($approvedOnDate > 0) {
            AuditLog::record('holiday.created_used', $holiday, null, [
                'approved_leaves_covering_date' => $approvedOnDate,
                'note' => 'Holiday was added on a date covered by approved leaves; addition was explicitly confirmed. Working-day counts change; consumed balance days are unchanged.',
            ]);
        }

        return redirect()->route('holidays.index', ['year' => Carbon::parse($data['date'])->year])
            ->with('success', 'Holiday added.');
    }

    public function edit(Holiday $holiday)
    {
        Gate::authorize('manage-holidays');

        return view('holidays.edit', ['holiday' => $holiday]);
    }

    public function update(Request $request, Holiday $holiday)
    {
        Gate::authorize('manage-holidays');

        // Round 5 fix (Team 1 F-14): same Y-m-d normalisation as store(),
        // before the unique check (see store()).
        if ($request->filled('date')) {
            try {
                $request->merge(['date' => Carbon::parse($request->input('date'))->toDateString()]);
            } catch (\Throwable $e) {
                // Leave the raw value: validate() will fail it with the `date` rule.
            }
        }

        $data = $request->validate([
            'date' => ['required', 'date', Rule::unique('holidays', 'date')->ignore($holiday->id)],
            'name' => 'required|string|max:255',
        ]);

        // Team 2 (2026-12-12): date BADALNA delete jaisa hi hai -
        // purani date hatne se past reports badalte hain, aur nayi
        // date approved leave par parne se woh din working se
        // non-working ho jata hai jabke consumed balance waisa hi
        // rehta hai. Destroy wala confirm guard yahan bhi lagega:
        // sirf naam badalna hamesha theek hai, date move used ho to
        // pehle confirm, phir move. Confirm ke baghair kuch nahi badalta.
        $oldDate = Carbon::parse($holiday->date)->toDateString();
        $newDate = Carbon::parse($data['date'])->toDateString();
        $usedMove = false;
        $approvedOnOld = 0;
        $approvedOnNew = 0;
        if ($newDate !== $oldDate) {
            $approvedOnOld = \App\Models\Leave::whereIn('status', ['approved', 'head_approved'])
                ->where('from_date', '<=', $oldDate)->where('to_date', '>=', $oldDate)->count();
            $approvedOnNew = \App\Models\Leave::whereIn('status', ['approved', 'head_approved'])
                ->where('from_date', '<=', $newDate)->where('to_date', '>=', $newDate)->count();
            $usedMove = $approvedOnOld > 0 || $approvedOnNew > 0 || Carbon::parse($oldDate)->isPast();
            if ($usedMove && ! $request->boolean('confirm_update')) {
                return back()->withInput()
                    ->withErrors([
                        'holiday' => 'Moving this holiday from '.$oldDate.' to '.$newDate.' changes history: '
                            .$approvedOnOld.' approved leave(s) cover the old date and '
                            .$approvedOnNew.' approved leave(s) cover the new date'
                            .(Carbon::parse($oldDate)->isPast() ? ', and the old date is in the past, so past monthly reports already counted it' : '')
                            .'. Working-day counts will change while consumed balance days stay as they were. Tick the confirmation below only if you are sure.',
                    ])
                    ->with('holiday_update_confirm', [
                        'id' => $holiday->id,
                        'old_date' => $oldDate,
                        'new_date' => $newDate,
                    ]);
            }
        }

        $old = $holiday->toArray();
        try {
            $holiday->update($data);
        } catch (QueryException $e) {
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withInput()->withErrors(['date' => 'A holiday already exists on this date.']);
            }
            throw $e;
        }

        AuditLog::record('holiday.updated', $holiday, $old, $holiday->fresh()->toArray());
        if ($usedMove) {
            AuditLog::record('holiday.updated_used', $holiday, $old, [
                'approved_leaves_covering_old_date' => $approvedOnOld,
                'approved_leaves_covering_new_date' => $approvedOnNew,
                'note' => 'Holiday date was moved with explicit confirmation; past working-day counts change, consumed balance days are unchanged.',
            ]);
        }

        return redirect()->route('holidays.index', ['year' => Carbon::parse($data['date'])->year])
            ->with('success', 'Holiday updated.'.($usedMove ? ' Warning: it had already been used - past working-day counts will change.' : ''));
    }

    public function destroy(Request $request, Holiday $holiday)
    {
        Gate::authorize('manage-holidays');

        // P2-09: deleting a holiday that approved leaves (and past
        // reports) already used retroactively changes working-day /
        // absent counts, while already-consumed balance days stay as
        // they were - history and balances would disagree afterwards.
        // Never silently rewrite that history: count the approved
        // leaves covering this date, and treat a past date as already
        // used by past reports. With any usage and no explicit
        // confirmation, refuse and send the user back with the counts
        // - the index view then offers a one-time confirm step.
        //
        // Haroon ka faisla (2026-12-07): head_approved chhutti bhi
        // approved jaisi hi gini jati hai - us ki date wali holiday
        // delete karne par bhi yahi confirm step aata hai. Ye sirf
        // confirm ka rasta hai, hard block nahi (approved wali
        // holiday bhi confirm ke saath delete ho sakti hai).
        $date = Carbon::parse($holiday->date)->toDateString();
        $approvedLeaveCount = \App\Models\Leave::whereIn('status', ['approved', 'head_approved'])
            ->where('from_date', '<=', $date)
            ->where('to_date', '>=', $date)
            ->count();
        $isPast = Carbon::parse($date)->isPast();
        $used = $approvedLeaveCount > 0 || $isPast;
        if ($used && ! $request->boolean('confirm_delete')) {
            return back()
                ->withErrors([
                    'holiday' => 'This holiday (' . $holiday->name . ', ' . $date . ') was already used: '
                        . $approvedLeaveCount . ' approved leave(s) cover this date'
                        . ($isPast ? ', and the date is in the past, so past monthly reports already counted it as a non-working day' : '')
                        . '. Deleting it will change past working-day / absent counts, while the balance days those leaves consumed stay as they were. Delete it only if you are sure - use the confirmation shown on the holidays page.',
                ])
                ->with('holiday_delete_confirm', [
                    'id' => $holiday->id,
                    'name' => $holiday->name,
                    'date' => $date,
                    'approved_leaves' => $approvedLeaveCount,
                    'past' => $isPast,
                ]);
        }

        $old = $holiday->toArray();
        $holiday->delete();

        AuditLog::record('holiday.deleted', $holiday, $old, null);
        // P2-09: when a used holiday is deleted with confirmation,
        // the audit trail must say so - with the counts, not a bare
        // "deleted".
        if ($used) {
            AuditLog::record('holiday.deleted_used', $holiday, $old, [
                'approved_leaves_covering_date' => $approvedLeaveCount,
                'date_was_in_past_reports' => $isPast,
                'note' => 'Holiday was already used by approved leaves / past reports; deletion was explicitly confirmed. Past working-day counts change; consumed balance days are unchanged.',
            ]);
        }

        return redirect()->route('holidays.index', ['year' => Carbon::parse($old['date'])->year])
            ->with('success', 'Holiday deleted.'
                . ($used ? ' Warning: it had already been used by ' . $approvedLeaveCount . ' approved leave(s)' . ($isPast ? ' and past reports' : '') . ' - past working-day counts will change.' : ''));
    }
}
