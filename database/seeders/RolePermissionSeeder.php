<?php

namespace Database\Seeders;

use App\Models\RolePermission;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

/**
 * Role Rights defaults (Haroon, 2026-12-06).
 *
 * Writes ONLY the granted=true defaults from
 * RolePermission::TOGGLES - idempotent (updateOrCreate), safe to
 * re-run. A default of false gets NO row on purpose: the fallback
 * in RolePermission already returns the default, and a stored
 * granted=false row would be indistinguishable from a super_admin
 * explicitly turning that right OFF - which must beat a per-user
 * grant (plan §2). Rows appear only when super_admin saves the
 * Role Rights page (or when a true default is seeded here).
 */
class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('role_permissions')) {
            $this->command?->warn('role_permissions table does not exist yet - run `php artisan migrate` first, then re-run `php artisan db:seed`.');

            return;
        }

        foreach (RolePermission::ROLES as $role) {
            foreach (RolePermission::toggleDefinitions($role) as $key => $meta) {
                if (! ($meta['default'] ?? false)) {
                    continue;
                }
                RolePermission::updateOrCreate(
                    ['role' => $role, 'permission' => $key],
                    ['granted' => true]
                );
            }
        }
    }
}
