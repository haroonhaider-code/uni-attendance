<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Regularisation Flow, two-step approval (2026-12-04):
     * the department head approves first and forwards the request
     * to HR; HR/Admin give the final approval, which creates the
     * punches.
     *
     * The head decision is recorded in head_decided_* — the
     * status enum is deliberately NOT extended. A fourth enum
     * value would need an enum alter, which SQLite cannot do
     * without a table rebuild: a forwarded request stays status
     * 'pending' with head_decided_at set, so the duplicate rule
     * (scopeLive + partial unique index on pending/approved)
     * keeps covering it with no index change at all.
     */
    public function up(): void
    {
        // Master Report 10: hasColumn guards — a re-run (or a
        // half-finished first run) used to die with "column already
        // exists". Behaviour on a fresh migrate is unchanged.
        Schema::table('punch_correction_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('punch_correction_requests', 'head_decided_by')) {
                $table->foreignId('head_decided_by')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('punch_correction_requests', 'head_decided_at')) {
                $table->timestamp('head_decided_at')->nullable();
            }
            if (! Schema::hasColumn('punch_correction_requests', 'head_decision_note')) {
                $table->text('head_decision_note')->nullable();
            }
        });
    }

    public function down(): void
    {
        // Master Report 10: guard the rollback the same way up()
        // is guarded — dropping a column that is not there fails
        // the rollback instead of being a no-op.
        Schema::table('punch_correction_requests', function (Blueprint $table) {
            $drop = [];
            foreach (['head_decided_by', 'head_decided_at', 'head_decision_note'] as $column) {
                if (Schema::hasColumn('punch_correction_requests', $column)) {
                    $drop[] = $column;
                }
            }
            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};
