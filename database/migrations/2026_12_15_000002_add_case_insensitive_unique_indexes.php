<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Team 3 review 2026-12-15: employee_id aur email ki uniqueness
 * case-insensitive honi chahiye, lekin thi nahi.
 *
 * Saboot: "E00001" ke hote hue "e00001" doosra employee ban gaya
 * aur "EMP1@example.test" / "emp1@example.test" do alag email
 * samjhe gaye - SQLite aur PostgreSQL dono ke unique index
 * case-sensitive hain, aur Laravel ka `unique:` rule bhi. Us ke
 * baad email se employee dhoondhna (actorEmployeeId ka fallback)
 * aur CSV import ka LOWER() lookup dono ambiguous ho jate hain -
 * punch ya leave galat banday ke khate mein ja sakta hai.
 *
 * Fix: LOWER(TRIM(column)) par expression unique index -
 * employees.employee_id, employees.email, users.email. Dono DB
 * (SQLite/PostgreSQL) expression index support karte hain.
 * NULL email par LOWER(NULL) NULL rehta hai aur NULLs distinct
 * mane jate hain, is liye bina email wale kai employee theek
 * rehte hain. Form par friendly error App\Support\
 * CaseInsensitiveUnique deta hai; yeh index asal backstop hai
 * (race mein do concurrent form bhi dusri ko rok dega).
 *
 * Agar data mein pehle se case-duplicate maujood hai to yeh
 * migration zor se FAIL hogi aur duplicate keys gin kar batayegi
 * - duplicate khamoshi se delete ya merge NAHI kiye jate, woh
 * Haroon/HR ka faisla hai ke kaunsi row asal hai. Duplicate saaf
 * karke `php artisan migrate` dobara chalao.
 */
return new class extends Migration
{
    /** @var array<string, array{0: string, 1: string}> index name => [table, column] */
    private array $indexes = [
        'employees_employee_id_lower_unique' => ['employees', 'employee_id'],
        'employees_email_lower_unique' => ['employees', 'email'],
        'users_email_lower_unique' => ['users', 'email'],
    ];

    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            return;
        }

        foreach ($this->indexes as $name => [$table, $column]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }

            $duplicates = DB::select(
                "SELECT LOWER(TRIM({$column})) AS k, COUNT(*) AS c FROM {$table} "
                ."WHERE {$column} IS NOT NULL AND TRIM({$column}) <> '' "
                ."GROUP BY LOWER(TRIM({$column})) HAVING COUNT(*) > 1 ORDER BY k LIMIT 10"
            );
            if ($duplicates !== []) {
                $keys = implode(', ', array_map(fn ($r) => $r->k.' (x'.$r->c.')', $duplicates));
                throw new RuntimeException(
                    "Case-insensitive unique index {$name} nahi ban sakta: {$table}.{$column} mein "
                    ."pehle se case-duplicate values hain: {$keys}. "
                    .'Pehle duplicate rows saaf karo (kaunsi row asal hai, yeh HR ka faisla hai - '
                    .'migration khud kuch delete nahi karti), phir php artisan migrate dobara chalao.'
                );
            }

            DB::statement("CREATE UNIQUE INDEX IF NOT EXISTS {$name} ON {$table} (LOWER(TRIM({$column})))");
        }
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            return;
        }

        foreach (array_keys($this->indexes) as $name) {
            DB::statement("DROP INDEX IF EXISTS {$name}");
        }
    }
};
