<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Master Report 8 P1-25: database CHECK constraints for the
     * values the app already validates — so a bug, a bad import or
     * raw SQL can never store a value the app cannot handle:
     * - devices.verification_mode IN (fingerprint, card, face,
     *   fingerprint_card, face_card) — the K40 Pro has no face
     *   camera, so 'face' alone is a data error, not a mode.
     * - devices.offline_threshold_minutes BETWEEN 1 AND 1440
     *   (nullable — NULL means "use the default").
     * - leave_encashments.type IN (casual, earned, sick) AND
     *   status IN (paid, unpaid).
     * - overtime_approvals.minutes BETWEEN 1 AND 720 (12 hours —
     *   the app cap in OvertimeApprovalController).
     *
     * PostgreSQL + MySQL: ADD CONSTRAINT (guarded — a constraint
     * that already exists is skipped). SQLite: SKIPPED — SQLite
     * cannot add a CHECK to an existing table without a full
     * rebuild, and rebuilding four tables just for CHECKs risks
     * more than it protects; the app-level validation is the only
     * protection on the laptop. The skip is logged, not silent.
     * Every ADD validates existing rows first — a violation fails
     * the migration loudly (fix the rows, then re-run), never
     * silently.
     */
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            Log::info('Migration 000010 (value checks): SQLite cannot add CHECK constraints to existing tables without a rebuild — skipped on purpose; app-level validation remains the protection on the laptop. See DEPLOY.md §4c.');
            return;
        }

        $this->addCheck('devices', 'devices_verification_mode_check', "verification_mode IN ('fingerprint', 'card', 'face', 'fingerprint_card', 'face_card')");
        $this->addCheck('devices', 'devices_offline_threshold_check', '(offline_threshold_minutes IS NULL OR (offline_threshold_minutes BETWEEN 1 AND 1440))');
        $this->addCheck('leave_encashments', 'leave_encashments_type_check', "type IN ('casual', 'earned', 'sick')");
        $this->addCheck('leave_encashments', 'leave_encashments_status_check', "status IN ('paid', 'unpaid')");
        $this->addCheck('overtime_approvals', 'overtime_approvals_minutes_check', '(minutes BETWEEN 1 AND 720)');
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            return;
        }

        $this->dropCheck('devices', 'devices_verification_mode_check');
        $this->dropCheck('devices', 'devices_offline_threshold_check');
        $this->dropCheck('leave_encashments', 'leave_encashments_type_check');
        $this->dropCheck('leave_encashments', 'leave_encashments_status_check');
        $this->dropCheck('overtime_approvals', 'overtime_approvals_minutes_check');
    }

    /** Add a CHECK constraint, skipping it when it already exists. */
    private function addCheck(string $table, string $name, string $expression): void
    {
        if ($this->constraintExists($table, $name)) {
            return;
        }

        try {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$expression})");
        } catch (\Throwable $e) {
            throw new \RuntimeException("Migration 000010 (value checks): cannot add CHECK {$name} on {$table} — existing rows violate it, or the statement is unsupported: {$e->getMessage()}", 0, $e);
        }
    }

    /** Drop a CHECK constraint, skipping it when it does not exist. */
    private function dropCheck(string $table, string $name): void
    {
        if (! $this->constraintExists($table, $name)) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'pgsql') {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
        } else {
            // MySQL 8.0.16+: DROP CHECK is the syntax (DROP
            // CONSTRAINT does not exist for CHECKs there).
            DB::statement("ALTER TABLE {$table} DROP CHECK {$name}");
        }
    }

    /** True when the named CHECK constraint already exists. */
    private function constraintExists(string $table, string $name): bool
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'pgsql') {
            return (bool) DB::selectOne(
                'SELECT 1 FROM pg_constraint WHERE conrelid = ?::regclass AND conname = ?',
                [$table, $name]
            );
        }

        // MySQL: information_schema.table_constraints.
        return (bool) DB::selectOne(
            'SELECT 1 FROM information_schema.table_constraints WHERE table_schema = DATABASE() AND table_name = ? AND constraint_name = ? AND constraint_type = ?',
            [$table, $name, 'CHECK']
        );
    }
};
