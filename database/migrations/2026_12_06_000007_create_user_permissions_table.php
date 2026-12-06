<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-user rights (Haroon, 2026-12-06): individual grants on top of
 * a user's role. Generic by design — (user_id, permission, granted)
 * — so it can carry grants for any role later, not just IT.
 *
 * Default: no rows, nothing granted. A tick on the user edit page
 * ADDS a right that user does not have by role; it can never remove
 * a right the role already has (removal lives at role level, in
 * role_permissions). A row is written for every checkbox on the
 * user's checklist when super_admin saves it (granted true/false),
 * so revoking is a real row flip, not a silent delete.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('permission');
            $table->boolean('granted')->default(false);
            $table->timestamps();
            $table->unique(['user_id', 'permission']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_permissions');
    }
};
