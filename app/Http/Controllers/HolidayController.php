<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Holiday;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * HolidayController — HR Fix (Team A, 2026-12-03). Simple admin/HR
 * CRUD for the holiday calendar (date + name). Holidays are
 * non-working days: they are excluded from leave working-day counts
 * and from the monthly report's working/absent days. Every change
 * is audit-logged.
 */
class HolidayController extends Controller
{
    public function index(Request $request)
    {
        // Fix (Panel P1): employees could not view the holiday calendar —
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

        $data = $request->validate([
            'date' => 'required|date|unique:holidays,date',
            'name' => 'required|string|max:255',
        ]);

        $holiday = Holiday::create($data);

        AuditLog::record('holiday.created', $holiday, null, $holiday->toArray());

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

        $data = $request->validate([
            'date' => ['required', 'date', Rule::unique('holidays', 'date')->ignore($holiday->id)],
            'name' => 'required|string|max:255',
        ]);

        $old = $holiday->toArray();
        $holiday->update($data);

        AuditLog::record('holiday.updated', $holiday, $old, $holiday->fresh()->toArray());

        return redirect()->route('holidays.index', ['year' => Carbon::parse($data['date'])->year])
            ->with('success', 'Holiday updated.');
    }

    public function destroy(Holiday $holiday)
    {
        Gate::authorize('manage-holidays');

        $old = $holiday->toArray();
        $holiday->delete();

        AuditLog::record('holiday.deleted', $holiday, $old, null);

        return redirect()->route('holidays.index', ['year' => Carbon::parse($old['date'])->year])
            ->with('success', 'Holiday deleted.');
    }
}
