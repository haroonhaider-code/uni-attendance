<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * RBAC gates (Part A). Authority is users.role via
     * User::effectiveRole() — admin/super_admin only for management
     * gates; view-own-attendance is any logged-in user. No
     * AuthServiceProvider exists in this app, so gates live here.
     */
    public function boot(): void
    {
        // v5 PROFESSIONAL (Senior): HR and IT are real login roles now.
        // admin/super_admin keep everything; HR adds leave approval +
        // reports; IT adds devices + backups. Nobody else gains anything.
        // Round 5 P1 #12: EVERY gate also requires an active account —
        // a deactivated employee (is_active = false) gets nothing, even
        // if a stale session is still alive. view-own-attendance is the
        // only exception in shape (any logged-in user), and it too is
        // denied for deactivated accounts.
        Gate::define('manage-employees', fn (User $user) => $user->isActiveAccount() && $user->isAdmin());
        // Department Manager (2026-12-03): may VIEW employees, but
        // ONLY their own department (EmployeeController scopes the
        // query). Create/edit/delete stay admin-only via
        // 'manage-employees' above — this gate grants no writes.
        Gate::define('view-department-employees', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isDepartmentManager()));
        Gate::define('manage-devices', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isIt()));
        Gate::define('manage-departments', fn (User $user) => $user->isActiveAccount() && $user->isAdmin());
        Gate::define('manage-shifts', fn (User $user) => $user->isActiveAccount() && $user->isAdmin());
        Gate::define('view-reports', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr() || $user->isDepartmentManager()));
        // IT fix (Role Testing, IT 6.5/10): HR and IT can SEE the audit log (read-only).
        // There is no delete/update route for audit logs anywhere, so this gate
        // grants read-only viewing only — HR/IT cannot edit or delete entries.
        Gate::define('view-audit-log', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr() || $user->isIt()));
        // Department manager may approve/reject leaves — ONLY of
        // their own department (LeaveController enforces the scope
        // per leave; this gate alone never grants another
        // department's leave).
        Gate::define('approve-leaves', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr() || $user->isDepartmentManager()));
        Gate::define('view-own-attendance', fn (?User $user) => $user !== null && $user->isActiveAccount());
        Gate::define('view-hr-dashboard', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr()));
        Gate::define('view-it-dashboard', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isIt()));
        Gate::define('manage-leave-balances', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr()));
        // HR Fix (Team A, 2026-12-03): leave management (admin or HR),
        // manual/correction punches (admin or HR), punch-correction
        // decisions (admin or HR) and the holiday calendar (admin or HR).
        Gate::define('manage-leaves', fn (User $user) => $user->canManageLeaves());
        Gate::define('manage-punches', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr()));
        // Department manager decides corrections of their own
        // department only (controller enforces the scope per request).
        Gate::define('manage-punch-corrections', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr() || $user->isDepartmentManager()));
        Gate::define('manage-holidays', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr()));
        Gate::define('manage-backups', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isIt()));
    }
}
