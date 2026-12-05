<?php
// Chhuttiyon (holidays) ka calendar — leave aur monthly report ke working days se jura hai.
namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Holiday;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Database\QueryException;

/**
 * HolidayController — HR Fix (Team A, 2026-12-03). Chhuttiyon ke calendar
 * (date + naam) ka simple admin/HR CRUD. Chhuttiyan non-working days hoti hain:
 * leave ke working-day count aur monthly report ke working/absent days se
 * nikal di jati hain. Har tabdeeli audit hoti hai.
 * Dekhna har login user ke liye hai; banana/badlana/hatana sirf Admin/HR ka kaam hai.
 */
class HolidayController extends Controller
{
    /**
     * Chhuttiyon ki list dikhata hai (saal ke hisab se) — dekhna har login user ke liye hai.
     */
    public function index(Request $request)
    {
        // Pehle employee holiday calendar dekh hi nahi sakte the — index par
        // manage-holidays (Admin/HR) lagta tha. Ab har login user dekh sakta hai;
        // banana/badlana/hatana abhi bhi manage-holidays mangta hai.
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

    /**
     * Nayi chhutti banane ka form dikhata hai.
     */
    public function create()
    {
        Gate::authorize('manage-holidays');

        return view('holidays.create');
    }

    /**
     * Nayi chhutti banata hai — aik date par aik hi chhutti ho sakti hai.
     */
    public function store(Request $request)
    {
        Gate::authorize('manage-holidays');

        // Date ko unique check se PEHLE Y-m-d mein laya jata hai: unique:holidays,date
        // rule kacchi input string ko saved Y-m-d se milata tha — kisi aur format ki
        // date rule se guzar jati thi aur DB unique index par 500 kha kar girti thi.
        // Na samajh mein aane wali value waise hi chhor di jati hai taake neeche
        // wala `date` rule usay aam tareeqe se fail kare.
        // Yeh normalisation store() aur update() dono mein hai.
        // Ek hi date par do chhuttiyan kabhi nahi ban sakti.
        if ($request->filled('date')) {
            try {
                $request->merge(['date' => Carbon::parse($request->input('date'))->toDateString()]);
            } catch (\Throwable $e) {
                // Kacchi value waise hi chhor dein: validate() usay `date` rule se fail kar dega.
            }
        }

        $data = $request->validate([
            'date' => 'required|date|unique:holidays,date',
            'name' => 'required|string|max:255',
        ]);

        try {
            $holiday = Holiday::create($data);
        } catch (QueryException $e) {
            // Unique rule pehle check karta hai, phir save — beech mein koi aur wahi date
            // daal de to database ka unique index rokta hai; usay 500 ki bajaye seedha
            // duplicate error dikhaya jata hai (wahi pattern jo OT/punch controllers mein hai).
            // Aik date par aik hi chhutti ho sakti hai.
            // Yeh check is liye hai taake user ko samajh mein aane wala message mile.
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withInput()->withErrors(['date' => 'A holiday already exists on this date.']);
            }
            throw $e;
        }

        AuditLog::record('holiday.created', $holiday, null, $holiday->toArray());

        return redirect()->route('holidays.index', ['year' => Carbon::parse($data['date'])->year])
            ->with('success', 'Holiday added.');
    }

    /**
     * Chhutti edit karne ka form dikhata hai.
     */
    public function edit(Holiday $holiday)
    {
        Gate::authorize('manage-holidays');

        return view('holidays.edit', ['holiday' => $holiday]);
    }

    /**
     * Chhutti ki date/naam badalta hai — date Y-m-d mein karke unique check hota hai.
     */
    public function update(Request $request, Holiday $holiday)
    {
        Gate::authorize('manage-holidays');

        // Wahi Y-m-d normalisation jo store() mein hai,
        // unique check se pehle (dekhein store()).
        if ($request->filled('date')) {
            try {
                $request->merge(['date' => Carbon::parse($request->input('date'))->toDateString()]);
            } catch (\Throwable $e) {
                // Kacchi value waise hi chhor dein: validate() usay `date` rule se fail kar dega.
            }
        }

        $data = $request->validate([
            'date' => ['required', 'date', Rule::unique('holidays', 'date')->ignore($holiday->id)],
            'name' => 'required|string|max:255',
        ]);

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

        return redirect()->route('holidays.index', ['year' => Carbon::parse($data['date'])->year])
            ->with('success', 'Holiday updated.');
    }

    /**
     * Chhutti delete karta hai — istemal shuda chhutti sirf confirm karke delete hoti hai.
     */
    public function destroy(Request $request, Holiday $holiday)
    {
        Gate::authorize('manage-holidays');

        // Aisi chhutti hatana jo approved leaves (aur pichli reports) istemal kar chuki hon,
        // pichle working-day / absent counts badal deta hai, jab ke kharch hue balance days
        // waise hi rehte hain — history aur balance phir aik dosre se nahi milte.
        // History ko chup chaap na badlein: is date par kitni approved leaves hain, gin lein;
        // guzri hui date ko pichli reports mein istemal hua samjha jaye. Agar koi istemal ho
        // aur confirm na kiya gaya ho to mana kar dein aur counts ke saath wapas bhejein —
        // phir index view aik dafa confirm karne ka step deta hai.
        // Confirm ke baghair delete kabhi nahi hota jab chhutti istemal ho chuki ho.
        // Yeh hifazat is liye hai taake purani reports aur balance mein farq na aaye.
        $date = Carbon::parse($holiday->date)->toDateString();
        $approvedLeaveCount = \App\Models\Leave::where('status', 'approved')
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
                        . '. Deleting it will change past working-day / absent counts, while the balance days those leaves consumed stay as they were. Delete it only if you are sure — use the confirmation shown on the holidays page.',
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
        // Istemal shuda chhutti confirm karke delete ho to audit mein yeh saaf likha jaye —
        // counts ke saath, sirf "deleted" nahi.
        // Taake baad mein pata chale ke delete jaan boojh kar confirm karke kiya gaya tha.
        if ($used) {
            AuditLog::record('holiday.deleted_used', $holiday, $old, [
                'approved_leaves_covering_date' => $approvedLeaveCount,
                'date_was_in_past_reports' => $isPast,
                'note' => 'Holiday was already used by approved leaves / past reports; deletion was explicitly confirmed. Past working-day counts change; consumed balance days are unchanged.',
            ]);
        }

        return redirect()->route('holidays.index', ['year' => Carbon::parse($old['date'])->year])
            ->with('success', 'Holiday deleted.'
                . ($used ? ' Warning: it had already been used by ' . $approvedLeaveCount . ' approved leave(s)' . ($isPast ? ' and past reports' : '') . ' — past working-day counts will change.' : ''));
    }
}
