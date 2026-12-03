<?php

namespace App\Http\Controllers;

use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Device;
use App\Models\Employee;
use App\Models\Leave;
use App\Models\Shift;

class DashboardController extends Controller
{
    public function index()
    {
        return view('dashboard', [
            'employeeCount' => Employee::count(),
            'departmentCount' => Department::count(),
            'shiftCount' => Shift::count(),
            'deviceCount' => Device::count(),
            'punchCount' => AttendancePunch::count(),
            'leaveCount' => Leave::count(),
            'employees' => Employee::with(['department', 'shift'])->latest()->take(10)->get(),
            'punches' => AttendancePunch::latest('punch_time')->take(10)->get(),
            'leaves' => Leave::with('employee')->latest()->take(10)->get(),
        ]);
    }
}