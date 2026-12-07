<?php

namespace App\Http\Controllers;

use App\Models\AttendancePunch;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Shift;
use App\Services\WorkSchedule;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/**
 * SecurityRosterController - guard-admin dashboard (Haroon, voice
 * call 2026-12-06, consolidated scope).
 *
 * EK page: Security department ke guards ki week-by-week duty.
 * Guard-admin (Security Head, department_manager) sab guards ki
 * duty lagata hai - base shift, alternate shift, week-A anchor,
 * weekly off. Regular guard sirf APNI row + APNA duty card dekhta
 * hai, aur shift change ki request purane shift-changes flow se
 * bhejta hai (koi naya flow nahi).
 *
 * Duty status SIRF real data se: aaj ke punches (In baghair Out =
 * on duty) + WorkSchedule (aaj working day hai ya nahi). Punch
 * ke baghair kisi ko on-duty NAHI dikhaya jata.
 *
 * OUT OF SCOPE yahan: overtime, punch corrections, leaves,
 * payroll - ye sab HR/Head ke paas rehta hai, is controller
 * mein in ka koi logic nahi.
 *
 * Sections toggleable hain (duty / info / roster / assign) aur
 * guard-admin ki pasand users.roster_preferences (JSON) mein
 * save hoti hai - reload par wapas aati hai, JS-only hide nahi.
 */
class SecurityRosterController extends Controller
{
    /** Dashboard ke sections - toggle list mein sirf yehi keys allowed hain. */
    public const SECTIONS = ['duty', 'info', 'roster', 'assign'];

    /** Security department (naam se) - null ho to roster empty state dikhata hai. */
    protected function securityDepartment(): ?Department
    {
        return Department::where('name', 'Security')->first();
    }

    protected function authorizeView(): void
    {
        Gate::authorize('view-security-roster');
    }

    protected function authorizeManage(): void
    {
        Gate::authorize('manage-security-roster');
    }

    /**
     * Roster page: week grid + duty cards + today-info + assign forms.
     * ?week=YYYY-MM-DD - us hafte ka Monday; na mile to current week.
     */
    public function index(Request $request)
    {
        $this->authorizeView();

        $user = auth()->user();
        $canManage = $user->can('manage-security-roster');
        // Regular guard (plain employee) sirf apni row dekhta hai.
        // Admin / HR / Security Head sab guards dekhte hain.
        $ownOnly = ! $canManage && ! $user->isHr();
        $today = Carbon::today();
        $tomorrow = $today->copy()->addDay();

        try {
            $weekStart = Carbon::parse($request->query('week'))->startOfWeek();
        } catch (\Throwable) {
            $weekStart = $today->copy()->startOfWeek();
        }
        $weekEnd = $weekStart->copy()->addDays(6);
        $weekDays = [];
        for ($d = $weekStart->copy(); $d->lte($weekEnd); $d->addDay()) {
            $weekDays[] = $d->copy();
        }

        $securityDepartment = $this->securityDepartment();
        $shifts = Shift::orderBy('name')->get();

        if ($securityDepartment === null) {
            return view('security-roster.index', [
                'securityDepartment' => null,
                'guards' => collect(),
                'shifts' => $shifts,
                'weekDays' => $weekDays,
                'weekStart' => $weekStart,
                'weekEnd' => $weekEnd,
                'prevWeek' => $weekStart->copy()->subWeek(),
                'nextWeek' => $weekStart->copy()->addWeek(),
                'today' => $today,
                'roster' => [],
                'dutyOn' => [],
                'dutyOff' => [],
                'info' => null,
                'canManage' => $canManage,
                'ownOnly' => $ownOnly,
                'noLinkedEmployee' => false,
                'visibleSections' => self::SECTIONS,
                'offModes' => [],
            ]);
        }

        $guards = Employee::with(['shift', 'alternateShift'])
            ->where('department_id', $securityDepartment->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        // Regular guard: sirf apna record - kisi aur guard ki row,
        // duty card ya info nazar nahi aati.
        $noLinkedEmployee = false;
        if ($ownOnly) {
            $viewerEmployee = $user->employee;
            if ($viewerEmployee === null) {
                $guards = collect();
                $noLinkedEmployee = true;
            } else {
                $guards = $guards->where('id', (int) $viewerEmployee->id)->values();
            }
        }

        // Holidays ek dafa load - week grid + today/tomorrow checks
        // sab isi list se (har guard par alag query nahi).
        $rangeStart = $weekStart->lt($today) ? $weekStart : $today;
        $rangeEnd = $weekEnd->gt($tomorrow) ? $weekEnd : $tomorrow;
        $holidays = Holiday::datesBetween($rangeStart->toDateString(), $rangeEnd->toDateString());

        // Week grid: har guard x har din - cell mein effective shift
        // (alternate week ho to alternate shift) ya Off/Holiday.
        $roster = [];
        foreach ($guards as $guard) {
            foreach ($weekDays as $day) {
                $kind = WorkSchedule::dayKind($guard, $day, $holidays);
                $roster[$guard->id][$day->toDateString()] = [
                    'kind' => $kind,
                    'shift' => $kind === 'working' ? WorkSchedule::effectiveShiftFor($guard, $day) : null,
                ];
            }
        }

        // Duty cards (aaj) + today-info - dono controller mein
        // real punches + WorkSchedule se bante hain, view sirf
        // dikhata hai.
        [$dutyOn, $dutyOff] = $this->buildDutyCards($guards, $today, $holidays);
        $info = $ownOnly ? null : $this->buildInfo($guards, $dutyOn, $dutyOff, $today, $tomorrow, $holidays);

        // Assign form ke liye har guard ka off-days mode
        // (default = NULL, none = [], custom = list).
        $offModes = [];
        foreach ($guards as $guard) {
            $offModes[$guard->id] = $guard->off_days === null
                ? 'default'
                : (empty($guard->off_days) ? 'none' : 'custom');
        }

        return view('security-roster.index', [
            'securityDepartment' => $securityDepartment,
            'guards' => $guards,
            'shifts' => $shifts,
            'weekDays' => $weekDays,
            'weekStart' => $weekStart,
            'weekEnd' => $weekEnd,
            'prevWeek' => $weekStart->copy()->subWeek(),
            'nextWeek' => $weekStart->copy()->addWeek(),
            'today' => $today,
            'roster' => $roster,
            'dutyOn' => $dutyOn,
            'dutyOff' => $dutyOff,
            'info' => $info,
            'canManage' => $canManage,
            'ownOnly' => $ownOnly,
            'noLinkedEmployee' => $noLinkedEmployee,
            'visibleSections' => $ownOnly ? ['duty', 'roster'] : $this->visibleSections(),
            'offModes' => $offModes,
        ]);
    }

    /**
     * Guard-admin ki section pasand (users.roster_preferences JSON).
     * Na mile to sab sections visible (default).
     */
    protected function visibleSections(): array
    {
        $saved = auth()->user()->roster_preferences['security_roster_sections'] ?? null;
        if (! is_array($saved)) {
            return self::SECTIONS;
        }

        return array_values(array_intersect(self::SECTIONS, $saved));
    }

    /**
     * Guard-admin ek guard ki assignment save karta hai: base
     * shift, alternate shift, week-A anchor, weekly off override.
     * Sirf Security department ke guard par - kisi aur department
     * ka employee mile to 403 (route-model binding se bhi).
     */
    public function updateAssignment(Request $request, Employee $employee)
    {
        $this->authorizeManage();

        $securityDepartment = $this->securityDepartment();
        if ($securityDepartment === null || (int) $employee->department_id !== (int) $securityDepartment->id) {
            abort(403, 'You can only assign Security department guards.');
        }

        $data = $request->validate([
            'shift_id' => 'nullable|exists:shifts,id',
            'alternate_shift_id' => 'nullable|exists:shifts,id',
            'rotation_anchor_date' => 'nullable|date',
            'off_days_mode' => 'nullable|in:default,custom,none',
            'off_days' => 'nullable|array',
            'off_days.*' => 'integer|between:1,7',
        ]);

        // C3 audit (Haroon, 2026-12-06): roster assignment badalna
        // ek security-sensitive tabdeeli hai (kis guard ki duty kab
        // hai) - purani + nayi value audit log mein, warna baad mein
        // pata hi nahi chalta ke duty kisne badli thi.
        $old = $employee->only(['shift_id', 'alternate_shift_id', 'rotation_anchor_date', 'off_days']);

        $employee->shift_id = $data['shift_id'] ?? null;
        $employee->alternate_shift_id = $data['alternate_shift_id'] ?? null;
        $employee->rotation_anchor_date = $data['rotation_anchor_date'] ?? null;
        // Teen-state off-days rule - EmployeeController::
        // normaliseOffDaysInput jaisa (woh protected hai, is liye
        // yahan WorkSchedule::normaliseOffDays se wohi rule likha
        // hai): default = NULL, none = [], custom = chune hue din.
        $employee->off_days = $this->normaliseOffDaysInput($request, $employee->off_days);
        $employee->save();

        AuditLog::record('security_roster.assignment_updated', $employee, $old, $employee->fresh()->only(['shift_id', 'alternate_shift_id', 'rotation_anchor_date', 'off_days']));

        return redirect()
            ->route('security-roster.index', ['week' => $request->input('week')])
            ->with('success', 'Roster assignment updated for '.$employee->name.'.');
    }

    /**
     * Section toggles save karo (guard-admin only). Unchecked
     * sections bheje hi nahi jate - is liye missing = hidden.
     * users.roster_preferences fillable NAHI hai (role jaisa) -
     * sirf explicit assignment se set hota hai.
     */
    public function updatePreferences(Request $request)
    {
        $this->authorizeManage();

        $data = $request->validate([
            'sections' => 'nullable|array',
            'sections.*' => 'in:duty,info,roster,assign',
        ]);

        $user = auth()->user();
        $prefs = is_array($user->roster_preferences) ? $user->roster_preferences : [];
        // C3 audit (Haroon, 2026-12-06): section toggles bhi roster
        // ki tabdeeli hain - kaunsi section kisne chhupayi/dikhayi.
        $oldSections = $prefs['security_roster_sections'] ?? null;
        $prefs['security_roster_sections'] = array_values($data['sections'] ?? []);
        $user->roster_preferences = $prefs;
        $user->save();

        AuditLog::record('security_roster.preferences_updated', $user, ['security_roster_sections' => $oldSections], ['security_roster_sections' => $prefs['security_roster_sections']]);

        return back()->with('success', 'Dashboard sections updated.');
    }

    /**
     * Aaj ke duty cards: ON DUTY = aaj In punch hai aur Out abhi
     * tak nahi (aur aaj working day hai). Baaki sab OFF DUTY, wajah
     * ke saath: 'Off day' / 'Holiday' / 'Not yet' (working day,
     * punch abhi nahi) / 'Out - left at HH:MM'.
     *
     * Night-shift carry-over: raat ki duty aadhi raat se guzarti
     * hai - kal shaam 8 baje In kar ke abhi tak Out na kiya ho to
     * guard abhi duty par hai, chahe aaj ka punch abhi na ho.
     * Sirf night effective shift par, sirf kal dopahar ke baad ka In.
     *
     * Har tile mein duty_label bhi: aaj ki effective shift ke
     * start/end times (neeche card mein dikhte hain).
     *
     * @return array{0: array, 1: array} [onDuty tiles, offDuty tiles]
     */
    protected function buildDutyCards($guards, Carbon $today, $holidays): array
    {
        // Aaj ke punches ek query mein (DashboardController jaisa
        // whereBetween - date(punch_time) index nahi torta).
        // AttendancePunch.employee_id STRING code hai ('7044'),
        // is liye groupBy bhi usi code par.
        $todayPunches = AttendancePunch::whereBetween('punch_time', [$today->copy()->startOfDay(), $today->copy()->endOfDay()])
            ->orderBy('punch_time')
            ->get()
            ->groupBy('employee_id');

        $on = [];
        $off = [];
        foreach ($guards as $guard) {
            $effectiveToday = WorkSchedule::effectiveShiftFor($guard, $today);
            $dutyLabel = $this->dutyLabelFor($guard, $today, $effectiveToday, $holidays);
            $dayPunches = $todayPunches->get($guard->employee_id, collect());
            $last = $dayPunches->sortBy('punch_time')->last();

            if (! WorkSchedule::isWorkingDay($guard, $today, $holidays)) {
                $reason = WorkSchedule::isHoliday($today, $holidays) ? 'Holiday' : 'Off day';
                $off[] = ['employee' => $guard, 'status' => 'off', 'reason' => $reason, 'duty_label' => $dutyLabel];
                continue;
            }

            if ($last && $last->punch_type === 'in') {
                $on[] = ['employee' => $guard, 'status' => 'on', 'reason' => 'In at '.Carbon::parse($last->punch_time)->format('g:i A'), 'duty_label' => $dutyLabel];
                continue;
            }

            if ($last && $last->punch_type === 'out') {
                $off[] = ['employee' => $guard, 'status' => 'off', 'reason' => 'Out - left at '.Carbon::parse($last->punch_time)->format('g:i A'), 'duty_label' => $dutyLabel];
                continue;
            }

            // Aaj koi punch nahi - night shift ho to kal shaam ka In
            // check karo (carry-over, upar dekho).
            $carriedIn = $this->carriedNightIn($guard, $effectiveToday, $today);
            if ($carriedIn !== null) {
                $on[] = ['employee' => $guard, 'status' => 'on', 'reason' => 'In since '.Carbon::parse($carriedIn)->format('g:i A').' yesterday', 'duty_label' => $dutyLabel];
                continue;
            }

            $off[] = ['employee' => $guard, 'status' => 'off', 'reason' => 'Not yet', 'duty_label' => $dutyLabel];
        }

        return [$on, $off];
    }

    /**
     * Kal shaam ka In jo abhi tak Out nahi hua - sirf night
     * effective shift par. Null = koi carry-over nahi.
     */
    protected function carriedNightIn(Employee $guard, ?Shift $effectiveToday, Carbon $today): ?string
    {
        if (! $effectiveToday || ! ($effectiveToday->is_night_shift ?? false)) {
            return null;
        }
        $lastBeforeToday = AttendancePunch::where('employee_id', $guard->employee_id)
            ->where('punch_time', '<', $today->copy()->startOfDay())
            ->orderByDesc('punch_time')
            ->first();
        if ($lastBeforeToday === null || $lastBeforeToday->punch_type !== 'in') {
            return null;
        }
        // Kal dopahar 12 ke baad ka In hi kal shaam ki duty ka hai -
        // us se purana In kisi purani duty ka hissa hai.
        if (Carbon::parse($lastBeforeToday->punch_time)->lt($today->copy()->subDay()->setTime(12, 0, 0))) {
            return null;
        }

        return (string) $lastBeforeToday->punch_time;
    }

    /**
     * Tile ke neeche wali line: aaj ki effective shift ke times.
     * Night shift ka end agle din subah hota hai - '(tomorrow)'
     * saaf likha jata hai. Off day / holiday / no shift par
     * honest 'Off today' / 'Holiday today' / 'No shift assigned'.
     */
    protected function dutyLabelFor(Employee $guard, Carbon $today, ?Shift $shift, $holidays): string
    {
        if (WorkSchedule::isHoliday($today, $holidays)) {
            return 'Holiday today';
        }
        if (! WorkSchedule::isWorkingDay($guard, $today, $holidays)) {
            return 'Off today';
        }
        if ($shift === null || ! $shift->start_time || ! $shift->end_time) {
            return 'No shift assigned';
        }
        $start = Carbon::createFromFormat('H:i', $shift->start_time)->format('g:i A');
        $end = Carbon::createFromFormat('H:i', $shift->end_time)->format('g:i A');
        $label = 'Duty '.$start.' – '.$end;
        if ($shift->is_night_shift ?? false) {
            $label .= ' (tomorrow)';
        }

        return $label;
    }

    /**
     * 'Today at a Glance' extras - sab real data se, controller
     * mein compute: on/off counts, per-shift counts, duty-end
     * times, aaj off kaun, kal raat ki duty kis ki, late /
     * missing-punch alert.
     */
    protected function buildInfo($guards, array $dutyOn, array $dutyOff, Carbon $today, Carbon $tomorrow, $holidays): array
    {
        $dayCount = 0;
        $nightCount = 0;
        $offToday = [];
        $nightTomorrow = [];
        $late = [];
        $missing = [];

        $todayPunches = AttendancePunch::whereBetween('punch_time', [$today->copy()->startOfDay(), $today->copy()->endOfDay()])
            ->orderBy('punch_time')
            ->get()
            ->groupBy('employee_id');

        foreach ($guards as $guard) {
            $effectiveToday = WorkSchedule::effectiveShiftFor($guard, $today);
            if (WorkSchedule::isWorkingDay($guard, $today, $holidays)) {
                if ($effectiveToday && ($effectiveToday->is_night_shift ?? false)) {
                    $nightCount++;
                } else {
                    $dayCount++;
                }
            }

            // Aaj off: off-duty tiles mein 'Off day' / 'Holiday' wale.
            foreach ($dutyOff as $tile) {
                if ($tile['employee']->id === $guard->id && in_array($tile['reason'], ['Off day', 'Holiday'], true)) {
                    $offToday[] = $guard;
                }
            }

            // Kal raat ki duty: kal working day ho aur effective
            // shift night ho.
            $effectiveTomorrow = WorkSchedule::effectiveShiftFor($guard, $tomorrow);
            if ($effectiveTomorrow && ($effectiveTomorrow->is_night_shift ?? false)
                && WorkSchedule::isWorkingDay($guard, $tomorrow, $holidays)) {
                $nightTomorrow[] = ['employee' => $guard, 'shift' => $effectiveTomorrow];
            }

            // Late / missing - sirf aaj working day ho to.
            if (! WorkSchedule::isWorkingDay($guard, $today, $holidays)) {
                continue;
            }
            $dayPunches = $todayPunches->get($guard->employee_id, collect());
            $firstIn = $dayPunches->where('punch_type', 'in')->sortBy('punch_time')->first();
            if ($firstIn && $effectiveToday && WorkSchedule::isLate($firstIn->punch_time, $effectiveToday, $today)) {
                // H-9: "kitne minute late" wahi threshold se jo
                // isLate() ne use kiya (shift-day anchored).
                $lateAt = WorkSchedule::lateThreshold($effectiveToday, $today) ?? Carbon::parse($firstIn->punch_time)->copy()
                    ->setTimeFromTimeString($effectiveToday->late_time)
                    ->addMinutes((int) ($effectiveToday->grace_minutes ?? 0));
                $mins = $lateAt->diffInMinutes(Carbon::parse($firstIn->punch_time));
                $late[] = ['employee' => $guard, 'detail' => 'In at '.Carbon::parse($firstIn->punch_time)->format('g:i A').' - '.$mins.' min late'];
                continue;
            }
            if ($dayPunches->isEmpty() && $effectiveToday && $effectiveToday->start_time
                && Carbon::now()->gte($today->copy()->setTimeFromTimeString($effectiveToday->start_time))) {
                $missing[] = ['employee' => $guard, 'detail' => 'No punch yet - shift started '.Carbon::createFromFormat('H:i', $effectiveToday->start_time)->format('g:i A')];
            }
        }

        // Duty-end times: sirf on-duty guards, shift-day end se
        // (night shift ka end agle din subah - WorkSchedule ka rule).
        // Missed check-out alert (Haroon, 2026-12-06): shift end ho
        // gaya, Out punch abhi tak nahi - auto check-out time par
        // bhi Out na ho to yehi alert batata hai.
        $dutyEnds = [];
        $missingCheckout = [];
        foreach ($dutyOn as $tile) {
            $guard = $tile['employee'];
            $shift = WorkSchedule::effectiveShiftFor($guard, $today);
            $end = WorkSchedule::shiftDayEnd($today, $shift);
            if ($end === null) {
                continue;
            }
            $endLabel = $end->format('g:i A').(($shift->is_night_shift ?? false) ? ' (tomorrow)' : '');
            $dutyEnds[] = [
                'employee' => $guard,
                'ends_at' => $end,
                'label' => $endLabel,
            ];
            if (Carbon::now()->gt($end)) {
                $missingCheckout[] = ['employee' => $guard, 'detail' => 'No check-out - shift ended '.$endLabel];
            }
        }
        usort($dutyEnds, fn ($a, $b) => $a['ends_at'] <=> $b['ends_at']);

        return [
            'onCount' => count($dutyOn),
            'offCount' => count($dutyOff),
            'dayCount' => $dayCount,
            'nightCount' => $nightCount,
            'dutyEnds' => $dutyEnds,
            'offToday' => $offToday,
            'nightTomorrow' => $nightTomorrow,
            'late' => $late,
            'missing' => $missing,
            'missingCheckout' => $missingCheckout,
        ];
    }

    /**
     * Off-days teen-state rule (EmployeeController::
     * normaliseOffDaysInput jaisa - woh protected hai, is liye
     * yahan wohi rule dobara likha hai, logic ek jaisa).
     */
    protected function normaliseOffDaysInput(Request $request, $keep = null): ?array
    {
        $mode = $request->input('off_days_mode');
        if ($mode === 'none') {
            return [];
        }
        if ($mode === 'custom') {
            return WorkSchedule::normaliseOffDays(array_map('intval', (array) $request->input('off_days', [])));
        }
        if ($mode === 'default') {
            return null;
        }
        if ($request->has('off_days')) {
            return WorkSchedule::normaliseOffDays(array_map('intval', (array) $request->input('off_days', [])));
        }

        return $keep !== null ? WorkSchedule::normaliseOffDays((array) $keep) : null;
    }
}
