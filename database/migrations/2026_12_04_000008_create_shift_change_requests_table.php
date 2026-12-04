<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Shift Change Requests (Haroon, 2026-12-04).
     *
     * shift_change_requests: one row per request. Status flow:
     * pending -> head_approved (Department Head, first step) ->
     * approved (HR/Admin, final — only this step changes the
     * employee's shift) | rejected (final at either step).
     *
     * - from_shift_id / to_shift_id: the shift moved FROM (captured
     *   at filing) and TO. Both nullable-on-delete: deleting a shift
     *   must never delete the request history.
     * - effective_from: the date the new shift starts. The final
     *   approval applies the change immediately when the date is due,
     *   otherwise the daily `shift-changes:apply-due` command applies
     *   it on the date (applied_at records when it actually landed).
     * - head_decided_*: the first-step (Department Head) decision.
     *   decided_*: the final (HR/Admin) decision.
     * - The approved requests ARE the shift history: from -> to,
     *   effective date and both deciders are kept forever. Nothing
     *   is ever silently overwritten — the employee's shift_id only
     *   changes inside the final-approval transaction, with an audit
     *   entry ('shift-change.applied') recording old -> new.
     *
     * Duplicate backstop (same pattern as migration 2026_12_04_000002
     * for corrections): a partial unique index on (employee_id,
     * effective_from) for live statuses — at most ONE live request
     * per employee per effective date. Re-filing after a REJECTION
     * stays allowed (rejected rows are not in the index). The table
     * is brand new, so no violation check is needed here.
     *
     * MySQL: NO-OP for the index (MySQL has no partial indexes).
     * MySQL is NOT a supported target (SQLite on the laptop,
     * PostgreSQL on the university server); the early return exists
     * only so the migration does not crash on a stray MySQL
     * connection.
     */
    public function up(): void
    {
        Schema::create('shift_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_shift_id')->nullable()->constrained('shifts')->nullOnDelete();
            $table->foreignId('to_shift_id')->constrained('shifts')->cascadeOnDelete();
            $table->date('effective_from');
            $table->string('reason', 1000);
            $table->string('status')->default('pending');
            $table->foreignId('head_decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('head_decided_at')->nullable();
            $table->text('head_decision_note')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'status']);
        });

        $driver = Schema::getConnection()->getDriverName();
        if ($driver !== 'mysql') {
            DB::statement('DROP INDEX IF EXISTS shift_changes_live_unique');
            DB::statement("CREATE UNIQUE INDEX shift_changes_live_unique ON shift_change_requests (employee_id, effective_from) WHERE status IN ('pending', 'head_approved', 'approved')");
            $this->verifyLiveIndexDefinition();
        }
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver !== 'mysql') {
            DB::statement('DROP INDEX IF EXISTS shift_changes_live_unique');
        }

        Schema::dropIfExists('shift_change_requests');
    }

    /**
     * Verify the live index definition after creation — its WHERE
     * clause must name all three live statuses, or the duplicate
     * protection is silently wrong (same trap as migration
     * 2026_12_04_000002).
     */
    private function verifyLiveIndexDefinition(): void
    {
        $def = $this->indexDefinition('shift_changes_live_unique');
        if (! str_contains($def, 'pending') || ! str_contains($def, 'head_approved') || ! str_contains($def, 'approved')) {
            throw new \RuntimeException("Migration 000008: the live shift-change index was created with the wrong definition: {$def} — expected a partial unique index on (employee_id, effective_from) WHERE status IN ('pending', 'head_approved', 'approved').");
        }
    }

    /** The live definition of a partial index, driver-neutral. */
    private function indexDefinition(string $index): string
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'sqlite') {
            return (string) (DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'index' AND name = ?", [$index])?->sql ?? '');
        }

        return (string) (DB::selectOne('SELECT indexdef AS sql FROM pg_indexes WHERE indexname = ?', [$index])?->sql ?? '');
    }
};
