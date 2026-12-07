<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Maker-checker (Haroon, 2026-12-06, Phase 3): sensitive actions
 * need a SECOND admin's approval before they apply.
 *
 * One row = one requested action. `action` names the action
 * (employee.delete, backup.restore, overtime.approve). `payload`
 * holds exactly what the execution needs (employee id, backup
 * file, overtime entry id) - the action itself runs only when a
 * second admin approves, from this row. `target_type` /
 * `target_id` point at the record the action is about, for the
 * list view. `status` is pending / approved / rejected.
 * `approver_id` is who decided (never the requester - enforced
 * in the controller, not just by hiding the button).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_requests', function (Blueprint $table) {
            $table->id();
            $table->string('action');
            $table->foreignId('requester_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status')->default('pending');
            $table->string('target_type')->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('description');
            $table->json('payload')->nullable();
            $table->string('decision_note')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_requests');
    }
};
