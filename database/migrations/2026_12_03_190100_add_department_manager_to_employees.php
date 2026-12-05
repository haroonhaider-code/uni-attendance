<?php // employees.role mein 'department_manager' role jorti hai — har department ka head sirf apni department dekhe

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// DEPARTMENT MANAGER (Haroon, 2026-12-03 — CORRECTED role naam:
// pehle wali 'HR Manager' wording CANCELLED hai. Yeh DEPARTMENT
// MANAGER / Department Head hai: har department ka manager SIRF apni
// department ke employees/leaves dekhta aur decide karta hai. Role value
// har jagah exactly 'department_manager' hai; 'Department Head' sirf
// role dropdowns mein display label hai, stored value kabhi nahi.
//
// NAYI migration (180000 ko edit NAHI karti, jo Haroon ke laptop par
// chal chuki ho sakti hai): employees.role CHECK/enum ko barhati hai:
// ['employee','hr','it','department_manager','admin','super_admin'].
// Yeh FULL list set karti hai, is liye 180000 chali ho ya na ho, kaam karti hai.
// PostgreSQL CHECK constraint ka naam pg_constraint se dhoondhta hai
// (wahi defensive pattern jo 180000 mein hai — naam kabhi maan kar nahi chalta);
// SQLite table ko 180000 ki tarah dobara banata hai.
/**
 * employees.role mein 'department_manager' role jorti hai — har department
 * ka head sirf apni department dekhe.
 */
return new class extends Migration
{
    private const ROLES = ['employee', 'hr', 'it', 'department_manager', 'admin', 'super_admin'];

    private const OLD_ROLES = ['employee', 'hr', 'it', 'admin', 'super_admin'];

    /**
     * employees.role ki list mein 'department_manager' shamil karti hai.
     */
    public function up(): void
    {
        $this->setRoles(self::ROLES);
    }

    /**
     * employees.role ki list se 'department_manager' wapas hata deti hai —
     * department_manager wale hon to rollback mana hai.
     */
    public function down(): void
    {
        // Jab tak department_manager wali rows hain, enum chhota karna
        // mana hai — unka role chup chaap badal dena un managers ko unke
        // role se lock kar dega.
        $inUse = DB::table('employees')->where('role', 'department_manager')->exists();
        if ($inUse) {
            throw new \RuntimeException('Cannot roll back: employees with role department_manager still exist. Reassign them first.');
        }

        $this->setRoles(self::OLD_ROLES);
    }

    /**
     * Diye gaye roles ki list employees.role par set karti hai — har driver
     * (mysql/pgsql/sqlite) ka apna tareeqa hai.
     */
    private function setRoles(array $roles): void
    {
        $driver = Schema::getConnection()->getDriverName();
        $list = "'".implode("','", $roles)."'";

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE employees MODIFY role ENUM({$list}) NOT NULL DEFAULT 'employee'");
            return;
        }

        if ($driver === 'pgsql') {
            // Defensive: role list enforce karne wali ASAL CHECK constraint
            // dhoondho, 'employees_role_check' naam maan kar na chalo
            // (Laravel/PostgreSQL ne naam alag rakha ho sakta hai).
            $constraints = DB::select("
                SELECT conname FROM pg_constraint
                WHERE conrelid = 'employees'::regclass AND contype = 'c'
                  AND pg_get_constraintdef(oid) ILIKE '%role%'
            ");
            foreach ($constraints as $constraint) {
                DB::statement('ALTER TABLE employees DROP CONSTRAINT "' . str_replace('"', '""', $constraint->conname) . '"');
            }
            DB::statement("ALTER TABLE employees ADD CONSTRAINT employees_role_check CHECK (role IN ({$list}))");
            return;
        }

        if ($driver === 'sqlite') {
            // SQLite CHECK constraint jagah par drop nahi kar sakta, is liye
            // table dobara banayi jati hai (wahi columns, wahi foreign keys,
            // wahi uniques/indexes — sirf role CHECK chaura hota hai). Foreign
            // keys band kar ke chalti hai taake drop/rename se koi reference
            // na toote (users.employee_id is table ki taraf ishara karta hai).
            //
            // Master Report 7 (Team 2 P1-1): neeche rebuild pehle FIXED
            // column list thi — baad wali migration ne jo column lagaya tha
            // (joining_date 200100, photo_path 000003, specialization /
            // date_of_birth / category 000004) woh is migration ke up() ya
            // down() se rebuild hone par chup chaap gir jata tha, aur is_active
            // index (000001) bhi dobara kabhi nahi banta tha. Carry karo: pehle
            // live table par har column / index check karo, jo ho use rebuild
            // mein shamil karo (wahi conditional-carry pattern jo 170200
            // leaves ke half_day / half_period ke liye use karta hai).
            // (Jo column live table par nahi, woh rebuild mein nahi aata.)
            $carryCols = [];
            foreach ([
                'joining_date' => 'DATE NULL',
                'photo_path' => 'VARCHAR(255) NULL',
                'specialization' => 'VARCHAR(255) NULL',
                'date_of_birth' => 'DATE NULL',
                'category' => 'VARCHAR(255) NULL',
            ] as $col => $def) {
                if (Schema::hasColumn('employees', $col)) {
                    $carryCols[$col] = $def;
                }
            }
            $hasIsActiveIndex = collect(Schema::getIndexes('employees'))
                ->contains(fn ($i) => ($i['name'] ?? null) === 'employees_is_active_index');
            $extraDefs = $carryCols === [] ? '' : ",\n                    ".implode(",\n                    ", array_map(fn ($c, $d) => "{$c} {$d}", array_keys($carryCols), $carryCols));
            $extraNames = $carryCols === [] ? '' : ', '.implode(', ', array_keys($carryCols));

            DB::statement('PRAGMA foreign_keys=OFF');
            try {
                // Item 21: adhoori pehli run employees_new peeche chhor
                // jati hai aur dobara run "table already exists" par mar
                // jata hai — pehle leftover drop karo (wahi guard jo
                // 170200 leaves_new ke liye rakhta hai).
                Schema::dropIfExists('employees_new');
                DB::statement("CREATE TABLE employees_new (
                    id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                    employee_id VARCHAR(255) NOT NULL UNIQUE,
                    name VARCHAR(255) NOT NULL,
                    designation VARCHAR(255) NULL,
                    email VARCHAR(255) NULL UNIQUE,
                    department_id INTEGER NULL,
                    shift_id INTEGER NULL,
                    campus VARCHAR(255) NOT NULL DEFAULT 'CFD Campus',
                    role VARCHAR(255) NOT NULL DEFAULT 'employee' CHECK (role IN ({$list})),
                    is_active TINYINT(1) NOT NULL DEFAULT 1,
                    created_at DATETIME NULL,
                    updated_at DATETIME NULL{$extraDefs},
                    FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE SET NULL,
                    FOREIGN KEY (shift_id) REFERENCES shifts (id) ON DELETE SET NULL
                )");
                DB::statement('INSERT INTO employees_new (id, employee_id, name, designation, email, department_id, shift_id, campus, role, is_active, created_at, updated_at'.$extraNames.') SELECT id, employee_id, name, designation, email, department_id, shift_id, campus, role, is_active, created_at, updated_at'.$extraNames.' FROM employees');
                Schema::drop('employees');
                Schema::rename('employees_new', 'employees');
                // FK wale columns ke indexes, jaise original table mein the.
                DB::statement('CREATE INDEX employees_department_id_index ON employees (department_id)');
                DB::statement('CREATE INDEX employees_shift_id_index ON employees (shift_id)');
                if ($hasIsActiveIndex) {
                    DB::statement('CREATE INDEX employees_is_active_index ON employees (is_active)');
                }
            } finally {
                DB::statement('PRAGMA foreign_keys=ON');
            }

            return;
        }

        throw new \RuntimeException("Unsupported database driver for the employees role migration: {$driver} (supported: mysql, pgsql, sqlite).");
    }
};
