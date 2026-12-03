<?php

namespace App\Http\Controllers;

use App\Models\AttendancePunch;
use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AttendancePunchController extends Controller
{
    public function index(Request $request)
    {
        $employeeId = $request->input('employee_id');
        $date = $request->input('date');

        $punches = AttendancePunch::query()
            ->when($employeeId, function ($query) use ($employeeId) {
                $query->where('employee_id', 'like', '%' . $employeeId . '%');
            })
            ->when($date, function ($query) use ($date) {
                $query->whereDate('punch_time', $date);
            })
            ->orderByDesc('punch_time')
            ->paginate(50)
            ->withQueryString();

        return view('punches.index', [
            'punches' => $punches,
            'employee_id' => $employeeId,
            'date' => $date,
            'employees' => Employee::orderBy('name')->get(['employee_id', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'employee_id' => 'required|string|max:50|exists:employees,employee_id',
            'punch_time' => 'required|date',
            'punch_type' => 'required|in:in,out',
        ]);

        // Normalise to 'Y-m-d H:i:s' BEFORE the duplicate check and the
        // insert. The form sends datetime-local as '2026-12-03T09:00' but the
        // DB stores '2026-12-03 09:00:00'; on SQLite (laptop testing) the
        // raw string never equals the stored value, so the duplicate check
        // below would silently miss. The DB unique index can't save it
        // either: device_serial is NULL for manual punches and NULLs are
        // distinct in unique indexes, so the same punch would be saved twice.
        $data['punch_time'] = Carbon::parse($data['punch_time'])->format('Y-m-d H:i:s');

        // NOTE: attendance_punches.source enum is biometric/mobile/csv_import
        // only — there is no 'manual' value in the migration. A manual test
        // punch is saved as 'mobile' so it is never mistaken for a
        // biometric (fingerprint) punch.
        $data['source'] = 'mobile';
        $data['device_serial'] = null;

        $exists = AttendancePunch::where('employee_id', $data['employee_id'])
            ->where('punch_time', $data['punch_time'])
            ->where('punch_type', $data['punch_type'])
            ->exists();

        if ($exists) {
            return back()->withErrors(['punch_time' => 'Is employee ki is time par punch pehle se maujood hai.']);
        }

        AttendancePunch::create($data);

        return redirect()->route('punches.index')
            ->with('success', 'Punch save ho gaya.');
    }
}
