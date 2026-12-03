<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Round 3 (Team 2 P2): role / enum columns that were plain strings
     * with no database check — a bad value could pass the DB and then
     * silently fail every gate (or corrupt a balance).
     * - users.role IN (employee, hr, it, department_manager, admin, super_admin)
     * - leaves.half_period IN (first_half, second_half) — NULL allowed
     * - leave_balances.type IN (casual, earned, sick), entitled >= 0, used >= 0
     *
     * PostgreSQL only (the production server): SQLite cannot ADD a
     * CHECK to an existing table without a rebuild, and the laptop
     * prototype relies on the app-level validation + role mutators
     * there instead. MySQL is not a supported deployment target (see
     * DEPLOY.md). Each constraint is added only if missing, and
     * existing violations fail loudly first (counted, never deleted).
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

    /** Add one CHECK constraint, failing loudly on existing violations. */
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
