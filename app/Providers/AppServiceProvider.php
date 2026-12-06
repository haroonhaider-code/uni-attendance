<?php

namespace App\Providers;

use App\Listeners\LoginSecurityListener;
use App\Models\Department;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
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
     * gates. No AuthServiceProvider exists in this app, so gates
     * live here.
     */
    public function boot(): void
    {
        // v5 PROFESSIONAL (Senior): HR and IT are real login roles now.
        // admin/super_admin keep everything; HR adds leave approval +
        // reports; IT adds devices + backups. Nobody else gains anything.
        // Round 5 P1 #12: EVERY gate also requires an active account —
        // a deactivated employee (is_active = false) gets nothing, even
        // if a stale session is still alive.
        Gate::define('manage-employees', fn (User $user) => $user->isActiveAccount() && $user->isAdmin());
        // Department Manager (2026-12-03): may VIEW employees, but
        // ONLY their own department (EmployeeController scopes the
        // query). Create/edit/delete stay admin-only via
        // 'manage-employees' above — this gate grants no writes.
        // Fix (Review P1-07): HR could not see the employee directory at
        // all — this gate was admin/manager only, so /employees 403'd for
        // HR. HR now gets READ-ONLY directory access: index/show are
        // reads, and create/edit/delete still require manage-employees
        // (admin-only), so HR gains no write.
        Gate::define('view-department-employees', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr() || $user->isDepartmentManager()));
        Gate::define('manage-devices', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isIt()));
        // Master Report 8 P1: changing a device's verification_mode
        // (single vs dual verification) is a SECURITY setting — admin
        // only. IT may edit every other device field (manage-devices),
        // but a mode change by IT is a 403 in DeviceController::update().
        Gate::define('change-device-verification-mode', fn (User $user) => $user->isActiveAccount() && $user->isAdmin());
        Gate::define('manage-departments', fn (User $user) => $user->isActiveAccount() && $user->isAdmin());
        Gate::define('manage-shifts', fn (User $user) => $user->isActiveAccount() && $user->isAdmin());
        // Security Roster (Haroon, 2026-12-06): guard-admin dashboard.
        // manage-shifts ko chhede baghair — woh admin-only rehta hai.
        // view-security-roster: admin, HR, Security Head (apne
        // department ka department_manager) aur Security department
        // ke employees (apni row ke liye — controller scope karta
        // hai). manage-security-roster: Security Head + admin only.
        // Security department na ho to Head/employee ko kuch nahi
        // milta (fail closed); admin/HR phir bhi empty state dekhte
        // hain. Department id request bhar mein ek dafa cache hoti
        // hai (nav har page par gate check karta hai).
        Gate::define('view-security-roster', function (User $user) {
            if (! $user->isActiveAccount()) {
                return false;
            }
            if ($user->isAdmin() || $user->isHr()) {
                return true;
            }
            $securityId = self::securityDepartmentId();
            if ($securityId === null) {
                return false;
            }
            if ($user->isDepartmentManager() && (int) $user->managedDepartmentId() === $securityId) {
                return true;
            }
            $ownDept = $user->employee?->department_id;

            return $ownDept !== null && (int) $ownDept === $securityId;
        });
        Gate::define('manage-security-roster', function (User $user) {
            if (! $user->isActiveAccount()) {
                return false;
            }
            if ($user->isAdmin()) {
                return true;
            }
            $securityId = self::securityDepartmentId();

            return $securityId !== null && $user->isDepartmentManager() && (int) $user->managedDepartmentId() === $securityId;
        });
        // Fix (Technical P1-3): a department manager could open the payroll
        // report (view-reports included them). Payroll reporting is admin/HR
        // only — a manager sees their own department on their dashboard, not
        // the payroll report. (Manager dashboard links were updated to not
        // offer the report.)
        Gate::define('view-reports', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr()));
        // Payroll Export (Haroon, 2026-12-04): the monthly report IS
        // the payroll export. Admin + HR see everything; a department
        // manager sees only their own department and a plain employee
        // only their own row (ReportController forces the scope — the
        // gate alone never grants another row). IT is deliberately
        // EXCLUDED — payroll is not an IT function.
        // RESTORED by the Auto Check-Out agent 2026-12-04: these two
        // gates were lost when the shift-change gate commit (23aab670)
        // was pushed from a stale base — the payroll page would deny
        // everyone without them. Text is the payroll agent's own
        // (commit 2f94e88b), re-applied verbatim onto current main.
        Gate::define('view-payroll', fn (User $user) => $user->isActiveAccount() && ! $user->isIt());
        // Overtime approvals (payroll): Admin + HR record OT entries
        // and approve/reject them. Only APPROVED OT counts in the
        // payroll export — pending/rejected never adds hours.
        Gate::define('manage-overtime', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr()));
        // Role Testing fix (Employee cannot file OT for themselves):
        // a plain employee (or DM / IT) may FILE their own OT entry
        // — store() scopes it to their own employee record and 403s
        // any other employee_id, and approve()/reject() stay
        // manage-overtime only, so a filer can never decide their
        // own entry (blockSelfDecision still applies to deciders).
        // The index list is scoped the same way: Admin/HR see all,
        // everyone else sees only their own entries.
        Gate::define('file-overtime', fn (User $user) => $user->isActiveAccount());
        // IT fix (Role Testing, IT 6.5/10): HR and IT can SEE the audit log (read-only).
        // There is no delete/update route for audit logs anywhere, so this gate
        // grants read-only viewing only — HR/IT cannot edit or delete entries.
        Gate::define('view-audit-log', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr() || $user->isIt()));
        // Department manager may approve/reject leaves — ONLY of
        // their own department (LeaveController enforces the scope
        // per leave; this gate alone never grants another
        // department's leave).
        Gate::define('approve-leaves', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr() || $user->isDepartmentManager()));
        // Two-step approval (2026-12-04, P0-1): the FINAL step
        // (leaves.final-approve) is HR/admin ONLY. A department
        // manager gets a 403 here even for their own department —
        // their approval is step 1 (approve() -> head_approved),
        // never the final step. Admin is included because an admin
        // may final-approve exactly like HR.
        Gate::define('final-approve-leaves', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr()));
        Gate::define('manage-leave-balances', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr()));
        // Fix (Panel P1, Role Test Dept Manager): any logged-in user may VIEW
        // the holiday calendar — manage-holidays (admin/HR) still owns
        // create/edit/delete. Leave Balances is Admin/HR ONLY: a
        // department manager does NOT see balances (their own
        // department's or anyone else's) — manage-leave-balances
        // still owns create/update, and view-leave-balances now
        // matches it (Role Testing fix: DM still saw Leave Balances
        // in the nav via this gate).
        Gate::define('view-holidays', fn (User $user) => $user->isActiveAccount());
        // Role Testing fix (DM still saw Holidays in nav): the
        // Holidays NAV LINK uses this gate, not view-holidays —
        // every active login EXCEPT a department manager. The
        // holiday calendar PAGE itself stays viewable by URL for any
        // active user (view-holidays above); only the nav link goes
        // for DM.
        Gate::define('view-holidays-nav', fn (User $user) => $user->isActiveAccount() && ! $user->isDepartmentManager());
        Gate::define('view-leave-balances', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr()));
        // HR Fix (Team A, 2026-12-03): leave management (admin or HR),
        // manual/correction punches (admin or HR), punch-correction
        // decisions (admin or HR) and the holiday calendar (admin or HR).
        Gate::define('manage-leaves', fn (User $user) => $user->canManageLeaves());
        Gate::define('manage-punches', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr()));
        // Department manager decides corrections of their own
        // department only (controller enforces the scope per request).
        Gate::define('manage-punch-corrections', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr() || $user->isDepartmentManager()));
        // Shift change requests (Haroon, 2026-12-04): the same three
        // deciders as corrections — admin, HR, Department Head.
        // The gate alone never grants another department's request:
        // ShiftChangeRequestController enforces the department scope
        // per request, and the two-step flow (Head first, HR final)
        // lives in the controller, not in this gate.
        Gate::define('manage-shift-changes', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr() || $user->isDepartmentManager()));
        Gate::define('manage-holidays', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr()));
        Gate::define('manage-backups', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isIt()));
        // Email Settings (Haroon, 2026-12-04): the email OPTION exists
        // now, live sending comes later. Admin-only page — the settings
        // saved there are planned SMTP values, never live credentials.
        Gate::define('manage-email-settings', fn (User $user) => $user->isActiveAccount() && $user->isAdmin());

        // Auto Check-Out Settings (Haroon, 2026-12-04): the global
        // switch. Admin-only — the settings saved there only ever
        // turn the feature on/off and set the grace; the per-shift
        // opt-in lives on the shift edit page (manage-shifts, also
        // admin-only).
        Gate::define('manage-auto-checkout', fn (User $user) => $user->isActiveAccount() && $user->isAdmin());
        // Year-End Leave Encashment (Haroon, 2026-12-04): OPTIONAL,
        // OFF by default. Changing settings or marking Paid is Admin +
        // HR ONLY (manage-leave-encashment). Viewing the report is any
        // active login — the controller scopes it: Admin/HR see
        // everyone, a Department Head sees only their own department,
        // anyone else (plain employee, IT) sees only their OWN row.
        // IT therefore cannot change or mark anything; it can only ever
        // see its own row, like any other employee.
        Gate::define('manage-leave-encashment', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr()));
        Gate::define('view-leave-encashment', fn (User $user) => $user->isActiveAccount());

        // Login security alerts (2026-12-05): failed logins + lockouts
        // notify Admin/IT in-app and are audit-logged, via
        // LoginSecurityListener. Wired here because the app has no
        // EventServiceProvider and bootstrap/app.php carries no event
        // wiring — the gates above are the existing wiring place.
        // Throttling itself is untouched (5 attempts, email+IP key,
        // in LoginRequest). The listener never sees a password.
        Event::listen(Failed::class, [LoginSecurityListener::class, 'handleFailed']);
        Event::listen(Lockout::class, [LoginSecurityListener::class, 'handleLockout']);
    }

    /**
     * Security Roster gates ke liye Security department ki id.
     * Request-scoped cache (static) — nav har page par gate check
     * karta hai, har dafa query nahi. Table/department na ho to
     * null (fail closed, kabhi exception nahi).
     */
    protected static ?int $securityDepartmentIdCache = null;

    protected static bool $securityDepartmentIdLoaded = false;

    protected static function securityDepartmentId(): ?int
    {
        if (self::$securityDepartmentIdLoaded) {
            return self::$securityDepartmentIdCache;
        }
        self::$securityDepartmentIdLoaded = true;
        try {
            if (! Schema::hasTable('departments')) {
                return null;
            }
            $id = Department::where('name', 'Security')->value('id');
            self::$securityDepartmentIdCache = $id === null ? null : (int) $id;
        } catch (\Throwable) {
            self::$securityDepartmentIdCache = null;
        }

        return self::$securityDepartmentIdCache;
    }
}
