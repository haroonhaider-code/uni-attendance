<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

/**
 * Case-insensitive unique validation (Team 3 review 2026-12-15).
 *
 * Kya karta hai: Laravel ka aam `unique:` rule case-sensitive
 * compare karta hai, aur SQLite/PostgreSQL dono ke unique index
 * bhi case-sensitive hain - is liye "E00001" ke hote hue "e00001"
 * doosra employee ban jata tha, aur "EMP1@x" / "emp1@x" do alag
 * email samjhe jate thay. Us ke baad email se employee dhoondhna
 * (actorEmployeeId fallback) aur CSV import ka LOWER() lookup
 * dono ambiguous ho jate thay - punch galat banday ke khate mein
 * ja sakta tha. Yeh rule LOWER(column) = LOWER(value) se check
 * karta hai, taake form par hi saaf error mile.
 *
 * Kya NAHI karta: yeh DB ki hifazat NAHI hai - race mein do
 * concurrent form dono pass kar sakte hain. Asal backstop
 * migration 2026_12_15_000002 ka LOWER() expression unique index
 * hai. Yeh rule sirf friendly error ke liye hai.
 *
 * $ignoreId: update form par apni hi row ko ignore karne ke liye.
 */
class CaseInsensitiveUnique implements ValidationRule
{
    public function __construct(
        protected string $table,
        protected string $column,
        protected ?int $ignoreId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || trim((string) $value) === '') {
            return;
        }

        $exists = DB::table($this->table)
            ->whereRaw('LOWER(TRIM('.$this->column.')) = ?', [mb_strtolower(trim((string) $value))])
            ->when($this->ignoreId !== null, fn ($q) => $q->where('id', '!=', $this->ignoreId))
            ->exists();

        if ($exists) {
            $fail('The :attribute has already been taken.');
        }
    }
}
