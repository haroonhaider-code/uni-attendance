<?php
// Yeh file shifts (duty timings) ko manage karti hai — Admin/HR shifts banate, badalte aur delete karte hain; late, early-out, OT aur auto check-out ka hisaab is se jura hai.
namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Shift;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Database\QueryException;
/**
 * Shifts ka CRUD controller — sirf Admin/HR (gate manage-shifts).
 * Har shift mein start/late/min-exit/end waqt, grace minutes, night-shift
 * flag aur auto check-out setting hoti hai. Har change audit-log mein jata hai.
 */
class ShiftController extends Controller
{
    /**
     * Shift ki list dikhata hai — har shift ke saath us par kitne employees
     * hain (withCount), naam ke hisaab se order mein, 20 per page.
     * Sirf Admin/HR (gate manage-shifts). Route: shifts.index.
     */
    public function index()
    {
        Gate::authorize('manage-shifts');

        $shifts = Shift::withCount('employees')->orderBy('name')->paginate(20);

        return view('shifts.index', ['shifts' => $shifts]);
    }
    /**
     * Nayi shift banane ka form dikhata hai. Sirf Admin/HR.
     * Route: shifts.create.
     */
    public function create()
    {
        Gate::authorize('manage-shifts');

        return view('shifts.create');
    }
    /**
     * Nayi shift save karta hai — validateShiftData() se waqt ki tartib check
     * hoti hai; naam duplicate ho to friendly error milta hai.
     * Har change audit-log mein jata hai. Route: shifts.store.
     */
    public function store(Request $request)
    {
        Gate::authorize('manage-shifts');

        $data = $this->validateShiftData($request);

        $data['grace_minutes'] = $data['grace_minutes'] ?? 0;
        $data['is_night_shift'] = $request->boolean('is_night_shift');
        // Auto check-out (Haroon, 2026-12-04): har shift ke liye alag se ON karna hota hai,
        // default OFF hai. Agar grace NULL ho to global grace use hoti hai.
        $data['auto_checkout_enabled'] = $request->boolean('auto_checkout_enabled');
        $data['auto_checkout_grace_minutes'] = $request->input('auto_checkout_grace_minutes') === null
            || $request->input('auto_checkout_grace_minutes') === ''
            ? null
            : (int) $request->input('auto_checkout_grace_minutes');

        try {
            $shift = Shift::create($data);
        } catch (QueryException $e) {
            // unique:shifts,name wali rule sirf check karti hai — do requests ek saath
            // aayein to dono check pass kar leti hain, phir DB ka unique index raw 500
            // de deta hai; is liye yahan pakda gaya hai, friendly error ke saath.
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withInput()->withErrors(['name' => 'A shift with this name already exists.']);
            }
            throw $e;
        }

        AuditLog::record('shift.created', $shift, null, $shift->toArray());

        return redirect()->route('shifts.index')
            ->with('success', 'Shift added.');
    }
    /**
     * Shift ki detail ka alag page nahi hai — seedha edit page par bhej deta hai.
     * Route: shifts.show.
     */
    public function show(Shift $shift)
    {
        Gate::authorize('manage-shifts');

        return redirect()->route('shifts.edit', $shift);
    }
    /**
     * Shift edit karne ka form dikhata hai, saath mein is shift par kitne
     * employees hain (taa ke delete se pehle pata ho). Route: shifts.edit.
     */
    public function edit(Shift $shift)
    {
        Gate::authorize('manage-shifts');

        return view('shifts.edit', [
            'shift' => $shift,
            'employeeCount' => Employee::where('shift_id', $shift->id)->count(),
        ]);
    }
    /**
     * Shift update karta hai — store() jaisi validation; purani values
     * audit-log mein save hoti hain. Route: shifts.update.
     */
    public function update(Request $request, Shift $shift)
    {
        Gate::authorize('manage-shifts');

        $data = $this->validateShiftData($request, $shift);

        $data['grace_minutes'] = $data['grace_minutes'] ?? 0;
        $data['is_night_shift'] = $request->boolean('is_night_shift');
        // Auto check-out (Haroon, 2026-12-04): har shift ke liye alag se ON karna hota hai,
        // default OFF hai. Agar grace NULL ho to global grace use hoti hai.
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
    /**
     * Shift delete karta hai — pehle check karta hai ke is par koi employee
     * na ho aur koi live shift-change request is ko source ya target ke tor
     * par use na kar rahi ho. Route: shifts.destroy.
     */
    public function destroy(Shift $shift)
    {
        Gate::authorize('manage-shifts');

        $count = Employee::where('shift_id', $shift->id)->count();
        if ($count > 0) {
            return back()->withErrors([
                'shift' => "This shift has {$count} employee(s) — move them first. The shift was not deleted.",
            ]);
        }

        // Shift delete nahi ho sakti jab tak woh kisi LIVE shift-change
        // request ki target (to_shift_id) ya source (from_shift_id) ho.
        // Delete karne se request ka to_shift_id NULL ho jata (nullOnDelete)
        // aur approved request kabhi apply na ho pati — us ka koi target hi
        // na bachta.
        // Yahi source par bhi lagta hai: from_shift_id NULL hone se (SET NULL)
        // request bhool jati hai ke employee kis shift se aaya tha.
        // Is liye delete tabhi hoti hai jab koi live request is shift ko
        // source ya target ke tor par use na kar rahi ho.
        // Sirf pending / head_approved / approved (unapplied) requests rokti
        // hain; rejected aur apply ho chuki requests nahi rokti.
        // (Shift par employees hon to woh alag check hai — dekhein oopar.)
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
     * Shift ki shared validation — store() aur update() dono yahi use karte hain.
     * Sirf H:i format check karna kaafi nahi tha: ghalat shift (late, start se
     * pehle; end, start se pehle; min-exit, end ke baad) save ho jati thi aur
     * phir late / early-out / OT ka hisaab kharab ho jata tha — is liye waqt
     * ki tartib bhi check hoti hai.
     *
     * Day shift ki tartib: start < late < end aur start < min_exit <= end.
     * Night shift aadhi raat se guzarti hai, is liye end_time, start_time se
     * chhota ya barabar ho sakta hai — lekin late_time phir bhi start_time ke
     * baad hona chahiye aur start/end barabar nahi ho sakte. Jo waqt H:i format
     * mein na ho, us ki tartib check nahi hoti (format wali rule hi error degi).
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
            // Auto check-out (Haroon, 2026-12-04): har shift ke liye alag se opt-in
            // (default OFF) aur apni grace minutes (NULL ho to Auto Check-Out
            // Settings wali global grace use hoti hai).
            'auto_checkout_enabled' => 'nullable|boolean',
            'auto_checkout_grace_minutes' => 'nullable|integer|min:0|max:180',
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

            if (! $start || ! $late || ! $minExit || ! $end) {
                return;
            }

            if ($start->equalTo($end)) {
                $validator->errors()->add('end_time', 'End time must be different from start time.');
            }
            // Night shift ki late/min-exit aadhi raat ke BAAD bhi ho sakti hai
            // (masalan start 22:00, late 22:30, min-exit 06:00, end 06:00) —
            // purani rule kehti thi late/min-exit, start_time ke baad honi chahiye
            // (usi clock face par), is liye har overnight min-exit reject ho jati
            // thi.
            // Waqt ko start se shuru hone wali timeline par napte hain:
            // start_time ke barabar ya us se pehle wala waqt agli subah
            // (start + 24h) samjha jata hai aur (start, end] ke andar hona chahiye.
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

            // Din ki tartib sirf day shift par lagti hai; night shift jaiz tor par
            // aadhi raat ke baad khatam hoti hai (end <= start).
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

        return $validator->validate();
    }
}
