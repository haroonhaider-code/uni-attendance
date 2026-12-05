<?php
// Yeh file year-end leave encashment ko manage karti hai — OPTIONAL, default OFF; sirf closed saal ki settlement Paid mark hoti hai, balance kabhi nahi badalta aur koi auto-pay nahi hoti.
namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveEncashment;
use App\Models\LeaveEncashmentSetting;
use App\Services\LeaveEncashmentCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Carbon;

/**
 * Year-End Leave Encashment (Haroon, 2026-12-04) — OPTIONAL, default OFF hai.
 *
 * Default rule (wahi rehta hai): casual/sick saal ke end par lapse ho jati
 * hain, earned max 5 carry hoti hai, koi encashment nahi. Yeh controller
 * sirf us ke oopar opt-in layer jodta hai; LeaveBalance ki rows ko kabhi
 * nahi chhoota.
 *
 * - index(): encashment REPORT — balances + us saal ki setting se live
 *   calculate hoti hai, kabhi store nahi hoti, kabhi auto-pay nahi hoti.
 *   Admin/HR sab ko dekhte hain; Department Head sirf apni department
 *   (read-only); plain employee (ya IT login) sirf APNI row (read-only).
 *   Setting OFF ho to page default-rule notice dikhata hai aur koi amount
 *   nazar nahi aati. (OFF ho to report khaali rehti hai.)
 * - settings()/updateSettings(): sirf Admin + HR (gate
 *   manage-leave-encashment). Har change audit-log mein jati hai.
 * - markPaid()/markUnpaid(): sirf Admin + HR, aik waqt mein aik
 *   employee/type, haath se. Paid mark karna sirf leave_encashments ki row
 *   likhta hai (payment marker + snapshot) — balance kabhi nahi badalta,
 *   khud payment kabhi nahi karta, aur audit-log hota hai. Koi bulk-pay
 *   nahi, koi auto-pay nahi, koi cron nahi.
 */
class LeaveEncashmentController extends Controller
{
    /**
     * Encashment REPORT dikhata hai — balances + us saal ki setting se live
     * calculate hoti hai, kabhi store nahi hoti. Admin/HR sab ko dekhte hain;
     * Department Head sirf apni department (read-only); plain employee / IT
     * sirf apni row (read-only). Setting OFF ho to koi amount nahi dikhti.
     */
    public function index(Request $request)
    {
        Gate::authorize('view-leave-encashment');

        $year = (int) ($request->input('year', Carbon::now()->year));
        if ($year < 2020 || $year > 2100) {
            $year = Carbon::now()->year;
        }

        $user = auth()->user();
        $employeeIds = null;
        $scopeNote = null;

        if ($user->isDepartmentManager()) {
        // Department Head: sirf apni department, read-only.
            $employeeIds = $user->departmentEmployeeIds();
            $scopeNote = 'Showing your department only (read-only).';
        } elseif (! $user->isAdmin() && ! $user->isHr()) {
            // Plain employee / IT login: sirf apni row, read-only.
            // actorEmployeeId() use hota hai (linked id, warna email se match
            // hone wali record), hydrated $user->employee_id kabhi nahi —
            // warna unlinked owner ko koi row hi nazar na aati.
            // (Actor id 0 ho to khaali list milti hai — fail closed.)
            $actorId = $this->actorEmployeeId();
            $employeeIds = $actorId > 0 ? [$actorId] : [];
            $scopeNote = 'Showing only your own encashment (read-only). Ask Admin/HR if your record is not linked.';
        }

        $report = LeaveEncashmentCalculator::report($year, $employeeIds);
        $setting = LeaveEncashmentSetting::effectiveFor($year);

        return view('leave-encashment.index', [
            'report' => $report,
            'setting' => $setting,
            'year' => $year,
            'scopeNote' => $scopeNote,
        ]);
    }

    /** Year-End Settings ka form (sirf Admin + HR). */
    public function settings(Request $request)
    {
        Gate::authorize('manage-leave-encashment');

        $year = (int) ($request->input('year', Carbon::now()->year));
        if ($year < 2020 || $year > 2100) {
            $year = Carbon::now()->year;
        }

        return view('leave-encashment.settings', [
            'setting' => LeaveEncashmentSetting::effectiveFor($year),
            'year' => $year,
        ]);
    }

    /**
     * Us saal ki encashment setting save karta hai — ON karne ke liye kam se
     * kam aik type aur per-day rate zaroori hai. Har change audit-log mein
     * jati hai.
     */
    public function updateSettings(Request $request)
    {
        Gate::authorize('manage-leave-encashment');

        $data = $request->validate([
            'year' => 'required|integer|min:2020|max:2100',
            'is_enabled' => 'nullable|boolean',
            'encashable_types' => 'nullable|array',
            'encashable_types.*' => 'in:casual,earned,sick',
            'max_encashable_days' => 'required|numeric|min:0|max:365',
            'rate_per_day' => 'nullable|numeric|min:0|max:999999.99',
        ]);
        if (fmod((float) $data['max_encashable_days'] * 2, 1) !== 0.0) {
            return back()->withInput()->withErrors([
                'max_encashable_days' => 'Max encashable days must be a whole or half day (e.g. 5 or 5.5).',
            ]);
        }

        $enabled = (bool) ($data['is_enabled'] ?? false);
        $types = array_values(array_unique($data['encashable_types'] ?? []));
        if ($enabled && $types === []) {
            return back()->withInput()->withErrors([
                'encashable_types' => 'Pick at least one encashable leave type (earned is the default) before turning encashment ON.',
            ]);
        }
        if (! $enabled) {
            // OFF ho to stored types/rate agli dafa ke liye rehte hain, lekin
            // report khaali rehti hai aur koi amount kabhi show ya pay nahi hoti.
            $types = $types === [] ? LeaveEncashmentSetting::DEFAULT_TYPES : $types;
        }
        if ($enabled && $data['rate_per_day'] === null) {
            return back()->withInput()->withErrors([
                'rate_per_day' => 'Enter the per-day encashment rate (Rs) before turning encashment ON — it is never guessed from salary.',
            ]);
        }

        $old = LeaveEncashmentSetting::forYear((int) $data['year']);
        $oldValues = $old?->toArray();

        $setting = LeaveEncashmentSetting::updateOrCreate(
            ['year' => (int) $data['year']],
            [
                'is_enabled' => $enabled,
                'encashable_types' => $types,
                'max_encashable_days' => (float) $data['max_encashable_days'],
                'rate_per_day' => $data['rate_per_day'] !== null ? (float) $data['rate_per_day'] : null,
            ]
        );

        AuditLog::record('leave-encashment.settings.updated', $setting, $oldValues, $setting->fresh()->toArray());

        return redirect()->route('year-end-encashment.index', ['year' => $setting->year])
            ->with('success', $enabled
                ? 'Encashment is ON for '.$setting->year.'. This only enables the report — nothing is paid automatically.'
                : 'Encashment is OFF for '.$setting->year.'. Default year-end rule applies (casual/sick lapse, earned carries max 5).');
    }

    /**
     * AIK employee/type ko haath se Paid mark karta hai — closed-year guard,
     * inactive se mana, self-decision block, transaction + row lock.
     * Balance nahi badalta; sirf payment marker + snapshot likhta hai.
     */
    public function markPaid(Request $request)
    {
        Gate::authorize('manage-leave-encashment');

        $data = $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'year' => 'required|integer|min:2020|max:2100',
            'type' => 'required|in:casual,earned,sick',
        ]);

        // Koi apni encashment khud Paid mark nahi karta — leaves / OT wali
        // self-decision rule.
        // Row ka employee_id actor ke resolved employee id se compare hota hai
        // (linked users.employee_id, warna email se match hone wali record).
        // Doosra admin/HR mark karta hai.
        if ($this->actorEmployeeId() > 0 && $this->actorEmployeeId() === (int) $data['employee_id']) {
            abort(403, 'You cannot mark your own encashment Paid — ask another admin or HR to mark it.');
        }

        // Closed-year guard — encashment sirf CLOSED saal ki YEAR-END
        // settlement hai. Purana guard sirf calendar year compare karta tha
        // ($year >= now()->year), is liye current year ko 1 January rollover
        // ke baad bhi mana kar deta tha: test LeaveBalance::rolloverYear(2026,
        // 2027) call kar ke Dec 2026 mein 2026 ko Paid mark karta hai, aur
        // guard use errors ke saath wapas bhej deta tha — assertRedirect() phir
        // bhi pass ho jata tha (back() bhi redirect hai) jab ke
        // leave_encashments khaali rehti thi.
        // Calendar year akele nahi bata sakta ke settlement ready hai ya nahi;
        // rollover hi use settle karta hai. Is liye guard ab rollover par
        // key karta hai (isYearSettled() neeche): guzra saal settled hai, aane
        // wala saal kabhi nahi, aur current year sirf tab settled hai jab
        // rolloverYear() us ke liye chal chuka ho.
        // (Us ka footprint woh next-year LeaveBalance row hai jo rollover
        // kholta hai — woh row na ho to saal abhi in progress hai.)
        // Rollover ke baghair current year ab bhi mana hai, bilkul pehle ki
        // tarah — December past-year corrections ke liye hi rehta hai jab tak
        // rollover na chale.
        $year = (int) $data['year'];
        if (! $this->isYearSettled($year, (int) $data['employee_id'], $data['type'])) {
            return back()->withErrors(['encashment' => $year > Carbon::now()->year
                ? 'Encashment for '.$year.' cannot be marked Paid yet — that year is in the future.'
                : 'Encashment for '.$year.' cannot be marked Paid yet — the year is still in progress. Mark Paid only once the year has closed and the 1 January rollover has run.']);
        }

        // Inactive (ja chuke) employee ki encashment Paid mark nahi ho sakti —
        // un ke paas koi encashable din nahi hote (report unhein pehle hi
        // exclude karti hai).
        $targetEmployee = Employee::find((int) $data['employee_id']);
        if (! $targetEmployee || ! $targetEmployee->is_active) {
            return back()->withErrors(['encashment' => 'This employee is inactive — their encashment cannot be marked Paid.']);
        }

        // Encashment us saal ke liye ON honi chahiye, rate set ho — warna Paid
        // mark karne ko kuch lawful nahi hai.
        if (! LeaveEncashmentSetting::isEnabledFor((int) $data['year'])) {
            return back()->withErrors(['encashment' => 'Encashment is OFF for '.$data['year'].' — turn it ON in Year-End Settings first.']);
        }

        $report = LeaveEncashmentCalculator::report((int) $data['year'], [(int) $data['employee_id']]);
        $row = collect($report['rows'])->first(
            fn ($r) => $r['type'] === $data['type'] && (int) $r['employee']->id === (int) $data['employee_id']
        );
        if (! $row || $row['encashable_days'] <= 0) {
            return back()->withErrors(['encashment' => 'No encashable days for this employee/type/year — nothing to mark Paid.']);
        }
        if ($row['rate_per_day'] === null || $row['amount'] === null) {
            return back()->withErrors(['encashment' => 'No per-day rate is set for '.$data['year'].' — set the rate in Year-End Settings first.']);
        }
        if ($row['status'] === 'paid') {
            return back()->withErrors(['encashment' => 'This encashment is already marked Paid.']);
        }

        // Marking ke waqt report ke figures ka snapshot lo. LeaveBalance ko
        // yahan kabhi nahi chhoota — earned carry poori granted rehti hai.
        // Write + audit AIK transaction mein hote hain, encashment row par row
        // lock ke peeche — do admins aik hi row ko aik saath Paid mark karte to
        // dono oopar wala 'already paid' check pass kar lete aur dono likh
        // dete, is liye audit trail mein aik payment ke do mark-paid events
        // aate. Lock unhein serialise karta hai aur status andar dobara
        // check hoti hai.
        return DB::transaction(function () use ($data, $row) {
            $existing = LeaveEncashment::where('employee_id', $data['employee_id'])
                ->where('year', $data['year'])->where('type', $data['type'])->lockForUpdate()->first();
            $oldValues = $existing?->toArray();
            if ($existing && $existing->status === 'paid') {
                return back()->withErrors(['encashment' => 'This encashment was just marked Paid by someone else.']);
            }

            // 'status' / 'paid_by' / 'paid_at' mass-assignable NAHI hain —
            // updateOrCreate() unhein chhup kar drop kar deta aur 'unpaid' row
            // save kar ke Paid report karta.
            // Is liye pehle firstOrCreate() sirf fillable snapshot ke saath,
            // phir explicit assignment + save.
            $encashment = LeaveEncashment::firstOrCreate(
                ['employee_id' => $data['employee_id'], 'year' => $data['year'], 'type' => $data['type']],
                [
                    'encashable_days' => $row['encashable_days'],
                    'rate_per_day' => $row['rate_per_day'],
                    'amount' => $row['amount'],
                ]
            );
            $encashment->encashable_days = $row['encashable_days'];
            $encashment->rate_per_day = $row['rate_per_day'];
            $encashment->amount = $row['amount'];
            $encashment->status = 'paid';
            $encashment->paid_by = auth()->id();
            $encashment->paid_at = now();
            $encashment->save();

            AuditLog::record('leave-encashment.marked-paid', $encashment, $oldValues, $encashment->fresh()->toArray());

            $employee = Employee::find($data['employee_id']);

            return back()->with('success', 'Marked Paid: '.($employee?->name ?? 'Employee').' — '.$row['encashable_days'].' '.$data['type'].' day(s), Rs '.number_format($row['amount'], 2).'. Balances were not changed.');
        });
    }

    /**
     * AIK employee/type ko wapas Unpaid mark karta hai — markPaid() wale hi
     * guards, self-decision block, transaction + row lock. Koi paisa move
     * nahi hota — sirf payment marker theek hota hai.
     */
    public function markUnpaid(Request $request)
    {
        Gate::authorize('manage-leave-encashment');

        $data = $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'year' => 'required|integer|min:2020|max:2100',
            'type' => 'required|in:casual,earned,sick',
        ]);

        // Koi apna Paid marker khud undo nahi karta — markPaid() wali
        // self-decision rule.
        // Admin/HR apna Paid marker khud undo kare to woh payment record khud
        // decide kar raha hota. Doosra admin/HR wapas mark karta hai.
        // (Yeh rule markPaid() aur markUnpaid() dono par lagti hai.)
        if ($this->actorEmployeeId() > 0 && $this->actorEmployeeId() === (int) $data['employee_id']) {
            abort(403, 'You cannot mark your own encashment Unpaid — ask another admin or HR to undo it.');
        }

        // markUnpaid() ko markPaid() wale HI guards milte hain — closed-year
        // guard (dekhein isYearSettled(): settled sirf tab jab us saal ka
        // rollover chal chuka ho), inactive-employee se mana, aur encashment
        // enabled + rate checks.
        // Aik saal ka Paid marker undo karna jo kabhi lawfully payable hi nahi
        // tha, back door se mumkin nahi hona chahiye.
        // (Dono taraf aik hi guards hon to koi raasta khula nahi rehta.)
        $year = (int) $data['year'];
        if (! $this->isYearSettled($year, (int) $data['employee_id'], $data['type'])) {
            return back()->withErrors(['encashment' => $year > Carbon::now()->year
                ? 'Encashment for '.$year.' cannot be changed yet — that year is in the future.'
                : 'Encashment for '.$year.' cannot be changed yet — the year is still in progress. Only a closed year (after the 1 January rollover) may be marked.']);
        }
        $targetEmployee = Employee::find((int) $data['employee_id']);
        if (! $targetEmployee || ! $targetEmployee->is_active) {
            return back()->withErrors(['encashment' => 'This employee is inactive — their encashment cannot be changed.']);
        }
        if (! LeaveEncashmentSetting::isEnabledFor((int) $data['year'])) {
            return back()->withErrors(['encashment' => 'Encashment is OFF for '.$data['year'].' — turn it ON in Year-End Settings first.']);
        }
        $setting = LeaveEncashmentSetting::effectiveFor((int) $data['year']);
        if (($setting['rate_per_day'] ?? null) === null) {
            return back()->withErrors(['encashment' => 'No per-day rate is set for '.$data['year'].' — set the rate in Year-End Settings first.']);
        }

            // markPaid() wali transaction + lock — do admins aik hi Paid marker
            // ko aik saath undo karte to dono oopar wala 'is paid' check pass
            // kar lete aur dono likh dete, is liye audit trail mein aik undo ke
            // do mark-unpaid events aate. Lock unhein serialise karta hai aur
            // status andar dobara check hoti hai.
        return DB::transaction(function () use ($data) {
            $encashment = LeaveEncashment::where('employee_id', $data['employee_id'])
                ->where('year', $data['year'])->where('type', $data['type'])->lockForUpdate()->first();
            if (! $encashment || $encashment->status !== 'paid') {
                return back()->withErrors(['encashment' => 'This encashment is not marked Paid — nothing to undo.']);
            }

            $oldValues = $encashment->toArray();
            // 'status' / 'paid_by' / 'paid_at' mass-assignable NAHI hain —
            // update([...]) unhein chhup kar drop kar deta aur row Paid rehti.
            // Explicit assignment.
            $encashment->status = 'unpaid';
            $encashment->paid_by = null;
            $encashment->paid_at = null;
            $encashment->save();

            AuditLog::record('leave-encashment.marked-unpaid', $encashment, $oldValues, $encashment->fresh()->toArray());

            return back()->with('success', 'Marked back to Unpaid. No money was moved by this app — this only corrects the payment marker.');
        });
    }

    /**
     * Kya us saal ki encashment settlement Paid / Unpaid mark karne ke liye
     * ready hai?
     *
     * - Guzra saal settled hai.
     * - Aane wala saal kabhi settled nahi hai.
     * - Current year sirf tab settled hai jab us ka year-end rollover chal
     *   chuka ho.
     * LeaveBalance::rolloverYear($year, $year + 1) har employee/type ke liye
     * next-year LeaveBalance row kholta hai (tab bhi jab kuch carry na ho),
     * is liye is employee/type ki ($year + 1) row hi rollover ka footprint
     * hai — aisi row na ho to saal abhi in progress hai aur us ke figures
     * final nahi hain. Purana calendar-only check ($year >= is saal)
     * rollover ke baad bhi current year ko mana kar deta tha, jab ke
     * mark-paid test (aur asal year-end flow) yahi sequence use karta hai:
     * pehle rollover, phir mark Paid.
     */
    protected function isYearSettled(int $year, int $employeeId, string $type): bool
    {
        $currentYear = Carbon::now()->year;
        if ($year < $currentYear) {
            return true;
        }
        if ($year > $currentYear) {
            return false;
        }

        return LeaveBalance::where('employee_id', $employeeId)
            ->where('year', $year + 1)
            ->where('type', $type)
            ->exists();
    }

    /**
     * Kaun act kar raha hai — bilkul waisa hi resolve hota hai jaisa
     * LeaveController::actorEmployeeId() mein hai:
     * pehle linked users.employee_id (taaza DB read, hydrated model nahi),
     * warna woh employee record jis ki email login ki email se match kare.
     * Jis login ka na link ho na matching record, use 0 milta hai aur woh
     * kuch own nahi karta (fail closed).
     * (0 ka matlab hai "koi employee nahi" — is se koi list nahi khulti.)
     */
    protected function actorEmployeeId(): int
    {
        $linked = (int) (\Illuminate\Support\Facades\DB::table('users')->where('id', auth()->id())->value('employee_id') ?? 0);
        if ($linked > 0) {
            return $linked;
        }

        $email = auth()->user()?->email;

        return $email
            ? (int) (Employee::where('email', $email)->value('id') ?? 0)
            : 0;
    }
}
