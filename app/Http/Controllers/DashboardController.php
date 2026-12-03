<?php

namespace App\Http\Controllers;

use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Device;
use App\Models\Employee;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\Shift;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    public function index()
    {
        $today = Carbon::today();
        $user = auth()->user();
        $myEmployee = $user?->employee;

        // --- Non-admin (plain employee): ONLY their own dashboard.
        // No admin queries run at all here — no other employees, no
        // Live Wall, no KPI counts.
        if ($user && ! $user->isAdmin()) {
            $summary = $myEmployee ? $this->mySummary($myEmployee, $today) : null;

            return view('dashboard-employee', [
                'myEmployee' => $myEmployee,
                'noLinkedEmployee' => ! $myEmployee,
                'myToday' => $summary['myToday'] ?? null,
                'myMonth' => $summary['myMonth'] ?? null,
                'myBalances' => $myEmployee ? LeaveBalance::forEmployee($myEmployee->id, $today->year) : collect(),
                'myLeaves' => $myEmployee
                    ? Leave::where('employee_id', $myEmployee->id)->latest()->take(10)->get()
                    : collect(),
                'myPunches' => $myEmployee
                    ? AttendancePunch::where('employee_id', $myEmployee->employee_id)->latest('punch_time')->take(10)->get()
                    : collect(),
            ]);
        }

        $shift = Shift::first(); // default shift (used when an employee has none)
        $activeEmployees = Employee::where('is_active', true)->get();

        $employees = Employee::with(['department', 'shift'])->latest()->take(10)->get();
        $punches = AttendancePunch::with('employee')->latest('punch_time')->take(10)->get();
        $leaves = Leave::with('employee')->latest()->take(10)->get();

        // --- TODAY, date-scoped over ALL employees (Panel Round 1, P1 #1 / P3 #2).
        // The old code derived "today" from the latest 10 punches of any date.
        $todayPunches = AttendancePunch::with('employee')
            ->whereDate('punch_time', $today)
            ->orderBy('punch_time')
            ->take(50)
            ->get();
        $weekPunches = AttendancePunch::whereDate('punch_time', '>=', $today->copy()->subDays(6))
            ->orderBy('punch_time')
            ->get();

        $todayStats = $this->todayStats($todayPunches, $activeEmployees, $today, $shift);

        // Employees with no punch today (and not on approved leave).
        $noPunchToday = $activeEmployees->filter(function ($e) use ($todayPunches, $today) {
            if ($todayPunches->contains('employee_id', $e->employee_id)) {
                return false;
            }

            return ! Leave::where('employee_id', $e->id)
                ->where('status', 'approved')
                ->where('from_date', '<=', $today->toDateString())
                ->where('to_date', '>=', $today->toDateString())
                ->exists();
        });

        // --- MY TODAY (Panel Round 1, P3 #1): the logged-in user's own
        // record, via the single mySummary() helper (one source).
        $summary = $myEmployee ? $this->mySummary($myEmployee, $today, $shift) : null;

        return view('dashboard', [
            'employeeCount' => Employee::count(),
            'departmentCount' => Department::count(),
            'shiftCount' => Shift::count(),
            'deviceCount' => Device::count(),
            'punchCount' => AttendancePunch::count(),
            'leaveCount' => Leave::count(),
            'employees' => $employees,
            'punches' => $punches,
            'leaves' => $leaves,
            'todayPunches' => $todayPunches,
            'weekPunches' => $weekPunches,
            'todayStats' => $todayStats,
            'noPunchToday' => $noPunchToday,
            'shifts' => $shift,
            'myToday' => $summary['myToday'] ?? null,
            'myMonth' => $summary['myMonth'] ?? null,
        ]);
    }

    /**
     * One employee's own summary — the ONLY source for My Today /
     * My Month, used by both the admin dashboard card and the separate
     * employee dashboard. Queries only that employee's own punches and
     * leaves. Returns ['myToday' => [...], 'myMonth' => [...]].
     */
    protected function mySummary(Employee $myEmployee, Carbon $today, $defaultShift = null): array
    {
        $defaultShift = $defaultShift ?? Shift::first();
        $shift = $myEmployee->shift ?? $defaultShift;

        $mine = AttendancePunch::where('employee_id', $myEmployee->employee_id)
            ->whereDate('punch_time', $today)
            ->orderBy('punch_time')
            ->get();
        $firstIn = $mine->where('punch_type', 'in')->sortBy('punch_time')->first();
        $lastOut = $mine->where('punch_type', 'out')->sortByDesc('punch_time')->first();
        $onLeaveToday = Leave::where('employee_id', $myEmployee->id)
            ->where('status', 'approved')
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $today->toDateString())
            ->exists();
        $status = $onLeaveToday ? 'On leave' : ($mine->isEmpty() ? 'Absent' : ($this->isLate($firstIn?->punch_time, $shift) ? 'Late' : 'Present'));

        $myToday = [
            'employee' => $myEmployee,
            'first_in' => $firstIn?->punch_time,
            'last_out' => $lastOut?->punch_time,
            'status' => $status,
        ];

        $monthStart = $today->copy()->startOfMonth();
        $monthPunches = AttendancePunch::where('employee_id', $myEmployee->employee_id)
            ->whereDate('punch_time', '>=', $monthStart)
            ->whereDate('punch_time', '<=', $today)
            ->orderBy('punch_time')
            ->get();
        $lateDays = 0;
        foreach ($monthPunches->groupBy(fn ($p) => Carbon::parse($p->punch_time)->toDateString()) as $dayPunches) {
            $dayFirstIn = $dayPunches->where('punch_type', 'in')->sortBy('punch_time')->first();
            if ($this->isLate($dayFirstIn?->punch_time, $shift)) {
                $lateDays++;
            }
        }

        // Approved leave days inside this month (clipped to the month).
        $leaveDays = 0;
        $monthLeaves = Leave::where('employee_id', $myEmployee->id)
            ->where('status', 'approved')
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $monthStart->toDateString())
            ->get();
        foreach ($monthLeaves as $leave) {
            $from = max($leave->from_date, $monthStart->toDateString());
            $to = min($leave->to_date, $today->toDateString());
            $leaveDays += Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1;
        }

        $myMonth = [
            'present_days' => $monthPunches->map(fn ($p) => Carbon::parse($p->punch_time)->toDateString())->unique()->count(),
            'late_days' => $lateDays,
            'leave_days' => $leaveDays,
        ];

        return ['myToday' => $myToday, 'myMonth' => $myMonth];
    }

    /**
     * Today's attendance over ALL employees: in/out counts, late count
     * (first-in after shift late_time + grace), early-out count
     * (Panel Round 3 — last-out before the shift's min_exit_time, same
     * rule as ReportController::compute()), on-leave count (approved
     * leave covering today), absent = active - present - on-leave.
     */
    protected function todayStats($todayPunches, $activeEmployees, Carbon $today, $defaultShift): array
    {
        $presentIds = $todayPunches->pluck('employee_id')->unique();
        $lateCount = 0;
        $earlyOutCount = 0;

        foreach ($todayPunches->groupBy('employee_id') as $empCode => $dayPunches) {
            $firstIn = $dayPunches->where('punch_type', 'in')->sortBy('punch_time')->first();
            $lastOut = $dayPunches->where('punch_type', 'out')->sortByDesc('punch_time')->first();
            $employee = $activeEmployees->firstWhere('employee_id', $empCode);
            $shift = $employee?->shift ?? $defaultShift;
            if ($this->isLate($firstIn?->punch_time, $shift)) {
                $lateCount++;
            }
            if ($shift && $lastOut && $shift->min_exit_time) {
                $minExit = Carbon::parse($lastOut->punch_time)->copy()->setTimeFromTimeString($shift->min_exit_time);
                if (Carbon::parse($lastOut->punch_time)->lt($minExit)) {
                    $earlyOutCount++;
                }
            }
        }

        $onLeaveCount = Leave::where('status', 'approved')
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $today->toDateString())
            ->distinct('employee_id')
            ->count('employee_id');

        $present = $presentIds->count();
        $absent = max(0, $activeEmployees->count() - $present - $onLeaveCount);

        return [
            'in_count' => $todayPunches->where('punch_type', 'in')->count(),
            'out_count' => $todayPunches->where('punch_type', 'out')->count(),
            'present' => $present,
            'late_count' => $lateCount,
            'early_out' => $earlyOutCount,
            'on_leave' => $onLeaveCount,
            'absent' => $absent,
            'biometric' => $todayPunches->where('source', 'biometric')->count(),
            'mobile' => $todayPunches->where('source', 'mobile')->count(),
            'csv' => $todayPunches->where('source', 'csv_import')->count(),
        ];
    }

    /** True when a first-in time is after the shift's late_time + grace. */
    protected function isLate($firstIn, $shift): bool
    {
        if (! $firstIn || ! $shift || ! $shift->late_time) {
            return false;
        }

        $lateAt = Carbon::parse($shift->late_time)->addMinutes((int) ($shift->grace_minutes ?? 0));

        return Carbon::parse($firstIn)->gt($lateAt);
    }
}
