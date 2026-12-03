<?php

namespace App\Http\Controllers;

use App\Models\AttendancePunch;
use App\Models\Employee;
use Illuminate\Http\Request;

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

        // NOTE: attendance_punches.source enum is biometric/mobile/csv_import
        // only — there is no 'manual' value in the migration. A manual test
        // punch is saved as 'mobile' so it is never mistaken for a
        // biometric (fingerprint) punch.
        $data['source'] = 'mobile';
        $data['device_serial'] = null;

        $exists = AttendancePunch::where('employee_id', $data['employee_id'])
            ->where('punch_time', $data['punch_time'])
            ->exists();

        if ($exists) {
            return back()->withErrors(['punch_time' => 'Is employee ki is time par punch pehle se maujood hai.']);
        }

        AttendancePunch::create($data);

        return redirect()->route('punches.index')
            ->with('success', 'Punch save ho gaya.');
    }
}
