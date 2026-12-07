<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Panel FAIL 2 (Master Report 8 panel round): migration
     * 2026_12_04_000010_add_value_checks SKIPPED SQLite entirely -
     * "SQLite cannot add a CHECK to an existing table without a
     * full rebuild" - so on the laptop (SQLite) the value CHECKs
     * were never enforced at the DB level and only app validation
     * stood between a bad import / raw SQL and a bad row.
     *
     * This migration does the rebuild that 000010 declined: on
     * SQLite ONLY, devices, leave_encashments and
     * overtime_approvals are each rebuilt (repo pattern,
     * migrations 210100 / 000006 / 000009 / 000010-restrict)
     * carrying EVERY column, FK, index and partial unique exactly
     * as they currently stand, plus the five CHECKs from 000010:
     * - devices.verification_mode IN (fingerprint, card, face,
     *   fingerprint_card, face_card)
     * - devices.offline_threshold_minutes IS NULL OR BETWEEN 1 AND 1440
     * - leave_encashments.type IN (casual, earned, sick)
     * - leave_encashments.status IN (paid, unpaid)
     * - overtime_approvals.minutes BETWEEN 1 AND 720
     *
     * Carried state (do NOT "simplify" it):
     * - devices keeps its connection_type enum CHECK and its unique
     *   serial; verification_mode defaults to 'fingerprint'.
     * - leave_encashments keeps employee_id NULLABLE with
     *   ON DELETE SET NULL (migration 000009 - Paid markers survive
     *   a deleted employee) and its unique (employee_id, year,
     *   type); it has NO separate employee_id / paid_by indexes
     *   (the 000009 rebuild recreated only the unique index).
     * - overtime_approvals keeps employee_id ON DELETE RESTRICT
     *   (migration 000010-restrict), its (status, date) index and
     *   its (employee_id, date) pending+approved partial unique
     *   (migration 000010-fix-overtime-unique), plus its status
     *   CHECK from the 000010-restrict rebuild.
     *
     * PostgreSQL / MySQL: no-op - 000010 already added the CHECKs
     * there with ALTER TABLE. Every rebuild validates existing
     * rows FIRST - a violation fails the migration loudly (fix the
     * rows, then re-run), never silently, and never halfway
     * through a copy. down() rebuilds all three tables WITHOUT
     * the five CHECKs (the pre-000011 state).
     */
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            return;
        }

        $this->assertNoViolations();
        DB::statement('PRAGMA foreign_keys=OFF');
        try {
            $this->rebuildDevices(true);
            $this->rebuildLeaveEncashments(true);
            $this->rebuildOvertime(true);
        } finally {
            DB::statement('PRAGMA foreign_keys=ON');
        }
        $this->assertChecksPresent();
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            return;
        }

        DB::statement('PRAGMA foreign_keys=OFF');
        try {
            $this->rebuildDevices(false);
            $this->rebuildLeaveEncashments(false);
            $this->rebuildOvertime(false);
        } finally {
            DB::statement('PRAGMA foreign_keys=ON');
        }
    }

    /** Fail loudly (before any rebuild) when existing rows violate a CHECK. */
    private function assertNoViolations(): void
    {
        $checks = [
            'devices.verification_mode' => "SELECT COUNT(*) AS c FROM devices WHERE verification_mode NOT IN ('fingerprint', 'card', 'face', 'fingerprint_card', 'face_card')",
            'devices.offline_threshold_minutes' => 'SELECT COUNT(*) AS c FROM devices WHERE offline_threshold_minutes IS NOT NULL AND (offline_threshold_minutes < 1 OR offline_threshold_minutes > 1440)',
            'leave_encashments.type' => "SELECT COUNT(*) AS c FROM leave_encashments WHERE type NOT IN ('casual', 'earned', 'sick')",
            'leave_encashments.status' => "SELECT COUNT(*) AS c FROM leave_encashments WHERE status NOT IN ('paid', 'unpaid')",
            'overtime_approvals.minutes' => 'SELECT COUNT(*) AS c FROM overtime_approvals WHERE minutes IS NULL OR minutes NOT BETWEEN 1 AND 720',
        ];

        foreach ($checks as $label => $sql) {
            $count = (int) (DB::selectOne($sql)->c ?? 0);
            if ($count > 0) {
                throw new \RuntimeException("Migration 000011 (value checks on SQLite): {$count} existing row(s) violate the CHECK on {$label} - fix the rows first, then re-run the migration.");
            }
        }
    }

    /** Verify each rebuilt table's SQL actually carries its named CHECK(s). */
    private function assertChecksPresent(): void
    {
        $expected = [
            'devices' => ['devices_verification_mode_check', 'devices_offline_threshold_check'],
            'leave_encashments' => ['leave_encashments_type_check', 'leave_encashments_status_check'],
            'overtime_approvals' => ['overtime_approvals_minutes_check'],
        ];

        foreach ($expected as $table => $names) {
            $sql = (string) (DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?", [$table])?->sql ?? '');
            foreach ($names as $name) {
                if (! str_contains($sql, $name)) {
                    throw new \RuntimeException("Migration 000011 (value checks on SQLite): rebuilt table {$table} is missing CHECK {$name} - the rebuild did not carry the constraint.");
                }
            }
        }
    }

    private function rebuildDevices(bool $withChecks): void
    {
        $modeCheck = $withChecks
            ? ", CONSTRAINT devices_verification_mode_check CHECK (\"verification_mode\" IN ('fingerprint', 'card', 'face', 'fingerprint_card', 'face_card'))"
            : '';
        $thresholdCheck = $withChecks
            ? ", CONSTRAINT devices_offline_threshold_check CHECK (\"offline_threshold_minutes\" IS NULL OR (\"offline_threshold_minutes\" BETWEEN 1 AND 1440))"
            : '';

        Schema::dropIfExists('devices_new');
        DB::statement("CREATE TABLE devices_new (
            id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
            name VARCHAR(255) NOT NULL,
            brand VARCHAR(255) NOT NULL,
            model VARCHAR(255) NULL,
            serial VARCHAR(255) NULL,
            ip_address VARCHAR(255) NULL,
            port INTEGER NOT NULL DEFAULT 4370,
            connection_type VARCHAR(255) NOT NULL CHECK (\"connection_type\" IN ('adms_push', 'sdk_pull', 'isapi', 'biostar_api', 'csv_usb')),
            verification_mode VARCHAR(255) NOT NULL DEFAULT 'fingerprint',
            offline_threshold_minutes INTEGER NULL,
            offline_alerts_enabled INTEGER NOT NULL DEFAULT 1,
            is_active INTEGER NOT NULL DEFAULT 1,
            last_seen_at DATETIME NULL,
            offline_since DATETIME NULL,
            offline_alert_sent_at DATETIME NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL
            {$modeCheck}{$thresholdCheck}
        )");
        DB::statement('INSERT INTO devices_new (id, name, brand, model, serial, ip_address, port, connection_type, verification_mode, offline_threshold_minutes, offline_alerts_enabled, is_active, last_seen_at, offline_since, offline_alert_sent_at, created_at, updated_at) SELECT id, name, brand, model, serial, ip_address, port, connection_type, verification_mode, offline_threshold_minutes, offline_alerts_enabled, is_active, last_seen_at, offline_since, offline_alert_sent_at, created_at, updated_at FROM devices');
        Schema::drop('devices');
        Schema::rename('devices_new', 'devices');
        DB::statement('CREATE UNIQUE INDEX devices_serial_unique ON devices (serial)');
    }

    private function rebuildLeaveEncashments(bool $withChecks): void
    {
        $typeCheck = $withChecks
            ? ", CONSTRAINT leave_encashments_type_check CHECK (\"type\" IN ('casual', 'earned', 'sick'))"
            : '';
        $statusCheck = $withChecks
            ? ", CONSTRAINT leave_encashments_status_check CHECK (\"status\" IN ('paid', 'unpaid'))"
            : '';

        Schema::dropIfExists('leave_encashments_new');
        DB::statement("CREATE TABLE leave_encashments_new (
            id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
            employee_id INTEGER NULL,
            year INTEGER NOT NULL,
            type VARCHAR(255) NOT NULL,
            encashable_days NUMERIC(8, 1) NOT NULL DEFAULT 0,
            rate_per_day NUMERIC(10, 2) NULL,
            amount NUMERIC(12, 2) NOT NULL DEFAULT 0,
            status VARCHAR(255) NOT NULL DEFAULT 'unpaid',
            paid_by INTEGER NULL,
            paid_at DATETIME NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE SET NULL,
            FOREIGN KEY (paid_by) REFERENCES users (id) ON DELETE SET NULL
            {$typeCheck}{$statusCheck}
        )");
        DB::statement('INSERT INTO leave_encashments_new (id, employee_id, year, type, encashable_days, rate_per_day, amount, status, paid_by, paid_at, created_at, updated_at) SELECT id, employee_id, year, type, encashable_days, rate_per_day, amount, status, paid_by, paid_at, created_at, updated_at FROM leave_encashments');
        Schema::drop('leave_encashments');
        Schema::rename('leave_encashments_new', 'leave_encashments');
        DB::statement('CREATE UNIQUE INDEX leave_encashments_employee_id_year_type_unique ON leave_encashments (employee_id, year, type)');
    }

    private function rebuildOvertime(bool $withChecks): void
    {
        $minutesCheck = $withChecks
            ? ", CONSTRAINT overtime_approvals_minutes_check CHECK (\"minutes\" BETWEEN 1 AND 720)"
            : '';

        Schema::dropIfExists('overtime_approvals_new');
        DB::statement("CREATE TABLE overtime_approvals_new (
            id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
            employee_id INTEGER NOT NULL,
            date DATE NOT NULL,
            minutes INTEGER NOT NULL,
            status VARCHAR(255) NOT NULL DEFAULT 'pending' CHECK (\"status\" IN ('pending', 'approved', 'rejected')),
            note TEXT NULL,
            decision_note TEXT NULL,
            decided_by INTEGER NULL,
            decided_at DATETIME NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE RESTRICT,
            FOREIGN KEY (decided_by) REFERENCES users (id) ON DELETE SET NULL
            {$minutesCheck}
        )");
        DB::statement('INSERT INTO overtime_approvals_new (id, employee_id, date, minutes, status, note, decision_note, decided_by, decided_at, created_at, updated_at) SELECT id, employee_id, date, minutes, status, note, decision_note, decided_by, decided_at, created_at, updated_at FROM overtime_approvals');
        Schema::drop('overtime_approvals');
        Schema::rename('overtime_approvals_new', 'overtime_approvals');
        DB::statement('CREATE INDEX overtime_approvals_employee_id_index ON overtime_approvals (employee_id)');
        DB::statement('CREATE INDEX overtime_approvals_decided_by_index ON overtime_approvals (decided_by)');
        DB::statement('CREATE INDEX overtime_approvals_status_date_index ON overtime_approvals (status, date)');
        DB::statement("CREATE UNIQUE INDEX overtime_approvals_live_unique ON overtime_approvals (employee_id, date) WHERE status IN ('pending', 'approved')");
    }
};
