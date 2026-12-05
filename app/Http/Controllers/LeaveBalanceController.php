<?php
// Yeh file leave balances (chhuttiyon ka hisaab) ko manage karti hai — HR/Admin sirf ENTITLED din badal sakte hain; `used` kabhi haath se nahi badalta, woh sirf leave approve/reject/cancel se badalta hai.
namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveBalance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Carbon;

/**
 * LeaveBalanceController — HR/Admin, employee ki har type (casual / earned /
 * sick) aur saal ki ENTITLED chhuttiyan adjust karte hain.
 *
 * `used` yahan kabhi edit nahi hota — woh sirf LeaveController ke approve /
 * reject / update / cancel se badalta hai, taa ke balance haath se fake na
 * ho sake.
 *
 * Har change audit-log mein record hoti hai.
 */
class LeaveBalanceController extends Controller
{
    /**
     * Saare employees ke leave balances dikhata hai — active aur inactive
     * alag sections mein, diye gaye saal ke liye. GET par koi row nahi banti;
     * jis (employee, type) ki row nahi hai, view us ke liye create form
     * dikhata hai. Sirf Admin/HR (gate view-leave-balances).
     */
    public function index(Request $request)
    {
        // Leave Balances sirf Admin/HR dekh sakte hain — department manager
        // ko yahan se 403 milta hai (gate view-leave-balances Admin/HR only
        // hai).
        // store/update ke liye gate manage-leave-balances chahiye.
        Gate::authorize('view-leave-balances');

        $year = (int) ($request->input('year', Carbon::now()->year));
        if ($year < 2020 || $year > 2100) {
            $year = Carbon::now()->year;
        }

        $user = auth()->user();
        $managedDepartmentId = $user->isDepartmentManager() ? $user->managedDepartmentId() : null;

        // Dono employee lists par 500 rows ki limit hai — pehle har page load
        // par poori list (unbounded get()) aati thi. Totals view ko diye jate
        // hain taa ke list kati hui ho to view woh bata sake, chhup kar aadhi
        // list na dikhaye.
        $activeQuery = Employee::where('is_active', true)
            ->when($managedDepartmentId !== null, fn ($q) => $q->where('department_id', $managedDepartmentId))
            ->when($user->isDepartmentManager() && $managedDepartmentId === null, fn ($q) => $q->whereRaw('1 = 0'))
            ->orderBy('name');
        $activeTotal = (clone $activeQuery)->count();
        $employees = (clone $activeQuery)->limit(500)->get();

        // Inactive (ja chuke) employees ke balances pehle nazar hi nahi aate
        // the — index sirf active staff dikhata tha, is liye kisi leaver ka
        // balance na dekha ja sakta tha na audit ho sakta tha. Ab woh ALAG,
        // saaf label wale section mein dikhte hain (read-only: store/update
        // inactive employee ko ab bhi mana karte hain — yeh rows history hain,
        // live entitlement nahi).
        $inactiveQuery = Employee::where('is_active', false)
            ->when($managedDepartmentId !== null, fn ($q) => $q->where('department_id', $managedDepartmentId))
            ->when($user->isDepartmentManager() && $managedDepartmentId === null, fn ($q) => $q->whereRaw('1 = 0'))
            ->orderBy('name');
        $inactiveTotal = (clone $inactiveQuery)->count();
        $inactiveEmployees = (clone $inactiveQuery)->limit(500)->get();
        $inactiveRows = LeaveBalance::where('year', $year)
            ->whereIn('employee_id', $inactiveEmployees->pluck('id')->all())
            ->get()
            ->groupBy('employee_id')
            ->map(fn ($group) => $group->keyBy('type'));
        $inactiveBalances = [];
        foreach ($inactiveEmployees as $employee) {
            $inactiveBalances[$employee->id] = $inactiveRows->get($employee->id, collect());
        }

        // Pehle har employee ke liye LeaveBalance::forEmployee() chalta tha — har
        // employee par 3 firstOrCreate() WRITES, woh bhi GET request par. Ab poore
        // saal ki aik hi read query hai aur GET par koi write nahi: jis (employee,
        // type) ki row nahi hai, us ki koi row nahi hoti (view us ke liye create
        // form dikhata hai).
        $rows = LeaveBalance::where('year', $year)
            ->whereIn('employee_id', $employees->pluck('id')->all())
            ->get()
            ->groupBy('employee_id')
            ->map(fn ($group) => $group->keyBy('type'));

        $balances = [];
        foreach ($employees as $employee) {
            $balances[$employee->id] = $rows->get($employee->id, collect());
        }

        return view('leave-balances.index', [
            'employees' => $employees,
            'balances' => $balances,
            'inactiveEmployees' => $inactiveEmployees,
            'inactiveBalances' => $inactiveBalances,
            'activeTotal' => $activeTotal,
            'inactiveTotal' => $inactiveTotal,
            'year' => $year,
        ]);
    }

    /**
     * Missing balance row banata hai (POST — index view se, jab kisi employee/type
     * ki row abhi tak nahi hai). Entitlement sirf yahan banti hai, GET par chhup
     * kar kabhi nahi — dekhein index().
     */
    public function store(Request $request)
    {
        Gate::authorize('manage-leave-balances');

        $data = $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'year' => 'required|integer|min:2020|max:2100',
            'type' => 'required|in:casual,earned,sick',
            'entitled' => 'required|numeric|min:0|max:365',
        ]);
        // 'entitled' mein halves (aadhe din) bhi chalte hain — model entitled/used
        // ko float cast karta hai (numeric(8,1)) aur half-day leave 0.5 kharch
        // karti hai, lekin 'integer' validation 15.5 ko reject kar deti thi.
        // 0.5 se bareek (masalan 15.25) ab bhi reject hota hai.
        if (fmod((float) $data['entitled'] * 2, 1) !== 0.0) {
            return back()->withInput()->withErrors([
                'entitled' => 'Entitled days must be a whole or half day (e.g. 15 or 15.5).',
            ]);
        }

        // Deactivated employee ke liye entitlement nahi banti.
        $targetEmployee = Employee::find($data['employee_id']);
        if (! $targetEmployee || ! $targetEmployee->is_active) {
            return back()->withInput()->withErrors([
                'employee_id' => 'This employee is inactive — leave entitlements cannot be set for them.',
            ]);
        }

        // Purana firstOrCreate() race karta tha — do concurrent creates dono miss
        // kar sakte the aur aik DB unique index par mar jata tha. insertOrIgnore()
        // unique index ke muqable mein atomic hai, phir row lock kar ke transaction
        // ke andar update hoti hai, taa ke neeche wala entitled-vs-used guard
        // hamesha `used` ki taaza value dekhe. Is tarah do creates ek saath
        // aayein to bhi aik hi row banti hai.
        $existingBefore = LeaveBalance::where('employee_id', $data['employee_id'])
            ->where('year', $data['year'])->where('type', $data['type'])->first();
        try {
            $balance = DB::transaction(function () use ($data) {
                LeaveBalance::query()->insertOrIgnore([
                    'employee_id' => $data['employee_id'],
                    'year' => $data['year'],
                    'type' => $data['type'],
                    'entitled' => $data['entitled'],
                    'used' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $balance = LeaveBalance::where('employee_id', $data['employee_id'])
                    ->where('year', $data['year'])->where('type', $data['type'])
                    ->lockForUpdate()->firstOrFail();
                // entitled, pehle se use ho chuke dinon se kam kabhi nahi ho sakta —
                // warna remaining balance negative ho jata (masalan used=10 par
                // entitled=5 kar dena). Chhup kar clamp nahi karte, saaf error de
                // kar mana karte hain (dekhein LeaveBalance::remaining(), jo ab 0
                // par clamp nahi karta).
                if ((float) $data['entitled'] < (float) $balance->used) {
                    throw new \InvalidArgumentException("Entitled days ({$data['entitled']}) cannot be below days already used ({$balance->used}) for this employee/type/year.");
                }
                if ((float) $balance->entitled !== (float) $data['entitled']) {
                    $balance->update(['entitled' => $data['entitled']]);
                }

                return $balance->fresh();
            });
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['entitled' => $e->getMessage()]);
        }
        if (! $existingBefore) {
            AuditLog::record('leave-balance.created', $balance, null, $balance->toArray());
        } elseif ((float) $existingBefore->entitled !== (float) $balance->entitled) {
            AuditLog::record('leave-balance.updated', $balance, $existingBefore->toArray(), $balance->toArray());
        }
        // (Row pehle se thi aur entitlement wohi hai: audit karne ko kuch nahi.)

        return redirect()->route('leave-balances.index', ['year' => $data['year']])
            ->with('success', 'Entitlement saved.');
    }
    /**
     * Maujooda balance row ki entitled days badalta hai — halves (0.5) chalte
     * hain, entitled kabhi used se kam nahi ho sakta, aur guard row lock +
     * transaction ke andar chalta hai. Audit-log hota hai.
     */
    public function update(Request $request, LeaveBalance $leaveBalance)
    {
        Gate::authorize('manage-leave-balances');

        $data = $request->validate([
            'entitled' => 'required|numeric|min:0|max:365',
        ]);
        // Halves yahan bhi chalte hain — dekhein store() oopar.
        if (fmod((float) $data['entitled'] * 2, 1) !== 0.0) {
            return back()->withInput()->withErrors([
                'entitled' => 'Entitled days must be a whole or half day (e.g. 15 or 15.5).',
            ]);
        }

        // Deactivated employee ki entitlement nahi badli ja sakti
        // (store() wali rule).
        if ($leaveBalance->employee && ! $leaveBalance->employee->is_active) {
            return back()->withInput()->withErrors([
                'entitled' => 'This employee is inactive — leave entitlements cannot be changed for them.',
            ]);
        }

        // Entitled-vs-used guard ab row lock ke saath transaction ke andar chalta
        // hai, bilkul store() ki tarah — check aur write ke beech mein koi
        // concurrent approval `used` ko oopar nahi dhakel sakta.
        try {
            $old = null;
            $updated = DB::transaction(function () use ($leaveBalance, $data, &$old) {
                $row = LeaveBalance::where('id', $leaveBalance->id)->lockForUpdate()->firstOrFail();
                // Wahi guard, update par bhi — entitled < used mana hai.
                if ((float) $data['entitled'] < (float) $row->used) {
                    throw new \InvalidArgumentException("Entitled days ({$data['entitled']}) cannot be below days already used ({$row->used}) for this employee/type/year.");
                }
                $old = $row->toArray();
                $row->update(['entitled' => $data['entitled']]);

                return $row->fresh();
            });
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['entitled' => $e->getMessage()]);
        }

        AuditLog::record('leave-balance.updated', $updated, $old, $updated->toArray());

        return redirect()->route('leave-balances.index', ['year' => $leaveBalance->year])
            ->with('success', 'Entitlement updated.');
    }
}
