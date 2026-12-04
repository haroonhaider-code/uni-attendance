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
        Schema::table('punch_correction_requests', function (Blueprint $table) {
            $table->foreignId('head_decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('head_decided_at')->nullable();
            $table->text('head_decision_note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('punch_correction_requests', function (Blueprint $table) {
            $table->dropColumn(['head_decided_by', 'head_decided_at', 'head_decision_note']);
        });
    }
};
