<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration un values par database CHECK lagati hai jinhein
     * app pehle se validate karta hai (Master Report 8 P1-25) —
     * taake koi bug, ghalat import ya raw SQL aisi value save hi na
     * kar sake jise app handle nahi kar sakta:
     * - devices.verification_mode IN (fingerprint, card, face,
     *   fingerprint_card, face_card)
     * - devices.offline_threshold_minutes BETWEEN 1 AND 1440
     *   (nullable — NULL ka matlab 'default use karo')
     * - leave_encashments.type IN (casual, earned, sick) aur
     *   status IN (paid, unpaid)
     * - overtime_approvals.minutes BETWEEN 1 AND 720 (12 ghante —
     *   OvertimeApprovalController mein app cap)
     * PostgreSQL + MySQL: ADD CONSTRAINT (guarded — jo constraint
     * pehle se ho use skip karo). SQLite: SKIP — SQLite maujooda
     * table mein CHECK add nahi kar sakta bina poori rebuild ke,
     * aur sirf CHECKs ke liye chaar tables rebuild karna faide se
     * zyada risk hai; laptop par app-level validation hi protection
     * hai. Skip log hota hai, khamoshi se nahi. Har ADD se pehle
     * mojooda rows validate hoti hain — violation ho to migration
     * zor se fail hoti hai (pehle rows theek karo, phir dobara
     * chalao), kabhi khamoshi se nahi.
     *
     */
    /**
     * Migration aage barhao: PostgreSQL/MySQL par value CHECKs lagao (SQLite par skip — log ke saath).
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

    /**
     * Rollback: paanchon value CHECKs hatao (SQLite par no-op).
     */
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

    /** CHECK add karo — jo pehle se ho use skip karo. */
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

    /** CHECK drop karo — jo na ho use skip karo. */
    private function dropCheck(string $table, string $name): void
    {
        if (! $this->constraintExists($table, $name)) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'pgsql') {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
        } else {
            // MySQL 8.0.16+: DROP CHECK hi syntax hai (CHECKs ke liye
            // DROP CONSTRAINT wahan nahi hota).
            DB::statement("ALTER TABLE {$table} DROP CHECK {$name}");
        }
    }

    /** Sach hai jab naam wala CHECK pehle se mojood ho. */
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
