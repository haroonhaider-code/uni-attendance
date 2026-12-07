<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Master Report 10: grace_minutes had app validation only
     * (min:0, ShiftController + AutoCheckoutSettingsController) and
     * no DB CHECK - a bug, a bad import or raw SQL could store a
     * negative grace, and auto check-out would then check people
     * out BEFORE shift end. Three columns, one rule each:
     * - shifts.grace_minutes >= 0 (late grace, default 0)
     * - shifts.auto_checkout_grace_minutes IS NULL OR >= 0
     *   (NULL = use the global grace)
     * - auto_checkout_settings.grace_minutes >= 0 (global grace)
     *
     * PostgreSQL: ADD CONSTRAINT (guarded - skipped when it already
     * exists, same pattern as migration 000010). SQLite: full table
     * rebuilds (same pattern as migration 000011) carrying EVERY
     * column, FK and index exactly as they currently stand:
     * shifts has no extra indexes; auto_checkout_settings keeps its
     * singleton_key column + unique index (migrations 000009 /
     * 000010-guard). Existing rows are validated FIRST - a violation
     * fails the migration loudly (fix the rows, then re-run), never
     * silently. down() rebuilds WITHOUT the CHECKs (SQLite) / drops
     * them (PostgreSQL), guarded the same way. The app-level max:180
     * stays app-only on purpose - the DB guards the impossible
     * value (negative), the app guards the unreasonable one.
     */
    public function up(): void
    {
        $this->assertNoViolations();

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            $this->addCheck('shifts', 'shifts_grace_minutes_check', '(grace_minutes >= 0)');
            $this->addCheck('shifts', 'shifts_auto_checkout_grace_minutes_check', '(auto_checkout_grace_minutes IS NULL OR (auto_checkout_grace_minutes >= 0))');
            $this->addCheck('auto_checkout_settings', 'auto_checkout_settings_grace_minutes_check', '(grace_minutes >= 0)');
            return;
        }

        if ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys=OFF');
            try {
                $this->rebuildShifts(true);
                $this->rebuildAutoCheckoutSettings(true);
            } finally {
                DB::statement('PRAGMA foreign_keys=ON');
            }
            $this->assertChecksPresent();
            return;
        }

        throw new \RuntimeException("Unsupported database driver for the grace-minutes CHECK migration: {$driver} (supported: pgsql, sqlite).");
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            $this->dropCheck('shifts', 'shifts_grace_minutes_check');
            $this->dropCheck('shifts', 'shifts_auto_checkout_grace_minutes_check');
            $this->dropCheck('auto_checkout_settings', 'auto_checkout_settings_grace_minutes_check');
            return;
        }

        if ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys=OFF');
            try {
                $this->rebuildShifts(false);
                $this->rebuildAutoCheckoutSettings(false);
            } finally {
                DB::statement('PRAGMA foreign_keys=ON');
            }
            return;
        }
    }

    /** Fail loudly (before any rebuild) when existing rows violate a CHECK. */
    private function assertNoViolations(): void
    {
        $checks = [
            'shifts.grace_minutes' => 'SELECT COUNT(*) AS c FROM shifts WHERE grace_minutes IS NULL OR grace_minutes < 0',
            'shifts.auto_checkout_grace_minutes' => 'SELECT COUNT(*) AS c FROM shifts WHERE auto_checkout_grace_minutes IS NOT NULL AND auto_checkout_grace_minutes < 0',
            'auto_checkout_settings.grace_minutes' => 'SELECT COUNT(*) AS c FROM auto_checkout_settings WHERE grace_minutes IS NULL OR grace_minutes < 0',
        ];

        foreach ($checks as $label => $sql) {
            $count = (int) (DB::selectOne($sql)->c ?? 0);
            if ($count > 0) {
                throw new \RuntimeException("Migration 000014 (grace-minutes CHECKs): {$count} existing row(s) violate the CHECK on {$label} - fix the rows first, then re-run the migration.");
            }
        }
    }

    /** Verify each rebuilt table's SQL actually carries its named CHECK(s). */
    private function assertChecksPresent(): void
    {
        $expected = [
            'shifts' => ['shifts_grace_minutes_check', 'shifts_auto_checkout_grace_minutes_check'],
            'auto_checkout_settings' => ['auto_checkout_settings_grace_minutes_check'],
        ];

        foreach ($expected as $table => $names) {
            $sql = (string) (DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?", [$table])?->sql ?? '');
            foreach ($names as $name) {
                if (! str_contains($sql, $name)) {
                    throw new \RuntimeException("Migration 000014 (grace-minutes CHECKs): rebuilt table {$table} is missing CHECK {$name} - the rebuild did not carry the constraint.");
                }
            }
        }
    }

    private function rebuildShifts(bool $withChecks): void
    {
        $graceCheck = $withChecks
            ? ", CONSTRAINT shifts_grace_minutes_check CHECK (\"grace_minutes\" >= 0)"
            : '';
        $autoGraceCheck = $withChecks
            ? ", CONSTRAINT shifts_auto_checkout_grace_minutes_check CHECK (\"auto_checkout_grace_minutes\" IS NULL OR (\"auto_checkout_grace_minutes\" >= 0))"
            : '';

        Schema::dropIfExists('shifts_new');
        DB::statement("CREATE TABLE shifts_new (
            id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
            name VARCHAR(255) NOT NULL,
            start_time TIME NOT NULL,
            late_time TIME NOT NULL,
            min_exit_time TIME NOT NULL,
            end_time TIME NOT NULL,
            grace_minutes INTEGER NOT NULL DEFAULT 0,
            is_night_shift INTEGER NOT NULL DEFAULT 0,
            auto_checkout_enabled INTEGER NOT NULL DEFAULT 0,
            auto_checkout_grace_minutes INTEGER NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL
            {$graceCheck}{$autoGraceCheck}
        )");
        DB::statement('INSERT INTO shifts_new (id, name, start_time, late_time, min_exit_time, end_time, grace_minutes, is_night_shift, auto_checkout_enabled, auto_checkout_grace_minutes, created_at, updated_at) SELECT id, name, start_time, late_time, min_exit_time, end_time, grace_minutes, is_night_shift, auto_checkout_enabled, auto_checkout_grace_minutes, created_at, updated_at FROM shifts');
        Schema::drop('shifts');
        Schema::rename('shifts_new', 'shifts');
    }

    private function rebuildAutoCheckoutSettings(bool $withChecks): void
    {
        $graceCheck = $withChecks
            ? ", CONSTRAINT auto_checkout_settings_grace_minutes_check CHECK (\"grace_minutes\" >= 0)"
            : '';

        Schema::dropIfExists('auto_checkout_settings_new');
        DB::statement("CREATE TABLE auto_checkout_settings_new (
            id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
            is_enabled INTEGER NOT NULL DEFAULT 0,
            grace_minutes INTEGER NOT NULL DEFAULT 0,
            singleton_key INTEGER NOT NULL DEFAULT 1,
            created_at DATETIME NULL,
            updated_at DATETIME NULL
            {$graceCheck}
        )");
        DB::statement('INSERT INTO auto_checkout_settings_new (id, is_enabled, grace_minutes, singleton_key, created_at, updated_at) SELECT id, is_enabled, grace_minutes, singleton_key, created_at, updated_at FROM auto_checkout_settings');
        Schema::drop('auto_checkout_settings');
        Schema::rename('auto_checkout_settings_new', 'auto_checkout_settings');
        DB::statement('CREATE UNIQUE INDEX auto_checkout_settings_singleton_key_unique ON auto_checkout_settings (singleton_key)');
    }

    /** Add a CHECK constraint, skipping it when it already exists (PostgreSQL). */
    private function addCheck(string $table, string $name, string $expression): void
    {
        if ($this->constraintExists($table, $name)) {
            return;
        }

        try {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$expression})");
        } catch (\Throwable $e) {
            throw new \RuntimeException("Migration 000014 (grace-minutes CHECKs): cannot add CHECK {$name} on {$table} - existing rows violate it, or the statement is unsupported: {$e->getMessage()}", 0, $e);
        }
    }

    /** Drop a CHECK constraint, skipping it when it does not exist (PostgreSQL). */
    private function dropCheck(string $table, string $name): void
    {
        if (! $this->constraintExists($table, $name)) {
            return;
        }

        DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$name}");
    }

    private function constraintExists(string $table, string $name): bool
    {
        return (bool) DB::selectOne(
            "SELECT 1 AS x FROM pg_constraint WHERE conrelid = ?::regclass AND conname = ?",
            [$table, $name]
        );
    }
};
