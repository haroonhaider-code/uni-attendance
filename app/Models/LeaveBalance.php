<?php

// Yeh file: ek employee ka ek saal ka leave balance — kis type ki kitni chhutti
// mili (entitled) aur kitni use hui (used). Leave se judi hai: approved leave
// yahan se din kaat-ti hai. Saal ke end ka rollover aur pro-rata entitlement
// bhi yahan hai.

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * LeaveBalance — ek employee, ek saal, ek leave type ka balance.
 * entitled = mili hui chhutti, used = use ki hui; remaining = entitled - used.
 */
class LeaveBalance extends Model
{
    protected $fillable = [
        'employee_id',
        'year',
        'type',
        'entitled',
        'used',
    ];

    // Float, integer nahi — half-day leave 0.5 din use karti hai, is liye
    // `used` mein aadhe din aane chahiye. PostgreSQL columns numeric(8,1)
    // hain; SQLite INTEGER-affinity column mein 0.5 ko REAL ki tarah store
    // karta hai.
    protected $casts = [
        'employee_id' => 'integer',
        'year' => 'integer',
        'entitled' => 'float',
        'used' => 'float',
    ];

    /** Har leave type ki default saalana entitlement (din mein). */
    public const DEFAULT_ENTITLEMENT = [
        'casual' => 15,
        'earned' => 10,
        'sick' => 10,
    ];

    /**
     * SAAL KE END KA LEAVE RULE (documented default).
     * rolloverYear() isay lagata hai (dekhein `php artisan leave:year-rollover`):
     * - Casual: unused din saal ke end par LAPSE ho jate hain — kuch carry nahi hota.
     * - Earned: unused din CARRY FORWARD hote hain, zyada se zyada EARNED_CARRY_MAX din.
     * - Sick: unused din saal ke end par LAPSE ho jate hain.
     * Agle saal ki entitlement (shayad pro-rated) default + earned carry hoti
     * hai. Default mein koi encashment NAHI hai — unused din kabhi pay nahi
     * kiye jate, sirf lapse ya carry hote hain jaisa upar likha hai.
     *
     * OPTIONAL ENCASHMENT (2026-12-04): Admin/HR ek saal ke liye Year-End
     * Settings mein encashment ON kar sakta hai (default OFF). ON ho to
     * LeaveEncashmentCalculator 5-din carry se UPAR wale unused earned din
     * encashable batata hai (capped, HR/Admin ki likhi hui rate par) aur
     * HR/Admin haath se payment mark karte hain. Yeh is rule ko kabhi nahi
     * badalta: upar wala carry phir bhi poora milta hai, aur neeche wala
     * rolloverYear() is se bilkul untouched rehta hai — encashment se koi
     * balance row kabhi likhi, ghataayi ya pay nahi hoti.
     */
    public const EARNED_CARRY_MAX = 5;

    /**
     * PRO-RATA RULE: saal ke beech mein join karne wale employee ko joining
     * wale saal ke liye pro-rated entitlement milti hai — default din x
     * (saal mein bache hue mahine / 12), joining wala mahina bhi gin kar,
     * nearest half day par round, minimum 0.5. December mein join karna =
     * default ka 1/12 — masalan casual 15 x 1/12 = 1.25, nearest half day
     * par round = 1.5 din (earned/sick 10 x 1/12 = 0.83, round = 1.0).
     * Baad wale saalon mein poora default milta hai. Joining date file mein
     * na ho to poora default (purana behaviour).
     */
    public static function proRatedEntitlement(Employee $employee, string $type, int $year): float
    {
        $default = (float) (static::DEFAULT_ENTITLEMENT[$type] ?? 0);
        $joining = $employee->joining_date;
        if (! $joining) {
            return $default;
        }
        $joiningYear = (int) $joining->format('Y');
        // Jo employee abhi join hi nahi hua, us ki us saal ki entitlement
        // ZERO hai. Purana code joining year alag hone par hamesha POORA
        // default de deta tha — joining se PEHLE wale saalon ke liye bhi —
        // is liye rollover un employees ke liye poori 15/10/10 rows khol deta
        // tha jo abhi join hi nahi hue the, aur un ke khilaf approve ki gayi
        // leave aise din kha sakti thi jo kabhi the hi nahi.
        if ($joiningYear > $year) {
            return 0.0;
        }
        if ($joiningYear !== $year) {
            return $default;
        }
        $monthsRemaining = 13 - (int) $joining->format('n');
        $prorated = round($default * $monthsRemaining / 12 * 2) / 2;

        return max(0.5, $prorated);
    }

    /**
     * Saal ke end ka rollover: $fromYear band karta hai aur $toYear har
     * employee ke liye kholta hai (upar YEAR-END LEAVE RULE dekhein). Summary
     * return karta hai ['employees' => n, 'earned_carried' => kul carry din,
     * 'skipped_carries' => n] — carry TAB SKIP hoti hai (gin li jati hai,
     * kabhi double nahi lagti) jab agle saal ki row ki entitled ab plain base
     * na rahi ho (masalan HR ne haath se adjust kar di ho); rollover dobara
     * chalane se wahi carry do dafa kabhi nahi lagti.
     * Idempotent-ish: dobara chalane par carry sirf us agle saal ki row mein
     * lagti hai jis ki entitled abhi bhi plain default hai.
     *
     * Poora rollover EK transaction mein chalta hai, har balance row par lock
     * lagakar jo woh parhta hai, taake beech mein aane wali concurrent approval
     * unused computation aur carry ke darmiyan na ghus sake. Dec->Jan wali
     * PENDING leaves ka bhi khayal rakha jata hai: PENDING leave se reserve
     * hue din carry compute karne se pehle unused dinon se minus hote hain —
     * warna carry aise din de deti jo pending leave abhi khane wali hai.
     *
     * - Inactive employees bhi INCLUDE hote hain (un ka earned carry bhi
     *   khola jata hai — January mein reactivate hone wale employee ka carry
     *   bina record ke kho nahi jana chahiye). Purana code inhen poora skip
     *   kar deta tha.
     * - Agle saal ki row HAMESHA kholi jati hai, us employee/type ke liye bhi
     *   jis ki $fromYear row na ho (purana `if (! $old) continue;` inhen
     *   skip kar deta tha, jo is docblock se hi takrata tha — naye hire ki
     *   pehle saal ki rows sirf lazily banti thin). Un ke liye kuch carry
     *   nahi hota, lekin row maujood hoti hai. EXCEPTION: jo employee $toYear
     *   ke BAAD join karta hai, us ki koi row nahi khulti — unhen kholna us
     *   saal ki entitlement invent karna hota jis mein woh employed hi nahi tha.
     * - Pending leaves har employee ke liye EK dafa fetch hoti hain (har type
     *   ke liye alag nahi), aur loaded Employee row ensureFor() ko pass hoti
     *   hai, har type ke liye naye find() ki bajaye.
     * - Pending-reservation subtraction yahan UNDO nahi hoti: agar reserve
     *   karne wali pending leave baad mein REJECT hoti hai (ya pending cancel
     *   se din free hote hain), to us se dabaya gaya carry
     *   restoreCarryAfterRejection() se wapas milta hai (LeaveController
     *   reject()/cancel() se call hota hai) — neeche woh method dekhein. Us
     *   ke baghair employee hamesha ke liye earned din kho deta.
     * - Band hua saal is method se FREEZE nahi hota: rollover ke BAAD approve
     *   hone wali Dec->Jan pending leave ke December din phir bhi band
     *   $fromYear balance ki `used` mein likhe jate hain (upar wali reservation
     *   se arithmetically consistent). Band saal freeze hone chahiye ya nahi,
     *   yeh Haroon ka faisla hai — jab tak woh rule na de, yeh jaan-boojh
     *   kar aise hi rehta hai.
     */
    public static function rolloverYear(int $fromYear, int $toYear): array
    {
        // Ulta ya barabar saal pair seedha refuse kar diya jata hai. NON-ADJACENT
        // pair (masalan 2026 -> 2029) ek transaction ke andar saal-dar-saal roll
        // hota hai (2026->2027, 2027->2028, 2028->2029), taake kisi saal ka carry
        // kabhi skip na ho aur beech wale saalon ki rows bina khole na reh
        // jayein — purana code sirf aakhri saal ki rows kholta tha aur gap ke
        // paar seedha carry kar deta tha.
        if ($toYear <= $fromYear) {
            throw new \InvalidArgumentException("Rollover needs a later year: {$fromYear} → {$toYear}.");
        }
        return \Illuminate\Support\Facades\DB::transaction(function () use ($fromYear, $toYear) {
            $total = ['employees' => 0, 'earned_carried' => 0.0, 'skipped_carries' => 0];
            for ($year = $fromYear; $year < $toYear; $year++) {
                $step = static::rolloverPair($year, $year + 1);
                $total['employees'] = max($total['employees'], $step['employees']);
                $total['earned_carried'] += $step['earned_carried'];
                $total['skipped_carries'] += $step['skipped_carries'];
            }

            return $total;
        });
    }

    /**
     * Ek adjacent-year rollover step (fromYear -> fromYear + 1).
     * rolloverYear() se range ke har saal ke liye ek dafa call hota hai;
     * kabhi seedha non-adjacent pair se call na karein.
     */
    protected static function rolloverPair(int $fromYear, int $toYear): array
    {
            $carried = 0.0;
            $skipped = 0;
            $count = 0;
            foreach (Employee::get() as $employee) {
                // Agle saal ki rows kabhi us employee ke liye na kholein jo
                // $toYear ke BAAD join karta hai — purana loop un ke liye
                // poora 15/10/10 set khol deta tha (proRatedEntitlement
                // mismatched joining year par poora default deta tha), aur
                // us saal ki entitlement invent kar deta tha jis mein woh
                // employed hi nahi tha. (Joining year $toYear ke BARABAR ho
                // to rows phir bhi khulti hain, proRatedEntitlement() ki
                // pro-rated base ke saath.)
                $joiningYear = $employee->joining_date ? (int) $employee->joining_date->format('Y') : null;
                if ($joiningYear !== null && $joiningYear > $toYear) {
                    continue;
                }
                $count++;
                // Har employee ke liye pending leaves EK dafa (har type ke
                // liye nahi): $fromYear se overlap karne wali har pending
                // leave, neeche memory mein type ke hisab se group ki jati hai.
                // head_approved leave bhi pending ki tarah hi apne din
                // reserve karti hai — woh carry ko tab tak dabati hai jab
                // tak final faisla na ho (wahi rule jo pendingDays() mein
                // LeaveController mein aur neeche restoreCarryAfterRejection()
                // mein hai, jo head_approved ko pehle se gin rahe the; yeh
                // wahid reservation jagah thi jo nahi gin rahi thi).
                $pendingByType = [];
                foreach (Leave::where('employee_id', $employee->id)
                    ->whereIn('status', ['pending', 'head_approved'])
                    ->where('from_date', '<=', $fromYear.'-12-31')
                    ->where('to_date', '>=', $fromYear.'-01-01')->get() as $pending) {
                    $pendingByType[$pending->type][] = $pending;
                }
                foreach (array_keys(static::DEFAULT_ENTITLEMENT) as $type) {
                    // Agle saal ki row hamesha kholein (default / pro-rated
                    // entitlement), chahe kuch carry na ho aur chahe $fromYear
                    // ki row na ho — naye saal mein day one se approve karne
                    // ke liye balances hone chahiye.
                    $next = static::ensureFor($employee->id, $type, $toYear, $employee);
                    $old = static::where('employee_id', $employee->id)
                        ->where('year', $fromYear)->where('type', $type)
                        ->lockForUpdate()->first();
                    if (! $old) {
                        continue;
                    }
                    // Band hone wale saal mein PENDING leaves se reserve hue
                    // din (har leave ka sirf $fromYear wala hissa — Dec->Jan
                    // leave apne December din yahan reserve karti hai aur
                    // January din naye saal mein, kabhi sab ek saal mein nahi).
                    // Approve hue din pehle se `used` mein hain.
                    $reserved = 0.0;
                    foreach ($pendingByType[$type] ?? [] as $pending) {
                        $reserved += static::workingDaysInYear($pending->from_date, $pending->to_date, (bool) $pending->half_day, $fromYear, $employee);
                    }
                    $unused = max(0.0, (float) $old->entitled - (float) $old->used - $reserved);
                    $carry = $type === 'earned' ? min($unused, (float) static::EARNED_CARRY_MAX) : 0.0;
                    if ($carry <= 0) {
                        continue;
                    }
                    $base = static::proRatedEntitlement($employee, $type, $toYear);
                    // Agli saal ki row par lock lagakar entitled == base check
                    // se pehle dobara parhein — beech mein aane wali concurrent
                    // hand-edit (ya doosra rollover) warna carry ko do dafa
                    // stack kar sakti thi.
                    $next = static::where('employee_id', $employee->id)
                        ->where('year', $toYear)->where('type', $type)
                        ->lockForUpdate()->first() ?? $next;
                    // Carry sirf ek dafa lagti hai: entitled == base ka matlab
                    // hai abhi tak nahi lagi.
                    if ((float) $next->entitled === $base) {
                        $next->update(['entitled' => $base + $carry]);
                        $carried += $carry;
                    } else {
                        // Dobara run / hand-adjusted row: carry skip ki jati
                        // hai, gin li jati hai aur report hoti hai — kabhi
                        // double nahi lagti, kabhi chup-chap kho nahi jati.
                        $skipped++;
                    }
                }
            }

            return ['employees' => $count, 'earned_carried' => $carried, 'skipped_carries' => $skipped];
    }

    /**
     * Reject / cancel ki gayi pending leave se khoya hua earned carry wapas
     * laata hai.
     *
     * rolloverYear() carry compute karne se pehle PENDING leaves se reserve
     * hue din unused dinon se minus karta hai. Agar woh pending leave baad
     * mein REJECT ho jaye (ya pending rehte cancel ho), to din kabhi kharch
     * hi nahi hue — lekin carry pehle se kam ho chuka tha aur koi usay dobara
     * nahi dekhta tha, is liye employee hamesha ke liye earned din kho deta tha.
     *
     * Leave ka status reject/cancel mein flip hone KE BAAD call karein (taake
     * woh pending reservation mein na gini jaye): ($employeeId, 'earned',
     * $fromYear) ka carry live rows se dobara compute karke $toYear row ko
     * us tak top-up karta hai. Sirf EARNED type carry karta hai, is liye
     * doosre types no-op hain. Sirf tab chalta hai jab rollover ho chuka ho
     * ($toYear row maujood ho); haath se kam ki gayi $toYear row (entitled
     * base se neeche) ko kabhi nahi chherta.
     */
    public static function restoreCarryAfterRejection(int $employeeId, string $type, int $fromYear): void
    {
        if ($type !== 'earned') {
            return;
        }
        $toYear = $fromYear + 1;
        $next = static::where('employee_id', $employeeId)
            ->where('year', $toYear)->where('type', $type)->first();
        if (! $next) {
            return;
        }
        $employee = Employee::find($employeeId);
        if (! $employee) {
            return;
        }
        $base = static::proRatedEntitlement($employee, $type, $toYear);
        if ((float) $next->entitled < $base) {
            return;
        }
        $appliedCarry = (float) $next->entitled - $base;
        $old = static::where('employee_id', $employeeId)
            ->where('year', $fromYear)->where('type', $type)->first();
        if (! $old) {
            return;
        }
        $reserved = 0.0;
        // Two-step approval (2026-12-04): head_approved leave bhi pending
        // ki tarah hi apne din reserve karti hai — woh carry ko tab tak
        // dabati hai jab tak final faisla na ho.
        foreach (Leave::where('employee_id', $employeeId)
            ->whereIn('status', ['pending', 'head_approved'])->where('type', $type)
            ->where('from_date', '<=', $fromYear.'-12-31')
            ->where('to_date', '>=', $fromYear.'-01-01')->get() as $pending) {
            $reserved += static::workingDaysInYear($pending->from_date, $pending->to_date, (bool) $pending->half_day, $fromYear, $employee);
        }
        $unused = max(0.0, (float) $old->entitled - (float) $old->used - $reserved);
        $recomputedCarry = min($unused, (float) static::EARNED_CARRY_MAX);
        if ($recomputedCarry > $appliedCarry) {
            $next->update(['entitled' => $base + $recomputedCarry]);
        }
    }

    /**
     * Working days of a leave that fall inside one calendar year.
     * Schedule (2026-12-05): employee diya ho to uske APNE
     * schedule se gino (WorkSchedule — off days, holiday,
     * joining date) — Security staff ka Saturday working day
     * hai, regular staff ka nahi. Employee na diya ho to purana
     * Mon-Fri rule (backward compatibility, koi caller toota nahi).
     * Half-day is a single day: 0.5 in that day's year, 0 on a
     * weekend/holiday/off day.
     */
    protected static function workingDaysInYear($from, $to, bool $halfDay, int $year, ?Employee $employee = null): float
    {
        if ($employee) {
            return \App\Services\WorkSchedule::workingDaysByYear($employee, $from, $to, $halfDay)[$year] ?? 0.0;
        }
        $start = \Illuminate\Support\Carbon::parse($from);
        $end = \Illuminate\Support\Carbon::parse($to);
        $holidays = Holiday::datesBetween($start->toDateString(), $end->toDateString());
        if ($halfDay) {
            return ($start->year === $year && $start->dayOfWeekIso <= 5 && ! $holidays->contains($start->toDateString())) ? 0.5 : 0.0;
        }
        $days = 0;
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            if ($d->year === $year && $d->dayOfWeekIso <= 5 && ! $holidays->contains($d->toDateString())) {
                $days++;
            }
        }

        return (float) $days;
    }

    /** Is employee ka record. */
    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Is type/saal ke liye bache hue din.
     *
     * Yeh jaan-boojh kar 0 par clamp NAHI karta. Negative value ka matlab hai
     * `used`, `entitled` se aage nikal gaya hai (purana data, ya entitled-vs-used
     * guard aane se pehle balance kam kar diya gaya tha) — yeh data-integrity
     * ka signal hai aur NAZAR aana chahiye (balances page par negative remaining,
     * aur LeaveController mein fail hone wala balance check), 0 ke peeche
     * chupaya nahi jana chahiye. LeaveBalanceController::store/update mein
     * entitled-vs-used guard pehle se used dinon se neeche koi nayi entitlement
     * refuse karta hai, is liye negative remaining sirf purane data se aa sakta
     * hai — aur HR ko usay dekh kar fix karna hai.
     */
    public function remaining(): float
    {
        return (float) $this->entitled - (float) $this->used;
    }

    /**
     * Ek employee/type/saal ke bache hue din. Pehle default row bana leta hai
     * agar na ho, taake callers ko kabhi null balance na mile.
     */
    public static function remainingFor(int $employeeId, string $type, ?int $year = null): float
    {
        return static::ensureFor($employeeId, $type, $year ?? now()->year)->remaining();
    }

    /**
     * Ek employee/saal ki teeno type rows, type se key ki hui.
     *
     * READ-ONLY lookup — yeh kabhi WRITE nahi karta. Pehle yeh har type ke
     * liye ensureFor() call karta tha (3 firstOrCreate/insertOrIgnore writes)
     * leaves/create aur har role dashboard se, is liye GET balance rows bana
     * deta tha. Jin callers ko rows maujood chahiye, woh explicit creation
     * paths use karte hain: LeaveBalance::ensureFor() (approve/store balance
     * moves), LeaveBalanceController::store (POST create) aur year rollover.
     * Yahan missing row ka matlab sirf "abhi koi balance nahi" hai — views
     * usay 0 / "—" dikhati hain.
     */
    public static function forEmployee(int $employeeId, ?int $year = null)
    {
        // GET /leaves/create?employee_id=<kuch bhi>: aise employee id ke liye
        // kabhi balance rows na banayein jo maujood hi nahi — woh GET par DB
        // write thi aur 500 (FK violation) deti thi. Na-maloom employee =
        // wahi teeno keys wali shape jo known employee ki hoti hai jis ki koi
        // row na ho (teeno types maujood, null) — kabhi key-less khaali
        // collection nahi, warna aane wala $balances['casual'] access 500
        // deta hai.
        if (! Employee::where('id', $employeeId)->exists()) {
            return collect([
                'casual' => null,
                'earned' => null,
                'sick' => null,
            ]);
        }
        $year = $year ?? now()->year;

        $rows = static::where('employee_id', $employeeId)
            ->where('year', $year)
            ->get()
            ->keyBy('type');
        // Views $balances['casual'] / ['earned'] / ['sick'] parhti hain — Collection
        // par offsetGet() missing type ke liye "Undefined array key" THROW karta
        // hai, is liye sirf casual balance row wala employee (ya koi balance row
        // na hone wala) poora apply form 500 kar deta tha. Ab har type key
        // hamesha maujood hai (missing = null, phir bhi read-only — is se koi
        // row nahi banti). Callers null entry ko ?? null / ->get() se 0 dikhate
        // hain, is liye jin employees ki teeno rows pehle se hain un ke liye
        // kuch nahi badalta.
        foreach (array_keys(static::DEFAULT_ENTITLEMENT) as $type) {
            if (! $rows->has($type)) {
                $rows[$type] = null;
            }
        }

        return $rows;
    }

    /**
     * Default entitlement wali ek balance row laata hai ya banata hai.
     *
     * Na-maloom $type pehle `?? 0` se guzar kar insert par raw DB enum
     * QueryException se marta tha. Ab database ko chhune se pehle clear
     * InvalidArgumentException se fail hota hai.
     */
    public static function ensureFor(int $employeeId, string $type, ?int $year = null, ?Employee $employee = null): self
    {
        if (! array_key_exists($type, static::DEFAULT_ENTITLEMENT)) {
            throw new \InvalidArgumentException("Unknown leave type '{$type}'. Expected one of: ".implode(', ', array_keys(static::DEFAULT_ENTITLEMENT)).'.');
        }

        $year = $year ?? now()->year;
        // Saal ke beech mein join karne wale ko joining wale saal ke liye
        // poora default nahi, pro-rated entitlement milti hai.
        $entitled = static::DEFAULT_ENTITLEMENT[$type];
        // Jo employee maujood hi nahi, us ke liye insert chup-chap drop ho
        // jata tha (insertOrIgnore + FK) aur phir bare ModelNotFoundException
        // aata tha jis mein id ka zikr hi nahi tha. Ab id ka naam le kar
        // jaldi fail hota hai. Jo callers Employee row pehle se rakhte hain
        // (rolloverYear), woh isay pass kar dete hain taake har type ke liye
        // extra find() na ho.
        $employee = $employee ?? Employee::find($employeeId);
        if (! $employee) {
            throw new \InvalidArgumentException("Cannot create a leave balance for employee id {$employeeId}: no such employee exists.");
        }
        $entitled = static::proRatedEntitlement($employee, $type, $year);

        // Purana firstOrCreate() race karta tha — do concurrent calls dono
        // miss kar sakti thin aur dono insert karti thin, aur haarne wala raw
        // unique-violation QueryException se marta tha. insertOrIgnore()
        // unique index ke khilaf atomic hai (ek caller insert karta hai,
        // doosra no-op), phir row wapas parhi jati hai — koi exception path
        // nahi, koi haarne wala nahi. (LeaveBalance par koi model events nahi
        // hain, is liye firstOrCreate ke events bypass karna safe hai.)
        // Read-back phir bhi concurrency mein miss kar sakta hai — haarne
        // wale ka firstOrFail() jeetne wale ki row commit hone se pehle chal
        // sakta hai aur 500 de sakta hai. Haar manne se pehle bounded dafa
        // retry karein; jo callers pehle se employee/balance row lock rakhte
        // hain (approve / update), woh isay kabhi nahi chhorte, yeh sirf
        // unlocked path hai.
        $row = null;
        for ($attempt = 0; $attempt < 3 && $row === null; $attempt++) {
            static::query()->insertOrIgnore([
                'employee_id' => $employeeId,
                'year' => $year,
                'type' => $type,
                'entitled' => $entitled,
                'used' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $row = static::where('employee_id', $employeeId)
                ->where('year', $year)
                ->where('type', $type)
                ->first();
            if ($row === null && $attempt < 2) {
                usleep(50000 * ($attempt + 1));
            }
        }
        if ($row === null) {
            throw new \Illuminate\Database\Eloquent\ModelNotFoundException("Leave balance row for employee {$employeeId}, type {$type}, year {$year} could not be created or read back after 3 attempts.");
        }

        return $row;
    }
}
