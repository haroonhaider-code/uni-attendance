<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration role / enum columns par database CHECK lagati
     * hai jo pehle plain string the — ghalat value DB mein save ho
     * jati thi aur phir gate ya balance khamoshi se kharab ho jata
     * tha. Cover hote hain: users.role, leaves.half_period aur
     * leave_balances.type / entitled / used. Sirf PostgreSQL
     * (production server) — SQLite mein CHECK add nahi ho sakta
     * bina rebuild ke, laptop par app-level validation hi kaafi
     * hai; MySQL supported target nahi hai (DEPLOY.md dekhein).
     * Har CHECK sirf tab lagta hai jab pehle se na ho, aur pehle
     * se ghalat rows hon to migration zor se fail hoti hai (gin
     * kar batati hai, delete kuch nahi karti).
     *
     *
     */
    /**
     * Migration aage barhao: PostgreSQL par role/balance CHECKs lagao (pehle se ghalat rows hon to zor se fail ho).
     */
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        $this->addCheck('users', 'users_role_check',
            "role IS NULL OR role IN ('employee', 'hr', 'it', 'department_manager', 'admin', 'super_admin')",
            "SELECT COUNT(*) AS c FROM users WHERE role IS NOT NULL AND role NOT IN ('employee', 'hr', 'it', 'department_manager', 'admin', 'super_admin')");
        $this->addCheck('leaves', 'leaves_half_period_check',
            "half_period IS NULL OR half_period IN ('first_half', 'second_half')",
            "SELECT COUNT(*) AS c FROM leaves WHERE half_period IS NOT NULL AND half_period NOT IN ('first_half', 'second_half')");
        $this->addCheck('leave_balances', 'leave_balances_type_check',
            "type IN ('casual', 'earned', 'sick')",
            "SELECT COUNT(*) AS c FROM leave_balances WHERE type NOT IN ('casual', 'earned', 'sick')");
        $this->addCheck('leave_balances', 'leave_balances_entitled_check',
            'entitled >= 0',
            'SELECT COUNT(*) AS c FROM leave_balances WHERE entitled < 0');
        $this->addCheck('leave_balances', 'leave_balances_used_check',
            'used >= 0',
            'SELECT COUNT(*) AS c FROM leave_balances WHERE used < 0');
    }

    /**
     * Rollback: paanchon CHECKs (users.role, leaves.half_period, leave_balances type/entitled/used) hatao.
     */
    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        foreach ([
            ['users', 'users_role_check'],
            ['leaves', 'leaves_half_period_check'],
            ['leave_balances', 'leave_balances_type_check'],
            ['leave_balances', 'leave_balances_entitled_check'],
            ['leave_balances', 'leave_balances_used_check'],
        ] as [$table, $name]) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
        }
    }

    /** Ek CHECK add karo — pehle se ghalat rows hon to zor se fail ho. */
    private function addCheck(string $table, string $name, string $check, string $violationSql): void
    {
        $exists = DB::selectOne(
            "SELECT conname FROM pg_constraint WHERE conrelid = '{$table}'::regclass AND conname = '{$name}'"
        );
        if ($exists) {
            return;
        }
        $violations = (int) DB::selectOne($violationSql)->c;
        if ($violations > 0) {
            throw new \RuntimeException("Cannot add CHECK {$name} on {$table}: {$violations} existing row(s) already violate it. Fix the rows first, then re-run `php artisan migrate`.");
        }
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$check})");
    }
};
