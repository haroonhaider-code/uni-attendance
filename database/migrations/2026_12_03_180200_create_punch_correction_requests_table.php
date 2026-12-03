<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Round 5 P1 #17: Punch Correction Requests (missed-punch flow).
     *
     * An employee whose fingerprint punch was missed asks for a
     * correction: date + claimed In and/or Out time + reason. An admin
     * approves (the claimed punches are created, audit-logged) or
     * rejects (decision note required). Punches themselves stay
     * append-only — a correction only ADDS punches, never edits or
     * deletes history.
     */
    public function up(): void
    {
        // Round 6 (Panel Round 5, IT FAIL): the old up() had no
        // hasTable guard — a half-finished migrate that created the
        // table and then died would fail every later migrate with
        // "table already exists" (the 160500/170000 pattern). Skip
        // creation when the table is already there.
        if (Schema::hasTable('punch_correction_requests')) {
            return;
        }

        Schema::create('punch_correction_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->time('claimed_in')->nullable();
            $table->time('claimed_out')->nullable();
            $table->text('reason');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('punch_correction_requests');
    }
};
