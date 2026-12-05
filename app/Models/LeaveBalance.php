<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveBalance extends Model
{
    protected $fillable = [
        'employee_id',
        'year',
        'type',
        'entitled',
        'used',
    ];

    // Round 5 P1 #16: float, not integer — a half-day leave uses
    // 0.5 days, so `used` must hold halves. Migration 180100 widens
    // the PostgreSQL columns to numeric(8,1); SQLite stores 0.5 as
    // REAL in an INTEGER-affinity column already.
    protected $casts = [
        'employee_id' => 'integer',
        'year' => 'integer',
        'entitled' => 'float',
        'used' => 'float',
    ];

    /** Default yearly entitlement per leave type (days). */
    public const DEFAULT_ENTITLEMENT = [
        'casual' => 15,
        'earned' => 10,
        'sick' => 10,
    ];

    /**
     * YEAR-END LEAVE RULE (Panel P1, documented default — 2026-12-03 fix).
     * Applied by rolloverYear() (see `php artisan leave:year-rollover`):
     * - Casual: unused days LAPSE at year end — nothing carries forward.
     * - Earned: unused days CARRY FORWARD up to EARNED_CARRY_MAX days.
     * - Sick: unused days LAPSE at year end.
     * The next year's entitlement is the (possibly pro-rated) default
     * plus the earned carry. There is NO encashment by default — unused
     * days are never paid out, they only lapse or carry as above.
     *
     * OPTIONAL ENCASHMENT (Haroon, 2026-12-04): an Admin/HR may turn
     * encashment ON for one year in Year-End Settings (default OFF).
     * When ON, LeaveEncashmentCalculator reports the unused earned days
     * ABOVE the 5-day carry as encashable (capped, at a rate typed in
     * by HR/Admin) and HR/Admin mark payment by hand. It NEVER changes
     * this rule: the carry above is still granted in full, and
     * rolloverYear() below is untouched by it — no balance row is ever
     * written, reduced or paid by encashment.
     */
    public const EARNED_CARRY_MAX = 5;

    /**
     * PRO-RATA RULE (Role Test HR): an employee who joins mid-year gets a
     * pro-rated entitlement for the joining year only — default days x
     * (months remaining in the year / 12), counting the joining month
     * itself, rounded to the nearest half day, minimum 0.5. Joining in
     * December = 1/12 of the default — e.g. casual 15 x 1/12 = 1.25,
     * rounded to the nearest half day = 1.5 days (earned/sick
     * 10 x 1/12 = 0.83, rounded = 1.0). Later years get the full default.
     * No joining date on file = full default (old behaviour).
     */
    public static function proRatedEntitlement(Employee $employee, string $type, int $year): float
    {
        $default = (float) (static::DEFAULT_ENTITLEMENT[$type] ?? 0);
        $joining = $employee->joining_date;
        if (! $joining) {
            return $default;
        }
        $joiningYear = (int) $joining->format('Y');
        // Master Report 7 (Team 2 P1-3b): an employee who has not
        // joined yet has NO entitlement for that year. The old code
        // returned the FULL default whenever the joining year differed
        // from $year — including years BEFORE the joining year — so
        // rollover opened full 15/10/10 rows for employees who had not
        // joined yet, and a leave approved against them could draw
        // days that never existed.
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
     * Year-end rollover: close $fromYear and open $toYear for every
     * employee (see YEAR-END LEAVE RULE above). Returns a summary
     * ['employees' => n, 'earned_carried' => total days carried,
     * 'skipped_carries' => n] — a carry is SKIPPED (counted, never
     * stacked) when the next-year row's entitled is no longer the plain
     * base (e.g. HR already adjusted it by hand); re-running the
     * rollover never adds the same carry twice.
     * Idempotent-ish: re-running it for the same pair only re-adds the
     * carry to a next-year row whose entitled is still the plain default
     * (it never stacks the carry twice).
     *
     * Round 3 (Team 2 P1): the whole rollover now runs in ONE
     * transaction with a row lock on every balance row it reads, so a
     * concurrent approval cannot slip between the unused computation
     * and the carry. Pending Dec->Jan leaves are honoured too: days
     * reserved by a PENDING leave in $fromYear are subtracted from the
     * unused days before the carry is computed — otherwise the carry
     * would hand out days that a pending leave is about to consume.
     *
     * Round 5 fixes (Team 2 P1-1 / P2-4 / P2-5 / P2-6 / Technical P2-14):
     * - Inactive employees are INCLUDED (their earned carry is opened
     *   too — an employee reactivated in January must not lose it with
     *   no record of it). The old code skipped them entirely.
     * - The next-year row is ALWAYS opened, even for an employee/type
     *   with no $fromYear row (the old `if (! $old) continue;` skipped
     *   them, contradicting this docblock — a new hire's first-year rows
     *   only appeared lazily). Nothing carries for them, but the row exists.
     *   Master Report 7 (Team 2 P1-3b) EXCEPTION: an employee who
     *   joins AFTER $toYear gets NO rows at all — opening them would
     *   invent entitlement for a year they were not employed.
     * - Pending leaves are fetched ONCE per employee (not once per type),
     *   and the loaded Employee row is passed to ensureFor() instead of
     *   a fresh find() per type.
     * - The pending-reservation subtraction is NOT undone here: if a
     *   reserved pending leave is later REJECTED (or its pending cancel
     *   frees the days), the carry it suppressed is restored by
     *   restoreCarryAfterRejection() (called from LeaveController
     *   reject()/cancel()) — see that method. Without it the employee
     *   permanently lost earned days.
     * - CLOSED-YEAR FREEZE (Haroon ka faisla, 2026-12-05): rollover
     *   $fromYear ko BAND kar deta hai — band saal mein NAYI chhutti
     *   nahi file ho sakti (Leave::creating guard dekhta hai,
     *   ValidationException). Sirf NAYI leave band hai: jo leave
     *   rollover SE PEHLE file ho chuki thi (pending/head_approved),
     *   us ka approve hona ab bhi us ke December din band saal ke
     *   `used` mein likhta hai — woh leave pehle se maujood thi,
     *   nayi nahi (reservation wali baat upar waisi hi hai).
     */
    public static function rolloverYear(int $fromYear, int $toYear): array
    {
        // Master Report 8 P1-20: refuse an inverted or same year
        // pair outright. A NON-ADJACENT pair (e.g. 2026 -> 2029) is
        // rolled year-by-year inside one transaction (2026->2027,
        // 2027->2028, 2028->2029), so no year's carry is ever skipped
        // and no intermediate year's rows are left unopened — the
        // old code opened only the final year's rows and carried
        // straight across the gap.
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

                // Band saal FREEZE (Haroon, 2026-12-05): pair step
                // kamyab ho gaya to $year band kar do — isi transaction
                // mein, taake carry aur closure kabhi aadhe-adhoore na
                // rahen (ya to dono hon, ya kuch bhi nahi).
                static::markYearClosed($year);
            }

            return $total;
        });
    }

    /**
     * Band saal check (Haroon ka faisla, 2026-12-05): kya $year
     * rollover se band ho chuka hai? Band saal mein nayi leave
     * nahi file ho sakti — Leave::creating guard yahi dekhta hai.
     * Migration abhi nahi chali to table maujood nahi hogi; us
     * waqt koi saal band nahi mana jata (rollover/file karna crash
     * nahi karta, freeze sirf migration ke baad lagta hai).
     */
    public static function isYearClosed(int $year): bool
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('leave_year_closures')) {
            return false;
        }

        return \Illuminate\Support\Facades\DB::table('leave_year_closures')
            ->where('year', $year)
            ->exists();
    }

    /**
     * Band saal mein nayi leave rok do — validation error, khamoshi
     * se skip nahi. Message mein saal saaf likha hai taake form par
     * seedha samajh aaye ke kis saal ki leave band hai.
     */
    public static function assertYearOpen(int $year): void
    {
        if (static::isYearClosed($year)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'from_date' => "Year {$year} is closed — no new leave can be filed in a closed year.",
            ]);
        }
    }

    /**
     * Ek saal ko band ke tor par darj karo (rolloverYear ke andar
     * se). insertOrIgnore: dobara rollover par row duplicate nahi
     * hoti aur pehli closure ki closed_at bhi waisi hi rehti hai.
     */
    protected static function markYearClosed(int $year): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('leave_year_closures')) {
            return;
        }

        \Illuminate\Support\Facades\DB::table('leave_year_closures')->insertOrIgnore([
            'year' => $year,
            'closed_at' => now(),
            'closed_by' => 'leave:year-rollover',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * One adjacent-year rollover step (fromYear -> fromYear + 1).
     * Called by rolloverYear() once per year in the range; never
     * called directly with a non-adjacent pair.
     */
    protected static function rolloverPair(int $fromYear, int $toYear): array
    {
            $carried = 0.0;
            $skipped = 0;
            $count = 0;
            foreach (Employee::get() as $employee) {
                // Master Report 7 (Team 2 P1-3b): NEVER open next-year
                // rows for an employee who joins AFTER $toYear — the
                // old loop opened a full 15/10/10 set for them
                // (proRatedEntitlement returned the full default for a
                // mismatched joining year), inventing entitlement for a
                // year they were not employed. (A joining year EQUAL to
                // $toYear still opens rows, with the pro-rated base
                // from proRatedEntitlement().)
                $joiningYear = $employee->joining_date ? (int) $employee->joining_date->format('Y') : null;
                if ($joiningYear !== null && $joiningYear > $toYear) {
                    continue;
                }
                $count++;
                // One pending-leaves query per employee (not per type):
                // every pending leave overlapping $fromYear, grouped by
                // type in memory below.
                // Master Report 8 P1: a head_approved leave reserves
                // its days exactly like a pending one — it still
                // suppresses the earned carry until it is finally
                // decided (same rule as pendingDays() in
                // LeaveController and restoreCarryAfterRejection()
                // below, which already counted head_approved; this
                // was the only reservation site that did not).
                $pendingByType = [];
                foreach (Leave::where('employee_id', $employee->id)
                    ->whereIn('status', ['pending', 'head_approved'])
                    ->where('from_date', '<=', $fromYear.'-12-31')
                    ->where('to_date', '>=', $fromYear.'-01-01')->get() as $pending) {
                    $pendingByType[$pending->type][] = $pending;
                }
                foreach (array_keys(static::DEFAULT_ENTITLEMENT) as $type) {
                    // Always open the next-year row (default / pro-rated
                    // entitlement), even when nothing carries and even
                    // when there is no $fromYear row — the new year must
                    // have balances to approve against from day one.
                    $next = static::ensureFor($employee->id, $type, $toYear, $employee);
                    $old = static::where('employee_id', $employee->id)
                        ->where('year', $fromYear)->where('type', $type)
                        ->lockForUpdate()->first();
                    if (! $old) {
                        continue;
                    }
                    // Days already reserved by PENDING leaves in the
                    // closing year (each leave's $fromYear slice only —
                    // a Dec->Jan leave reserves its December days here
                    // and its January days in the new year, never all in
                    // one year). Approved days already sit in `used`.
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
                    // Master Report 8 P1-20: lock the NEXT-year row
                    // and re-read it before the entitled == base
                    // check — a concurrent hand-edit (or a second
                    // rollover) landing between ensureFor() and this
                    // check could otherwise stack the carry twice.
                    $next = static::where('employee_id', $employee->id)
                        ->where('year', $toYear)->where('type', $type)
                        ->lockForUpdate()->first() ?? $next;
                    // Only add the carry once: entitled == base means it has not been added yet.
                    if ((float) $next->entitled === $base) {
                        $next->update(['entitled' => $base + $carry]);
                        $carried += $carry;
                    } else {
                        // Re-run / hand-adjusted row: the carry is skipped,
                        // counted and reported — never stacked, never lost
                        // silently into a number nobody sees.
                        $skipped++;
                    }
                }
            }

            return ['employees' => $count, 'earned_carried' => $carried, 'skipped_carries' => $skipped];
    }

    /**
     * Round 5 fix (Team 2 P1-1): restore earned carry lost to a
     * rejected / cancelled pending leave.
     *
     * rolloverYear() subtracts days reserved by PENDING leaves from the
     * unused days before computing the earned carry. If that pending
     * leave is later REJECTED (or cancelled while pending), the days
     * were never consumed — but the carry was already reduced and nothing
     * revisited it, so the employee permanently lost earned days.
     *
     * Call AFTER the leave's status has flipped to rejected/cancelled
     * (so it no longer counts as a pending reservation): recompute the
     * carry for ($employeeId, 'earned', $fromYear) from the live rows
     * and top the $toYear row up to it. Only the EARNED type carries,
     * so other types are a no-op. Only runs when the rollover already
     * happened (a $toYear row exists); a hand-lowered $toYear row
     * (entitled below the base) is never touched.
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
        // Two-step approval (2026-12-04): a head_approved leave
        // reserves its days exactly like a pending one — it still
        // suppresses the earned carry until it is finally decided.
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

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Days still available for this type/year.
     *
     * P2-04: this deliberately does NOT clamp at 0. A negative value
     * means `used` has gone past `entitled` (legacy data, or a balance
     * lowered before the entitled-vs-used guard existed) — that is a
     * data-integrity signal and must be VISIBLE (negative remaining on
     * the balances page, and a failed balance check in
     * LeaveController), never silently hidden behind a 0. The
     * entitled-vs-used guard in LeaveBalanceController::store/update
     * refuses any new entitlement below already-used days, so a
     * negative remaining can only come from old data — and HR needs
     * to see it to fix it.
     */
    public function remaining(): float
    {
        return (float) $this->entitled - (float) $this->used;
    }

    /**
     * Remaining days for one employee/type/year. Creates the default
     * row first when none exists, so callers never get a null balance.
     */
    public static function remainingFor(int $employeeId, string $type, ?int $year = null): float
    {
        return static::ensureFor($employeeId, $type, $year ?? now()->year)->remaining();
    }

    /**
     * All three type rows for one employee/year, keyed by type.
     *
     * P2-06: READ-ONLY lookup — this must NEVER write. It used to
     * call ensureFor() per type (3 firstOrCreate/insertOrIgnore
     * writes) from leaves/create and every role dashboard, so a GET
     * created balance rows. Callers that need rows to exist use the
     * explicit creation paths instead: LeaveBalance::ensureFor()
     * (approve/store balance moves), LeaveBalanceController::store
     * (POST create) and the year rollover. A missing row here simply
     * means "no balance yet" — the views render 0 / "—" for it.
     */
    public static function forEmployee(int $employeeId, ?int $year = null)
    {
        // P1 Backend (GET /leaves/create?employee_id=<anything>): never
        // create balance rows for an employee id that does not exist —
        // that was a DB write on GET and a 500 (FK violation). Unknown
        // employee = the same three-keys shape as a known employee with
        // no rows (all three types present, null) — never a key-less
        // empty collection, or a future $balances['casual'] access 500s
        // exactly like live-test failures #3/#7 did.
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
        // Live-test fix (2026-12-04, LeaveBusinessLogicTest #3/#7):
        // views read $balances['casual'] / ['earned'] / ['sick'] — on a
        // Collection, offsetGet() THROWS "Undefined array key" for a
        // missing type, so an employee with only a casual balance row
        // (or no balance rows at all) 500'd the whole apply form. Every
        // type key is always present now (missing = null, still
        // read-only — this creates no rows). Callers render a null entry
        // as 0 via ?? null / ->get(), so nothing changes for employees
        // who already have all three rows.
        foreach (array_keys(static::DEFAULT_ENTITLEMENT) as $type) {
            if (! $rows->has($type)) {
                $rows[$type] = null;
            }
        }

        return $rows;
    }

    /**
     * Get-or-create one balance row with the default entitlement.
     *
     * TEAM 2 FIX (full retest 2026-12-03): an unknown $type used to fall
     * through to `?? 0` and then die with a raw DB enum QueryException
     * on insert. Now it fails fast with a clear InvalidArgumentException
     * before touching the database.
     */
    public static function ensureFor(int $employeeId, string $type, ?int $year = null, ?Employee $employee = null): self
    {
        if (! array_key_exists($type, static::DEFAULT_ENTITLEMENT)) {
            throw new \InvalidArgumentException("Unknown leave type '{$type}'. Expected one of: ".implode(', ', array_keys(static::DEFAULT_ENTITLEMENT)).'.');
        }

        $year = $year ?? now()->year;
        // Fix (Role Test HR, pro-rata): a mid-year joiner gets a pro-rated
        // entitlement for the joining year instead of the full default.
        $entitled = static::DEFAULT_ENTITLEMENT[$type];
        // Round 5 fix (Team 2 P2-3): the old code silently dropped the
        // insert on a non-existent employee (insertOrIgnore + FK) and
        // then threw a bare ModelNotFoundException with no mention of
        // the id. Fail fast with the id named. Callers that already hold
        // the Employee row (rolloverYear) pass it in to skip the extra
        // find() per type.
        $employee = $employee ?? Employee::find($employeeId);
        if (! $employee) {
            throw new \InvalidArgumentException("Cannot create a leave balance for employee id {$employeeId}: no such employee exists.");
        }
        $entitled = static::proRatedEntitlement($employee, $type, $year);

        // Round 3 (Team 2 P2 / Technical P1): the old firstOrCreate()
        // raced — two concurrent calls could both miss and both insert,
        // and the loser died with a raw unique-violation QueryException.
        // insertOrIgnore() is atomic against the unique index (one
        // caller inserts, the other no-ops), then the row is read back —
        // no exception path, no loser. (No model events exist on
        // LeaveBalance, so bypassing firstOrCreate's events is safe.)
        // Round 5 fix (Technical P2-9): the read-back itself can still
        // miss under concurrency — the loser's firstOrFail() may run
        // before the winner's row is committed, and throw a 500. Retry
        // the read a bounded number of times before giving up; callers
        // that already hold the employee/balance row lock (approve /
        // update) never hit this, it is only the unlocked path.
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
