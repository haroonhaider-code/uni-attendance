<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Acting Head / temporary delegation (Haroon, 2026-12-06, Phase 3):
 * super_admin temporarily gives a user a Department Head's rights
 * for ONE department, with an expiry date.
 *
 * One row = one user delegated to one department. `revoked_at` is
 * set when super_admin ends it early; otherwise the row simply
 * stops being active once `expires_at` has passed (enforced at the
 * gate check, never by a cleanup job - an expired row is inert).
 *
 * Expiry is a DATE: the delegation works through that date
 * (end of day) and stops the day after. `granted_by` is who gave
 * it (audit trail); it nulls if that login is ever deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delegations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->date('expires_at');
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'department_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delegations');
    }
};
