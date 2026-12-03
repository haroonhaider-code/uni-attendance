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

    protected $casts = [
        'year' => 'integer',
        'entitled' => 'integer',
        'used' => 'integer',
    ];

    /** Default yearly entitlement per leave type (days). */
    public const DEFAULT_ENTITLEMENT = [
        'casual' => 15,
        'earned' => 10,
        'sick' => 10,
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    /** Days still available for this type/year (never below 0). */
    public function remaining(): int
    {
        return max(0, (int) $this->entitled - (int) $this->used);
    }

    /**
     * Remaining days for one employee/type/year. Creates the default
     * row first when none exists, so callers never get a null balance.
     */
    public static function remainingFor(int $employeeId, string $type, ?int $year = null): int
    {
        return static::ensureFor($employeeId, $type, $year ?? now()->year)->remaining();
    }

    /** All three type rows for one employee/year, keyed by type. */
    public static function forEmployee(int $employeeId, ?int $year = null)
    {
        $year = $year ?? now()->year;
        foreach (array_keys(static::DEFAULT_ENTITLEMENT) as $type) {
            static::ensureFor($employeeId, $type, $year);
        }

        return static::where('employee_id', $employeeId)
            ->where('year', $year)
            ->get()
            ->keyBy('type');
    }

    /** Get-or-create one balance row with the default entitlement. */
    public static function ensureFor(int $employeeId, string $type, ?int $year = null): self
    {
        $year = $year ?? now()->year;

        return static::firstOrCreate(
            ['employee_id' => $employeeId, 'year' => $year, 'type' => $type],
            ['entitled' => static::DEFAULT_ENTITLEMENT[$type] ?? 0, 'used' => 0]
        );
    }
}
