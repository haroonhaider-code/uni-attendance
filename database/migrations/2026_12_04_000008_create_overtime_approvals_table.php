<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Yeh migration overtime_approvals table banati hai (Payroll
 * Export, Haroon 2026-12-04): ek OT entry = ek employee + ek
 * date. Payroll export mein sirf status = approved gin-ti hai — shift ke baad ke raw hours apne aap kabhi nahi ginte. Unapproved
 * (pending / rejected) OT export mein alag 'not counted' dikhaya
 * jata hai, approved total mein kabhi add nahi hota.
 */
return new class extends Migration
{
    /**
     * Migration aage barhao: overtime_approvals table banao (ek employee + ek date par sirf ek OT record).
     */
    public function up(): void
    {
        Schema::create('overtime_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unsignedInteger('minutes');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->text('note')->nullable();
            $table->text('decision_note')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            // Ek employee ke ek din ki sirf ek OT record — payroll sum
            // ek hi din ko do dafa gin hi nahi sakta.
            $table->unique(['employee_id', 'date']);
            $table->index(['status', 'date']);
        });
    }

    /**
     * Rollback: overtime_approvals table hatao.
     */
    public function down(): void
    {
        Schema::dropIfExists('overtime_approvals');
    }
};
