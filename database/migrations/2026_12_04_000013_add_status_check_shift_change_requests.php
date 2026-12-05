<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration shift_change_requests.status par DB CHECK lagati
     * hai (Master Report 10): is status column par koi DB CHECK
     * nahi tha — app ke har doosre status column par DB level par
     * CHECK hai (leaves, overtime, corrections) — is liye koi bug,
     * ghalat import ya raw SQL aisi status save kar sakta tha jise
     * app handle nahi kar sakta ('approve', 'done', ...), aur
     * live-unique index (jo status par key karta hai) khamoshi se usay cover karna band kar deta. Allowed flow hai pending ->
     * head_approved -> approved | rejected (ShiftChangeRequest model
     * + migration 000008 dekhein). PostgreSQL: ADD CONSTRAINT
     * (guarded — jo pehle se ho use skip karo, migration 000010
     * wala pattern). SQLite: poori table rebuild (migration 000011
     * wala pattern) — har column, FK aur index bilkul waisa hi
     * jaisa ab hai: employee_id ON DELETE RESTRICT (migration
     * 000010-restrict), from/to_shift_id ON DELETE SET NULL,
     * head/decided SET NULL, (employee_id, status) index aur partial
     * unique live index — plus status CHECK. Mojooda rows PEHLE
     * validate hoti hain: violation ho to migration zor se fail
     * hoti hai (pehle rows theek karo, phir dobara chalao), kabhi
     * khamoshi se nahi, aur copy ke beech mein aadhi nahi. down()
     * CHECK ke BAGHAIR rebuild karti hai (SQLite) / drop karti hai
     * (PostgreSQL), wohi guards ke saath.
     */
    /**
     * Migration aage barhao: shift_change_requests.status par CHECK lagao (PostgreSQL par ADD CONSTRAINT, SQLite par table rebuild).
     */
    public function up(): void
    {
        $this->assertNoViolations();

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            $this->addCheck('shift_change_requests', 'shift_change_requests_status_check', "status IN ('pending', 'head_approved', 'approved', 'rejected')");
            return;
        }

        if ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys=OFF');
            try {
                $this->rebuildShiftChanges(true);
            } finally {
                DB::statement('PRAGMA foreign_keys=ON');
            }
            $this->assertCheckPresent();
            return;
        }

        throw new \RuntimeException("Unsupported database driver for the shift-change status CHECK migration: {$driver} (supported: pgsql, sqlite).");
    }

    /**
     * Rollback: status CHECK hatao (PostgreSQL par drop, SQLite par CHECK ke baghair rebuild).
     */
    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            $this->dropCheck('shift_change_requests', 'shift_change_requests_status_check');
            return;
        }

        if ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys=OFF');
            try {
                $this->rebuildShiftChanges(false);
            } finally {
                DB::statement('PRAGMA foreign_keys=ON');
            }
            return;
        }
    }

    /** Pehle zor se fail ho (koi rebuild shuru hone se pehle) jab mojooda rows CHECK ko todti hon. */
    private function assertNoViolations(): void
    {
        $count = (int) (DB::selectOne("SELECT COUNT(*) AS c FROM shift_change_requests WHERE status NOT IN ('pending', 'head_approved', 'approved', 'rejected')")->c ?? 0);
        if ($count > 0) {
            throw new \RuntimeException("Migration 000013 (shift-change status CHECK): {$count} existing row(s) have a status outside ('pending', 'head_approved', 'approved', 'rejected') — fix the rows first, then re-run the migration.");
        }
    }

    /** Verify karo ke rebuild ki hui table ki SQL mein CHECK asal mein mojood hai. */
    private function assertCheckPresent(): void
    {
        $sql = (string) (DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'shift_change_requests'")?->sql ?? '');
        if (! str_contains($sql, 'shift_change_requests_status_check')) {
            throw new \RuntimeException('Migration 000013 (shift-change status CHECK): rebuilt table shift_change_requests is missing CHECK shift_change_requests_status_check — the rebuild did not carry the constraint.');
        }
    }

    /**
     * SQLite rebuild: shift_change_requests table dobara banao — status CHECK ke saath (ya baghair, $withCheck ke hisaab se).
     */
    private function rebuildShiftChanges(bool $withCheck): void
    {
        $statusCheck = $withCheck
            ? ", CONSTRAINT shift_change_requests_status_check CHECK (\"status\" IN ('pending', 'head_approved', 'approved', 'rejected'))"
            : '';

        Schema::dropIfExists('shift_change_requests_new');
        DB::statement("CREATE TABLE shift_change_requests_new (
            id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
            employee_id INTEGER NOT NULL,
            from_shift_id INTEGER NULL,
            to_shift_id INTEGER NULL,
            effective_from DATE NOT NULL,
            reason VARCHAR(1000) NOT NULL,
            status VARCHAR(255) NOT NULL DEFAULT 'pending',
            head_decided_by INTEGER NULL,
            head_decided_at DATETIME NULL,
            head_decision_note TEXT NULL,
            decided_by INTEGER NULL,
            decided_at DATETIME NULL,
            decision_note TEXT NULL,
            applied_at DATETIME NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE RESTRICT,
            FOREIGN KEY (from_shift_id) REFERENCES shifts (id) ON DELETE SET NULL,
            FOREIGN KEY (to_shift_id) REFERENCES shifts (id) ON DELETE SET NULL,
            FOREIGN KEY (head_decided_by) REFERENCES users (id) ON DELETE SET NULL,
            FOREIGN KEY (decided_by) REFERENCES users (id) ON DELETE SET NULL
            {$statusCheck}
        )");
        DB::statement('INSERT INTO shift_change_requests_new (id, employee_id, from_shift_id, to_shift_id, effective_from, reason, status, head_decided_by, head_decided_at, head_decision_note, decided_by, decided_at, decision_note, applied_at, created_at, updated_at) SELECT id, employee_id, from_shift_id, to_shift_id, effective_from, reason, status, head_decided_by, head_decided_at, head_decision_note, decided_by, decided_at, decision_note, applied_at, created_at, updated_at FROM shift_change_requests');
        Schema::drop('shift_change_requests');
        Schema::rename('shift_change_requests_new', 'shift_change_requests');
        DB::statement('CREATE INDEX shift_change_requests_employee_id_status_index ON shift_change_requests (employee_id, status)');
        DB::statement("CREATE UNIQUE INDEX shift_changes_live_unique ON shift_change_requests (employee_id, effective_from) WHERE status IN ('pending', 'head_approved', 'approved')");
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
            throw new \RuntimeException("Migration 000013 (shift-change status CHECK): cannot add CHECK {$name} on {$table} — existing rows violate it, or the statement is unsupported: {$e->getMessage()}", 0, $e);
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
