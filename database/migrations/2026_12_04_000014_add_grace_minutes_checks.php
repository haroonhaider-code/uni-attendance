<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration grace_minutes par DB CHECK lagati hai (Master
     * Report 10): grace_minutes par sirf app validation thi (min:0,
     * ShiftController + AutoCheckoutSettingsController) aur koi DB
     * CHECK nahi tha — koi bug, ghalat import ya raw SQL negative
     * grace save kar sakta tha, aur auto check-out phir logon ko shift end SE PEHLE check-out kar deta. Teen columns, har ek
     * ka ek rule: shifts.grace_minutes >= 0 (late grace, default 0);
     * shifts.auto_checkout_grace_minutes IS NULL OR >= 0 (NULL ka
     * matlab global grace use karo); auto_checkout_settings.
     * grace_minutes >= 0 (global grace). PostgreSQL: ADD CONSTRAINT
     * (guarded — jo pehle se ho use skip karo, migration 000010
     * wala pattern). SQLite: poori table rebuilds (migration 000011
     * wala pattern) — har column, FK aur index bilkul waisa hi
     * jaisa ab hai: shifts ke koi extra indexes nahi hain;
     * auto_checkout_settings apna singleton_key column + unique
     * index rakhta hai (migrations 000009 / 000010-guard). Mojooda
     * rows PEHLE validate hoti hain — violation ho to migration zor
     * se fail hoti hai (pehle rows theek karo, phir dobara chalao),
     * kabhi khamoshi se nahi. down() CHECKs ke BAGHAIR rebuild
     * karti hai (SQLite) / drop karti hai (PostgreSQL), wohi guards
     * ke saath. App-level max:180 jaan boojh kar app-only rehta hai
     * — DB namumkin value (negative) ko rokta hai, app ghair-munasib
     * value ko rokta hai.
     */
    /**
     * Migration aage barhao: shifts aur auto_checkout_settings par grace_minutes CHECKs lagao (PostgreSQL par ADD CONSTRAINT, SQLite par rebuild).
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

    /**
     * Rollback: grace-minutes wale CHECKs hatao (PostgreSQL par drop, SQLite par CHECKs ke baghair rebuild).
     */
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

    /** Pehle zor se fail ho (koi rebuild shuru hone se pehle) jab mojooda rows kisi CHECK ko todti hon. */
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
                throw new \RuntimeException("Migration 000014 (grace-minutes CHECKs): {$count} existing row(s) violate the CHECK on {$label} — fix the rows first, then re-run the migration.");
            }
        }
    }

    /** Verify karo ke har rebuild ki hui table ki SQL mein uske naam wale CHECK(s) asal mein mojood hain. */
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
                    throw new \RuntimeException("Migration 000014 (grace-minutes CHECKs): rebuilt table {$table} is missing CHECK {$name} — the rebuild did not carry the constraint.");
                }
            }
        }
    }

    /**
     * SQLite rebuild: shifts table dobara banao — grace_minutes CHECKs ke saath (ya baghair, $withChecks ke hisaab se).
     */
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

    /**
     * SQLite rebuild: auto_checkout_settings table dobara banao — grace_minutes CHECK aur singleton unique index ke saath.
     */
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

    /** CHECK add karo — jo pehle se ho use skip karo (PostgreSQL). */
    private function addCheck(string $table, string $name, string $expression): void
    {
        if ($this->constraintExists($table, $name)) {
            return;
        }

        try {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$expression})");
        } catch (\Throwable $e) {
            throw new \RuntimeException("Migration 000014 (grace-minutes CHECKs): cannot add CHECK {$name} on {$table} — existing rows violate it, or the statement is unsupported: {$e->getMessage()}", 0, $e);
        }
    }

    /** CHECK drop karo — jo na ho use skip karo (PostgreSQL). */
    private function dropCheck(string $table, string $name): void
    {
        if (! $this->constraintExists($table, $name)) {
            return;
        }

        DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$name}");
    }

    /**
     * Sach hai jab naam wala CHECK constraint PostgreSQL par pehle se mojood ho.
     */
    private function constraintExists(string $table, string $name): bool
    {
        return (bool) DB::selectOne(
            "SELECT 1 AS x FROM pg_constraint WHERE conrelid = ?::regclass AND conname = ?",
            [$table, $name]
        );
    }
};
