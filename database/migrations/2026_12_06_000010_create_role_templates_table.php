<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Role templates (Haroon, 2026-12-06, Phase 3): one-click presets
 * for a role's rights. super_admin creates/edits them; applying one
 * to a user sets that user's role and grants in one click.
 *
 * `rights` is JSON with two keys: `role` (role-level toggles for
 * the template's role, same keys as role_permissions) and `user`
 * (per-user grant names for that role, same keys as the
 * user_permissions checklist). Both are stored so a template is a
 * complete preset for the role - applying it writes both layers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('role');
            $table->text('description')->nullable();
            $table->json('rights');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_templates');
    }
};
