<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Master Report 8 P1: the leave head-approval identity was lost.
     *
     * LeaveController::approve() (head step) and finalApprove() both
     * wrote decided_by/decided_at, so the moment HR final-approved a
     * leave, the Department Head who approved it first was
     * overwritten and unrecoverable. The head decision now lives in
     * its own columns — head_decided_by / head_decided_at /
     * head_decision_note — set at the head step and never touched
     * again (same pattern as PunchCorrectionRequest and
     * ShiftChangeRequest, migration 2026_12_04_000007). The leave
     * detail page shows the head approver from these columns.
     *
     * NEW migration (never an edit of an old one): the leaves table
     * already exists on Haroon's laptop, so the columns are added
     * here, guarded by hasColumn so a re-run is safe.
     */
    public function up(): void
    {
        Schema::table('leaves', function (Blueprint $table) {
            if (! Schema::hasColumn('leaves', 'head_decided_by')) {
                $table->foreignId('head_decided_by')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('leaves', 'head_decided_at')) {
                $table->timestamp('head_decided_at')->nullable();
            }
            if (! Schema::hasColumn('leaves', 'head_decision_note')) {
                $table->text('head_decision_note')->nullable();
            }
        });
    }

    public function down(): void
    {
        // Master Report 8 P2: guard the rollback the same way up()
        // is guarded — dropping a column that is not there fails
        // the rollback instead of being a no-op.
        Schema::table('leaves', function (Blueprint $table) {
            $drop = [];
            foreach (['head_decided_by', 'head_decided_at', 'head_decision_note'] as $column) {
                if (Schema::hasColumn('leaves', $column)) {
                    $drop[] = $column;
                }
            }
            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};
