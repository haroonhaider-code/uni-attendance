<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Master Report 10: shift_change_requests.status had no DB
     * CHECK - every other status column in the app is CHECK-guarded
     * at the DB level (leaves, overtime, corrections), so a bug, a
     * bad import or raw SQL could store a status the app cannot
     * handle ('approve', 'done', ...), and the live-unique index
     * (which keys off status) would silently stop covering it.
     * The allowed flow is pending -> head_approved -> approved |
     * rejected (see ShiftChangeRequest model + migration 000008).
     *
     * PostgreSQL: ADD CONSTRAINT (guarded - skipped when it already
     * exists, same pattern as migration 000010). SQLite: full table
     * rebuild (same pattern as migration 000011), carrying EVERY
     * column, FK and index exactly as they currently stand -
     * employee_id ON DELETE RESTRICT (migration 000010-restrict),
     * from/to_shift_id ON DELETE SET NULL, head/decided SET NULL,
     * the (employee_id, status) index and the partial unique live
     * index - plus the status CHECK. Existing rows are validated
     * FIRST: a violation fails the migration loudly (fix the rows,
     * then re-run), never silently, and never halfway through a
     * copy. down() rebuilds WITHOUT the CHECK (SQLite) / drops it
     * (PostgreSQL), guarded the same way.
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

    /** Fail loudly (before any rebuild) when existing rows violate the CHECK. */
    private function assertNoViolations(): void
    {
        $count = (int) (DB::selectOne("SELECT COUNT(*) AS c FROM shift_change_requests WHERE status NOT IN ('pending', 'head_approved', 'approved', 'rejected')")->c ?? 0);
        if ($count > 0) {
            throw new \RuntimeException("Migration 000013 (shift-change status CHECK): {$count} existing row(s) have a status outside ('pending', 'head_approved', 'approved', 'rejected') - fix the rows first, then re-run the migration.");
        }
    }

    /** Verify the rebuilt table's SQL actually carries the CHECK. */
    private function assertCheckPresent(): void
    {
        $sql = (string) (DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'shift_change_requests'")?->sql ?? '');
        if (! str_contains($sql, 'shift_change_requests_status_check')) {
            throw new \RuntimeException('Migration 000013 (shift-change status CHECK): rebuilt table shift_change_requests is missing CHECK shift_change_requests_status_check - the rebuild did not carry the constraint.');
        }
    }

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

    /** Add a CHECK constraint, skipping it when it already exists (PostgreSQL). */
    private function addCheck(string $table, string $name, string $expression): void
    {
        if ($this->constraintExists($table, $name)) {
            return;
        }

        try {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$expression})");
        } catch (\Throwable $e) {
            throw new \RuntimeException("Migration 000013 (shift-change status CHECK): cannot add CHECK {$name} on {$table} - existing rows violate it, or the statement is unsupported: {$e->getMessage()}", 0, $e);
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
