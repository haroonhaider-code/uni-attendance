<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Role Rights (Haroon, 2026-12-06): role-level permission overrides.
 *
 * One row per (role, permission). A row only ever exists because a
 * super_admin saved the Role Rights page - the DEFAULTS live in
 * App\Models\RolePermission::TOGGLES, so a fresh table (no rows)
 * behaves exactly like today's hard-coded gates. That is deliberate:
 * a seeded granted=false row would be indistinguishable from a
 * super_admin explicitly turning a right OFF - and an explicit OFF
 * must beat a per-user grant (see RolePermission::allowsForUser()).
 * The seeder therefore writes only the granted=true defaults.
 *
 * `permission` stores the Role Rights toggle key (e.g.
 * 'security-roster', which drives BOTH the view-security-roster
 * and manage-security-roster gates). The table is generic by role,
 * so other roles need no schema change (Phase 2: hr / it /
 * employee).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_permissions', function (Blueprint $table) {
            $table->id();
            $table->string('role');
            $table->string('permission');
            $table->boolean('granted')->default(true);
            $table->timestamps();
            $table->unique(['role', 'permission']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_permissions');
    }
};
