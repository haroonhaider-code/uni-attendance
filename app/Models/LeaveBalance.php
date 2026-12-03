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
     * plus the earned carry. There is NO encashment — unused days are
     * never paid out, they only lapse or carry as above.
     */
    public const EARNED_CARRY_MAX = 5;

    /**
     * PRO-RATA RULE (Role Test HR): an employee who joins mid-year gets a
     * pro-rated entitlement for the joining year only — default days x
     * (months remaining in the year / 12), counting the joining month
     * itself, rounded to the nearest half day, minimum 0.5. Joining in
     * December = 1/12 of the default. Later years get the full default.
     * No joining date on file = full default (old behaviour).
     */
    public static function proRatedEntitlement(Employee $employee, string $type, int $year): float
    {
        $default = (float) (static::DEFAULT_ENTITLEMENT[$type] ?? 0);
        $joining = $employee->joining_date;
        if (! $joining || (int) $joining->format('Y') !== $year) {
            return $default;
        }
        $monthsRemaining = 13 - (int) $joining->format('n');
        $prorated = round($default * $monthsRemaining / 12 * 2) / 2;

        return max(0.5, $prorated);
    }

    /**
     * Year-end rollover: close $fromYear and open $toYear for every active
     * employee (see YEAR-END LEAVE RULE above). Returns a summary
     * ['employees' => n, 'earned_carried' => total days carried].
     * Idempotent-ish: re-running it for the same pair only re-adds the
     * carry to a next-year row whose entitled is still the plain default
     * (it never stacks the carry twice).
     */
    public static function rolloverYear(int $fromYear, int $toYear): array
    {
        $carried = 0.0;
        $count = 0;
        foreach (Employee::where('is_active', true)->get() as $employee) {
            $count++;
            foreach (array_keys(static::DEFAULT_ENTITLEMENT) as $type) {
                $old = static::where('employee_id', $employee->id)
                    ->where('year', $fromYear)->where('type', $type)->first();
                if (! $old) {
                    continue;
                }
                $unused = max(0.0, (float) $old->entitled - (float) $old->used);
                $carry = $type === 'earned' ? min($unused, (float) static::EARNED_CARRY_MAX) : 0.0;
                // Always open the next-year row (default / pro-rated
                // entitlement), even when nothing carries — the new year
                // must have balances to approve against from day one.
                $next = static::ensureFor($employee->id, $type, $toYear);
                if ($carry <= 0) {
                    continue;
                }
                $base = static::proRatedEntitlement($employee, $type, $toYear);
                // Only add the carry once: entitled == base means it has not been added yet.
                if ((float) $next->entitled === $base) {
                    $next->update(['entitled' => $base + $carry]);
                    $carried += $carry;
                }
            }
        }

        return ['employees' => $count, 'earned_carried' => $carried];
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    /** Days still available for this type/year (never below 0). Float: halves possible. */
    public function remaining(): float
    {
        return max(0, (float) $this->entitled - (float) $this->used);
    }

    /**
     * Remaining days for one employee/type/year. Creates the default
     * row first when none exists, so callers never get a null balance.
     */
    public static function remainingFor(int $employeeId, string $type, ?int $year = null): float
    {
        return static::ensureFor($employeeId, $type, $year ?? now()->year)->remaining();
    }

    /** All three type rows for one employee/year, keyed by type. */
    public static function forEmployee(int $employeeId, ?int $year = null)
    {
        // P1 Backend (GET /leaves/create?employee_id=<anything>): never
        // create balance rows for an employee id that does not exist —
        // that was a DB write on GET and a 500 (FK violation). Unknown
        // employee = empty collection, no write.
        if (! Employee::where('id', $employeeId)->exists()) {
            return collect();
        }
        $year = $year ?? now()->year;
        foreach (array_keys(static::DEFAULT_ENTITLEMENT) as $type) {
            static::ensureFor($employeeId, $type, $year);
        }

        return static::where('employee_id', $employeeId)
            ->where('year', $year)
            ->get()
            ->keyBy('type');
    }

    /**
     * Get-or-create one balance row with the default entitlement.
     *
     * TEAM 2 FIX (full retest 2026-12-03): an unknown $type used to fall
     * through to `?? 0` and then die with a raw DB enum QueryException
     * on insert. Now it fails fast with a clear InvalidArgumentException
     * before touching the database.
     */
    public static function ensureFor(int $employeeId, string $type, ?int $year = null): self
    {
        if (! array_key_exists($type, static::DEFAULT_ENTITLEMENT)) {
            throw new \InvalidArgumentException("Unknown leave type '{$type}'. Expected one of: ".implode(', ', array_keys(static::DEFAULT_ENTITLEMENT)).'.');
        }

        $year = $year ?? now()->year;
        // Fix (Role Test HR, pro-rata): a mid-year joiner gets a pro-rated
        // entitlement for the joining year instead of the full default.
        $entitled = static::DEFAULT_ENTITLEMENT[$type];
        $employee = Employee::find($employeeId);
        if ($employee) {
            $entitled = static::proRatedEntitlement($employee, $type, $year);
        }

        return static::firstOrCreate(
            ['employee_id' => $employeeId, 'year' => $year, 'type' => $type],
            ['entitled' => $entitled, 'used' => 0]
        );
    }
}
