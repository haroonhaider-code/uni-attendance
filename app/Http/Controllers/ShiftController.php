<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Shift;
use App\Services\WorkSchedule;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Database\QueryException;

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

        $data = $this->validateShiftData($request);

        $data['grace_minutes'] = $data['grace_minutes'] ?? 0;
        $data['is_night_shift'] = $request->boolean('is_night_shift');
        // Auto check-out (Haroon, 2026-12-04): opt-in per shift,
        // default OFF. A NULL grace falls back to the global grace.
        $data['auto_checkout_enabled'] = $request->boolean('auto_checkout_enabled');
        $data['auto_checkout_grace_minutes'] = $request->input('auto_checkout_grace_minutes') === null
            || $request->input('auto_checkout_grace_minutes') === ''
            ? null
            : (int) $request->input('auto_checkout_grace_minutes');

        try {
            $shift = Shift::create($data);
        } catch (QueryException $e) {
            // Master Report 10: the unique:shifts,name rule above is
            // check-then-act — a concurrent insert with the same name
            // still trips the DB unique index as a raw 500.
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withInput()->withErrors(['name' => 'A shift with this name already exists.']);
            }
            throw $e;
        }

        AuditLog::record('shift.created', $shift, null, $shift->toArray());

        return redirect()->route('shifts.index')
            ->with('success', 'Shift added.');
    }

    public function show(Shift $shift)
    {
        Gate::authorize('manage-shifts');

        // F14: read-only detail page — pehle show() seedha Edit par
        // bhejta tha, is liye shift ko dekhne ka koi view-only tareeqa
        // nahi tha.
        return view('shifts.show', [
            'shift' => $shift,
            'employeeCount' => Employee::where('shift_id', $shift->id)->count(),
            'employees' => Employee::where('shift_id', $shift->id)->orderBy('name')->paginate(20),
        ]);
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

        $data = $this->validateShiftData($request, $shift);

        $data['grace_minutes'] = $data['grace_minutes'] ?? 0;
        $data['is_night_shift'] = $request->boolean('is_night_shift');
        // Auto check-out (Haroon, 2026-12-04): opt-in per shift,
        // default OFF. A NULL grace falls back to the global grace.
        $data['auto_checkout_enabled'] = $request->boolean('auto_checkout_enabled');
        $data['auto_checkout_grace_minutes'] = $request->input('auto_checkout_grace_minutes') === null
            || $request->input('auto_checkout_grace_minutes') === ''
            ? null
            : (int) $request->input('auto_checkout_grace_minutes');

        $old = $shift->toArray();
        try {
            $shift->update($data);
        } catch (QueryException $e) {
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withInput()->withErrors(['name' => 'A shift with this name already exists.']);
            }
            throw $e;
        }

        AuditLog::record('shift.updated', $shift, $old, $shift->fresh()->toArray());

        return redirect()->route('shifts.index')
            ->with('success', 'Shift updated.');
    }

    public function destroy(Shift $shift)
    {
        Gate::authorize('manage-shifts');

        $count = Employee::where('shift_id', $shift->id)->count();
        if ($count > 0) {
            return back()->withErrors([
                'shift' => "This shift has {$count} employee(s) — move them first. The shift was not deleted.",
            ]);
        }

        // Master Report 8 P0 + Role Testing fix: a shift that is the
        // TARGET of a live shift-change request must not be deleted —
        // deleting it would NULL the request's to_shift_id
        // (nullOnDelete) and leave an approved request that can never
        // apply. The same holds for the SOURCE: deleting a shift that
        // is the from_shift_id of a live request NULLs the source
        // (migration 2026_12_04_000009_fix_shift_change_to_shift_null_on_delete,
        // SET NULL), so the request loses where the employee came
        // from. Block while any pending / head-approved /
        // approved-but-unapplied request names this shift as its
        // target OR its source; rejected and already-applied
        // requests do not block.
        $liveRequestCount = \App\Models\ShiftChangeRequest::where(function ($query) use ($shift) {
            $query->where('to_shift_id', $shift->id)
                ->orWhere('from_shift_id', $shift->id);
        })
            ->whereIn('status', ['pending', 'head_approved', 'approved'])
            ->whereNull('applied_at')
            ->count();
        if ($liveRequestCount > 0) {
            return back()->withErrors([
                'shift' => "This shift is the source or target of {$liveRequestCount} live shift change request(s) — decide or re-file those requests first. The shift was not deleted.",
            ]);
        }

        $old = $shift->toArray();
        $shift->delete();

        AuditLog::record('shift.deleted', $shift, $old, null);

        return redirect()->route('shifts.index')
            ->with('success', 'Shift deleted.');
    }

    /**
     * Shared shift validation (Admin fix, role testing 2026-12-03):
     * the old rules only checked the H:i format, so nonsense shifts
     * (late before start, end before start, min-exit after end) saved
     * fine and then corrupted late / early-out / OT computation.
     *
     * Day shifts must order: start < late < end and
     * start < min_exit <= end. Night shifts span midnight, so end_time
     * may be <= start_time — but late_time must still be after
     * start_time, and start/end must differ. Times that fail the
     * H:i format are left to the format rule (ordering is skipped
     * for them, never double-reported).
     */
    protected function validateShiftData(Request $request, ?Shift $shift = null): array
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:shifts,name' . ($shift ? ',' . $shift->id : ''),
            'start_time' => 'required|date_format:H:i',
            'late_time' => 'required|date_format:H:i',
            'min_exit_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i',
            'grace_minutes' => 'nullable|integer|min:0|max:180',
            'is_night_shift' => 'nullable|boolean',
            // Auto check-out (Haroon, 2026-12-04): per-shift opt-in
            // (default OFF) + its own grace in minutes (NULL = use the
            // global grace from Auto Check-Out Settings).
            'auto_checkout_enabled' => 'nullable|boolean',
            'auto_checkout_grace_minutes' => 'nullable|integer|min:0|max:180',
            // Schedule (2026-12-05): off days teen haalaton mein —
            // 'default' = NULL (Sat+Sun), 'custom' = tick kiye hue
            // din, 'none' = [] (7 din kaam). Rotating pattern par
            // cycle + anchor + off positions zaroori hain.
            'off_days_mode' => 'nullable|in:default,custom,none',
            'off_days' => 'nullable|array',
            'off_days.*' => 'integer|between:1,7',
            'pattern_type' => 'nullable|in:weekly,rotating',
            'rotation_cycle_days' => 'nullable|integer|min:2|max:31|required_if:pattern_type,rotating',
            'rotation_anchor_date' => 'nullable|date|required_if:pattern_type,rotating',
            'rotation_off_positions' => 'nullable|array',
            'rotation_off_positions.*' => 'integer|min:1',
        ]);

        $validator->after(function ($validator) use ($request) {
            $parse = function ($value) {
                try {
                    return $value ? Carbon::createFromFormat('H:i', $value) : null;
                } catch (\Throwable) {
                    return null;
                }
            };

            $start = $parse($request->input('start_time'));
            $late = $parse($request->input('late_time'));
            $minExit = $parse($request->input('min_exit_time'));
            $end = $parse($request->input('end_time'));
            $isNight = $request->boolean('is_night_shift');

            // Rotating: off positions cycle ke andar honi chahiyein
            // (1..cycle) — cycle se bahar ki position kabhi off nahi
            // banegi, is liye form par hi roko (time checks se
            // pehle, taake ghalat time par bhi ye error na chhupe).
            if ($request->input('pattern_type') === 'rotating') {
                $cycle = (int) $request->input('rotation_cycle_days');
                foreach ((array) $request->input('rotation_off_positions', []) as $pos) {
                    if ((int) $pos < 1 || ($cycle > 0 && (int) $pos > $cycle)) {
                        $validator->errors()->add('rotation_off_positions', 'Off positions must be within 1 and the cycle length.');
                        break;
                    }
                }
            }

            if (! $start || ! $late || ! $minExit || ! $end) {
                return;
            }

            if ($start->equalTo($end)) {
                $validator->errors()->add('end_time', 'End time must be different from start time.');
            }
            // Round 3 (Technical P1): a night shift's late/min-exit times
            // may fall AFTER MIDNIGHT (e.g. start 22:00, late 22:30,
            // min-exit 06:00, end 06:00) — the old rule demanded
            // late/min-exit be after start_time on the same clock face,
            // so every overnight min-exit was rejected. Times are
            // compared on a timeline measured from the start: a time at
            // or before start_time is read as next-morning (start + 24h)
            // on a night shift, and must land inside (start, end].
            $minutes = fn ($t) => $t->hour * 60 + $t->minute;
            $startMin = $minutes($start);
            $endMin = $minutes($end);
            $endAfterStart = $endMin <= $startMin ? $endMin + 1440 : $endMin;
            $afterStart = function ($t) use ($minutes, $startMin) {
                $m = $minutes($t);

                return $m <= $startMin ? $m + 1440 : $m;
            };
            if ($isNight) {
                if ($afterStart($late) <= $startMin || $afterStart($late) > $endAfterStart) {
                    $validator->errors()->add('late_time', 'Late time must be after start time and no later than end time (overnight times are allowed for a night shift).');
                }
                if ($afterStart($minExit) <= $startMin || $afterStart($minExit) > $endAfterStart) {
                    $validator->errors()->add('min_exit_time', 'Minimum exit time must be after start time and no later than end time (overnight times are allowed for a night shift).');
                }
            } else {
                if ($late->lessThanOrEqualTo($start)) {
                    $validator->errors()->add('late_time', 'Late time must be after start time.');
                }
                if ($minExit->lessThanOrEqualTo($start)) {
                    $validator->errors()->add('min_exit_time', 'Minimum exit time must be after start time.');
                }
            }

            // Same-day ordering only applies to day shifts; a night
            // shift legitimately ends after midnight (end <= start).
            if (! $isNight) {
                if ($end->lessThanOrEqualTo($start)) {
                    $validator->errors()->add('end_time', 'End time must be after start time (this is not a night shift).');
                }
                if ($late->greaterThanOrEqualTo($end)) {
                    $validator->errors()->add('late_time', 'Late time must be before end time.');
                }
                if ($minExit->greaterThan($end)) {
                    $validator->errors()->add('min_exit_time', 'Minimum exit time cannot be after end time.');
                }
            }
        });

        $data = $validator->validate();

        // Schedule normalise (2026-12-05): form se teen haalatein —
        // 'default' = NULL (Sat+Sun), 'none' = [] (7 din kaam),
        // 'custom' = tick kiye hue din (strings '1'..'7' -> int).
        // Rotating na ho to cycle/anchor/positions NULL (purana
        // rotating data saaf, taake weekly shift par cycle asar na
        // kare). off_days_mode form-only hai, DB mein nahi jata.
        // Mode na bheja ho (purana caller / bina field ke update):
        // off_days mila ho to custom, warna update par stored value
        // rehti hai — bina field ke update kabhi override wipe nahi
        // karta (store par NULL = default).
        $offDaysMode = $request->input('off_days_mode');
        if ($offDaysMode === 'none') {
            $data['off_days'] = [];
        } elseif ($offDaysMode === 'custom') {
            $data['off_days'] = WorkSchedule::normaliseOffDays(
                array_map('intval', (array) $request->input('off_days', []))
            );
        } elseif ($offDaysMode === 'default') {
            $data['off_days'] = null;
        } elseif ($request->has('off_days')) {
            $data['off_days'] = WorkSchedule::normaliseOffDays(
                array_map('intval', (array) $request->input('off_days', []))
            );
        } elseif ($shift) {
            $data['off_days'] = $shift->off_days;
        } else {
            $data['off_days'] = null;
        }
        unset($data['off_days_mode']);
        // Pattern bhi waisa hi: na bheja ho to update par stored
        // pattern/rotation rehta hai, store par weekly.
        $patternInput = $request->input('pattern_type');
        if ($patternInput === null && $shift) {
            $data['pattern_type'] = $shift->pattern_type ?? 'weekly';
            $data['rotation_cycle_days'] = $shift->rotation_cycle_days;
            $data['rotation_anchor_date'] = $shift->rotation_anchor_date;
            $data['rotation_off_positions'] = $shift->rotation_off_positions;
        } else {
            $data['pattern_type'] = $patternInput ?: 'weekly';
            if ($data['pattern_type'] !== 'rotating') {
                $data['rotation_cycle_days'] = null;
                $data['rotation_anchor_date'] = null;
                $data['rotation_off_positions'] = null;
            } else {
                $data['rotation_cycle_days'] = (int) $request->input('rotation_cycle_days');
                $data['rotation_anchor_date'] = $request->input('rotation_anchor_date');
                $positions = array_map('intval', (array) $request->input('rotation_off_positions', []));
                $positions = array_values(array_unique($positions));
                sort($positions);
                $data['rotation_off_positions'] = $positions;
            }
        }

        return $data;
    }
}
