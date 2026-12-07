<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Device ingestion log (Haroon, 2026-12-06 - ADMS ingestion build).
 *
 * WHAT THIS IS FOR: one row per attendance line a device pushes, so
 * the admin can see exactly what arrived and what happened to it -
 * accepted (punch stored), duplicate (already on file, ignored),
 * or rejected (unknown PIN, inactive employee, out-of-window time,
 * malformed line, unknown device). This is the debuggable record the
 * morning on-site test needs: if a punch does not appear on the
 * Attendance page, this table says why.
 *
 * WHAT THIS IS NOT FOR: this is NOT a copy of the punch itself (the
 * punch lives in `attendance_punches`), and it is NOT a request log -
 * it stores only the parsed line's own fields (PIN, punch time,
 * status, verify code). It NEVER stores fingerprint templates or
 * images - the endpoint rejects those payloads before they reach
 * here (see docs/BIOMETRIC-POLICY.md). It is also NOT an audit log:
 * admin actions are audit-logged separately in `audit_logs`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_ingestion_logs', function (Blueprint $table) {
            $table->id();
            // Null when the serial did not match any device - the row
            // itself is still the evidence that an unknown device
            // tried to push.
            $table->foreignId('device_id')->nullable()->constrained()->nullOnDelete();
            // Serial as the device sent it (may not match a device).
            $table->string('serial')->nullable();
            // The PIN (employee number) from the pushed line, as sent.
            $table->string('employee_pin')->nullable();
            // The punch time from the pushed line (device clock).
            $table->timestamp('punch_time')->nullable();
            // accepted | duplicate | rejected - see
            // DeviceIngestionLog::RESULTS for the full list.
            $table->string('result', 32);
            // Machine-readable reason for a duplicate/rejection
            // (e.g. unknown_employee, out_of_window, invalid_line).
            $table->string('reason', 64)->nullable();
            // The verbatim tab-separated line as pushed - only the
            // punch fields (PIN/time/status/verify), never a template.
            $table->text('raw_line')->nullable();
            $table->timestamps();

            $table->index(['device_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_ingestion_logs');
    }
};
