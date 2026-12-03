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
        Gate::define('manage-employees', fn (User $user) => $user->isAdmin());
        Gate::define('manage-devices', fn (User $user) => $user->isAdmin());
        Gate::define('manage-departments', fn (User $user) => $user->isAdmin());
        Gate::define('manage-shifts', fn (User $user) => $user->isAdmin());
        Gate::define('view-reports', fn (User $user) => $user->isAdmin());
        Gate::define('view-audit-log', fn (User $user) => $user->isAdmin());
        Gate::define('approve-leaves', fn (User $user) => $user->isAdmin());
        Gate::define('view-own-attendance', fn (?User $user) => $user !== null);
    }
}
