<?php

namespace Database\Seeders;

use App\Models\RolePermission;
use App\Models\RoleTemplate;
use App\Models\UserPermission;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

/**
 * Role templates seed (Haroon, 2026-12-06, Phase 3).
 *
 * Seeds ONE template: "Security Head" - the standard preset for a
 * Department Head of the Security department (per the plan
 * inventory). Idempotent (firstOrCreate by name): re-running the
 * seeder never duplicates it and never overwrites a super_admin's
 * edits to the template.
 *
 * Exact contents:
 *   role: department_manager
 *   role-level toggles (the Head's rights - same as the Role
 *     Rights defaults for a Head):
 *     view-department-employees ON, approve-leaves ON,
 *     manage-punch-corrections ON, manage-shift-changes ON,
 *     security-roster ON (view + manage the guard roster),
 *     view-reports OFF (daily only when granted per-user),
 *     file-overtime ON, view-leave-encashment ON,
 *     view-leave-balances OFF, view-audit-log OFF
 *   per-user grants (applied to the one user the template is
 *     applied to):
 *     view-leave-balances, view-audit-log, view-holidays-nav,
 *     view-reports (daily only - the monthly payroll report
 *     stays Admin/HR only)
 */
class RoleTemplateSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('role_templates')) {
            $this->command?->warn('role_templates table does not exist yet - run `php artisan migrate` first, then re-run `php artisan db:seed`.');

            return;
        }

        $roleRights = [];
        foreach (RolePermission::toggleDefinitions('department_manager') as $key => $meta) {
            $roleRights[$key] = (bool) ($meta['default'] ?? false);
        }

        $userGrants = array_keys(UserPermission::checklistFor('department_manager'));

        RoleTemplate::firstOrCreate(
            ['name' => 'Security Head'],
            [
                'role' => 'department_manager',
                'description' => 'Standard preset for the Head of the Security department: full Head rights (own-department view, leave decisions, corrections, shift changes, guard roster) plus read-only leave balances, audit log, holidays link and daily reports.',
                'rights' => ['role' => $roleRights, 'user' => $userGrants],
            ]
        );
    }
}
