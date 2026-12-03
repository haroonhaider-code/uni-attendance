<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Shift;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ShiftController extends Controller
{
    public function index()
    {
        Gate::authorize('manage-shifts');

        $shifts = Shift::withCount('employees')->orderBy('name')->paginate(20);

        return view('shifts.index', ['shifts' => $shifts]);
    }

    public function create()
    {
        Gate::authorize('manage-shifts');

        return view('shifts.create');
    }

    public function store(Request $request)
    {
        Gate::authorize('manage-shifts');

        $data = $request->validate([
            'name' => 'required|string|max:255|unique:shifts,name',
            'start_time' => 'required|date_format:H:i',
            'late_time' => 'required|date_format:H:i',
            'min_exit_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i',
            'grace_minutes' => 'nullable|integer|min:0|max:180',
            'is_night_shift' => 'nullable|boolean',
        ]);

        $data['grace_minutes'] = $data['grace_minutes'] ?? 0;
        $data['is_night_shift'] = $request->boolean('is_night_shift');

        $shift = Shift::create($data);

        AuditLog::record('shift.created', $shift, null, $shift->toArray());

        return redirect()->route('shifts.index')
            ->with('success', 'Shift add ho gaya.');
    }

    public function show(Shift $shift)
    {
        Gate::authorize('manage-shifts');

        return redirect()->route('shifts.edit', $shift);
    }

    public function edit(Shift $shift)
    {
        Gate::authorize('manage-shifts');

        return view('shifts.edit', [
            'shift' => $shift,
            'employeeCount' => Employee::where('shift_id', $shift->id)->count(),
        ]);
    }

    public function update(Request $request, Shift $shift)
    {
        Gate::authorize('manage-shifts');

        $data = $request->validate([
            'name' => 'required|string|max:255|unique:shifts,name,' . $shift->id,
            'start_time' => 'required|date_format:H:i',
            'late_time' => 'required|date_format:H:i',
            'min_exit_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i',
            'grace_minutes' => 'nullable|integer|min:0|max:180',
            'is_night_shift' => 'nullable|boolean',
        ]);

        $data['grace_minutes'] = $data['grace_minutes'] ?? 0;
        $data['is_night_shift'] = $request->boolean('is_night_shift');

        $old = $shift->toArray();
        $shift->update($data);

        AuditLog::record('shift.updated', $shift, $old, $shift->fresh()->toArray());

        return redirect()->route('shifts.index')
            ->with('success', 'Shift update ho gaya.');
    }

    public function destroy(Shift $shift)
    {
        Gate::authorize('manage-shifts');

        $count = Employee::where('shift_id', $shift->id)->count();
        if ($count > 0) {
            return back()->withErrors([
                'shift' => "Is shift mein {$count} employee(s) hain, pehle unhe move karein. Shift delete nahi hua.",
            ]);
        }

        $old = $shift->toArray();
        $shift->delete();

        AuditLog::record('shift.deleted', $shift, $old, null);

        return redirect()->route('shifts.index')
            ->with('success', 'Shift delete ho gaya.');
    }
}
