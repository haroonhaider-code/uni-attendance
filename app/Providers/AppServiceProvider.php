<?php

namespace App\Providers;

use App\Listeners\LoginSecurityListener;
use App\Models\Department;
use App\Models\Employee;
use App\Models\RolePermission;
use App\Models\User;
use App\Models\UserPermission;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Pagination\Paginator;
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
     * User::effectiveRole() - admin/super_admin only for management
     * gates. No AuthServiceProvider exists in this app, so gates
     * live here.
     */
    public function boot(): void
    {
        // R16 (red-team 2026-12-09): remember-me cookie 400 din
        // zinda rehta tha (Laravel default 576000 minute) - chori
        // hua cookie aik saal se zyada kaam karta. Ab 30 din: aam
        // "remember me" login waisa hi chalta hai, sirf cookie ki
        // umar chhoti hai. Yeh sirf guard ki setting hai, login ka
        // flow ya doosri cookies nahi badalti.
        // Fresh-start/reliability fix (2026-12-12): guard resolve
        // karne se encrypter banta hai, aur khali APP_KEY par woh
        // MissingAppKey phenkta hai, yani naya clone
        // `php artisan key:generate` hi nahi chala sakta tha. Key
        // na ho to sirf yeh remember-duration setting chhod do;
        // key lagte hi 30 din wali muddat lag jati hai. Yeh bina
        // key ke web login ko chalne NAHI deta.
        if (! empty(config('app.key'))) {
            Auth::guard('web')->setRememberDuration(60 * 24 * 30);
        }

        // Pagination apne sky/slate rang mein (UI/UX review 2026-12-12,
        // should-fix 19): stock Laravel wali grey/blue thi aur button
        // chhote thay. Yeh sirf default view badalta hai, kisi list ki
        // query ya page size nahi badalta.
        Paginator::defaultView('vendor.pagination.attendance');
        Paginator::defaultSimpleView('vendor.pagination.simple-attendance');

        // v5 PROFESSIONAL (Senior): HR and IT are real login roles now.
        // admin/super_admin keep everything; HR adds leave approval +
        // reports; IT adds devices + backups. Nobody else gains anything.
        // Round 5 P1 #12: EVERY gate also requires an active account -
        // a deactivated employee (is_active = false) gets nothing, even
        // if a stale session is still alive.
        Gate::define('manage-employees', fn (User $user) => $user->isActiveAccount() && $user->isAdmin());
        // HR full responsibilities (Haroon, 2026-12-07): HR adds,
        // removes and imports employee records, like an admin - but
        // Role / Status stay admin-only (the controllers force them
        // back) and a delete still needs a SECOND admin's approval
        // (maker-checker, approvals queue is admin-only). This gate
        // is role-toggleable: super_admin can turn HR's add/remove
        // OFF on the Role Rights page (RolePermission TOGGLES hr,
        // default ON). Admins always pass; nobody else does. Do NOT
        // widen manage-employees instead - that gate also controls
        // Role / Status and the Users pages, which stay admin-only.
        Gate::define('manage-employee-records', function (User $user) {
            if (! $user->isActiveAccount()) {
                return false;
            }
            if ($user->isAdmin()) {
                return true;
            }
            if ($user->isHr()) {
                return RolePermission::roleAllows('hr', 'manage-employee-records');
            }

            return false;
        });
        // Employee data (Haroon, 2026-12-07): HR ko employee ka data
        // badalne ka haq hai, admin jaisa - Employee ID, ALMS fields,
        // department/shift/joining date. Role / active status is mein
        // nahi aate, woh admin-only rehte hain (controller force-back
        // karta hai, aur view mein Role and Status section alag hai).
        Gate::define('edit-employee-data', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr()));
        // CSV import / export (Haroon, 2026-12-06): import creates
        // records, so it rides on manage-employee-records (admin +
        // HR, toggleable for HR) - the old import-employees gate
        // below delegates to it. Export is read-only, so HR gets it
        // too and a Department Head gets it scoped to their own
        // department (the controller scopes - the gate only opens
        // the door). Plain employees get neither.
        // NOTE: import-employees is kept as a delegate so any older
        // reference still means the same thing - do NOT give it its
        // own admin-only rule again, or HR loses the import.
        Gate::define('import-employees', fn (User $user) => $user->can('manage-employee-records'));
        Gate::define('export-employees', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr() || $user->isDepartmentManager()));
        // Department Manager (2026-12-03): may VIEW employees, but
        // ONLY their own department (EmployeeController scopes the
        // query). Create/edit/delete stay admin-only via
        // 'manage-employees' above - this gate grants no writes.
        // Fix (Review P1-07): HR could not see the employee directory at
        // all - this gate was admin/manager only, so /employees 403'd for
        // HR. HR now gets READ-ONLY directory access: index/show are
        // reads, and create/edit/delete still require manage-employees
        // (admin-only), so HR gains no write.
        Gate::define('view-department-employees', function (User $user) {
            if (! $user->isActiveAccount()) {
                return false;
            }
            if ($user->isAdmin() || $user->isHr()) {
                return true;
            }
            // Acting Head (Haroon, 2026-12-06, Phase 3): a user with
            // an ACTIVE delegation sees the delegated department's
            // employees (EmployeeController scopes the list to the
            // headed departments). Expired/revoked delegations stop
            // appearing in headDepartmentIds(), so the right stops.
            if ($user->hasActiveDelegation()) {
                return true;
            }
            // Role Rights (Haroon, 2026-12-06): everyone else gets
            // this only through the role toggle / a per-user grant
            // (RolePermission::allowsForUser - Layer 1 + Layer 2).
            return RolePermission::allowsForUser($user, 'view-department-employees');
        });
        // Department directory (Haroon, 2026-12-06): the accordion of
        // photo cards. Admin / HR see all departments; a Head sees
        // only their own (role toggle, default ON); an acting head
        // sees their delegated departments; anyone else only through
        // a per-user grant from super_admin (all departments). The
        // controller scopes the list - the gate only opens the door.
        Gate::define('view-department-cards', function (User $user) {
            if (! $user->isActiveAccount()) {
                return false;
            }
            if ($user->isAdmin() || $user->isHr()) {
                return true;
            }
            if ($user->hasActiveDelegation()) {
                return true;
            }
            return RolePermission::allowsForUser($user, 'view-department-cards');
        });
        Gate::define('manage-devices', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isIt()));
        // Master Report 8 P1: changing a device's verification_mode
        // (single vs dual verification) is a SECURITY setting - admin
        // only. IT may edit every other device field (manage-devices),
        // but a mode change by IT is a 403 in DeviceController::update().
        Gate::define('change-device-verification-mode', fn (User $user) => $user->isActiveAccount() && $user->isAdmin());
        Gate::define('manage-departments', fn (User $user) => $user->isActiveAccount() && $user->isAdmin());
        Gate::define('manage-shifts', fn (User $user) => $user->isActiveAccount() && $user->isAdmin());
        // Security Roster (Haroon, 2026-12-06): guard-admin dashboard.
        // manage-shifts ko chhede baghair - woh admin-only rehta hai.
        // view-security-roster: admin, HR, Security Head (apne
        // department ka department_manager) aur Security department
        // ke employees (apni row ke liye - controller scope karta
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
                // Role Rights (Haroon, 2026-12-06): the 'security-roster'
                // toggle (default ON). ON = the full roster view. OFF
                // falls through to the own-row branch below - the Head
                // then sees only their own row, like a guard (and
                // manage-security-roster below refuses assignments).
                if (RolePermission::roleAllows('department_manager', 'view-security-roster')) {
                    return true;
                }
            }
            // Acting Head (Haroon, 2026-12-06, Phase 3): delegated
            // to the Security department - full roster view, same as
            // the real Security Head (manage below decides the
            // assignments). Expired delegations stop passing here.
            if ($user->isActingHeadFor($securityId)) {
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

            // Role Rights (Haroon, 2026-12-06): the 'security-roster'
            // toggle (default ON) - same checkbox as the view gate.
            // Acting Head (Phase 3): delegated to Security manages
            // the roster too, while the delegation is active.
            return $securityId !== null && (
                ($user->isDepartmentManager() && (int) $user->managedDepartmentId() === $securityId
                    && RolePermission::roleAllows('department_manager', 'manage-security-roster'))
                || $user->isActingHeadFor($securityId)
            );
        });
        // Fix (Technical P1-3): a department manager could open the payroll
        // report (view-reports included them). Payroll reporting is admin/HR
        // only - a manager sees their own department on their dashboard, not
        // the payroll report. (Manager dashboard links were updated to not
        // offer the report.)
        Gate::define('view-reports', function (User $user) {
            if (! $user->isActiveAccount()) {
                return false;
            }
            if ($user->isAdmin() || $user->isHr()) {
                return true;
            }
            // Role Rights (Haroon, 2026-12-06): a Head / IT user /
            // plain employee gets this only through the role toggle /
            // a per-user grant. NOTE: this gate opens the Daily
            // Report only - the monthly payroll page has its own
            // hard checks (ReportController::monthly aborts for a
            // Head; view-payroll excludes IT), so granting this never
            // opens the monthly payroll report for them.
            return RolePermission::allowsForUser($user, 'view-reports');
        });
        // Payroll Export (Haroon, 2026-12-04): the monthly report IS
        // the payroll export. Admin + HR see everything; a department
        // manager sees only their own department and a plain employee
        // only their own row (ReportController forces the scope - the
        // gate alone never grants another row). IT is deliberately
        // EXCLUDED - payroll is not an IT function.
        // RESTORED by the Auto Check-Out agent 2026-12-04: these two
        // gates were lost when the shift-change gate commit (23aab670)
        // was pushed from a stale base - the payroll page would deny
        // everyone without them. Text is the payroll agent's own
        // (commit 2f94e88b), re-applied verbatim onto current main.
        //
        // Security fix (Haroon, 2026-12-06 - C1, research doc):
        // yeh gate pehle har active login ko (IT ke ilawa) pass karta
        // tha, aur poori hifazat sirf ReportController::compute() ki
        // scope par thi. Ab gate khud tang hai: Admin/HR poora,
        // department manager sirf jab woh kisi department ka Head ho
        // (unlinked manager ka koi scope nahi - kabhi sab nahi),
        // plain employee sirf jab uska employee record ho (direct
        // link ya email-match, wohi jo compute() use karta hai).
        // IT pehle ki tarah bahar hai. Jo bhi is gate se guzarta hai
        // usay compute() phir bhi apni scope mein bandhta hai - gate
        // aur scope dono, ek par bharosa nahi.
        Gate::define('view-payroll', function (User $user) {
            if (! $user->isActiveAccount() || $user->isIt()) {
                return false;
            }
            if ($user->isAdmin() || $user->isHr()) {
                return true;
            }
            if ($user->isDepartmentManager()) {
                return $user->headDepartmentIds() !== [];
            }

            // Plain employee: sirf jab uska record ho - direct link
            // ya email se milta hua record (compute() ka
            // actorEmployeeId() yahi dono dekhta hai).
            if ($user->employee_id !== null) {
                return true;
            }

            return Employee::whereRaw('LOWER(TRIM(email)) = ?', [strtolower(trim((string) $user->email))])->exists();
        });
        // Overtime approvals (payroll): Admin + HR record OT entries
        // and approve/reject them. Only APPROVED OT counts in the
        // payroll export - pending/rejected never adds hours.
        Gate::define('manage-overtime', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr()));
        // Role Testing fix (Employee cannot file OT for themselves):
        // a plain employee (or DM / IT) may FILE their own OT entry
        // - store() scopes it to their own employee record and 403s
        // any other employee_id, and approve()/reject() stay
        // manage-overtime only, so a filer can never decide their
        // own entry (blockSelfDecision still applies to deciders).
        // The index list is scoped the same way: Admin/HR see all,
        // everyone else sees only their own entries.
        Gate::define('file-overtime', function (User $user) {
            if (! $user->isActiveAccount()) {
                return false;
            }
            // Role Rights (Haroon, 2026-12-06): any active login may
            // file - except a Department Head whose role toggle is
            // OFF (Layer 1). There is no per-user grant for this.
            if ($user->isDepartmentManager()) {
                return RolePermission::roleAllows('department_manager', 'file-overtime');
            }

            return true;
        });
        // IT fix (Role Testing, IT 6.5/10): HR and IT can SEE the audit log (read-only).
        // There is no delete/update route for audit logs anywhere, so this gate
        // grants read-only viewing only - HR/IT cannot edit or delete entries.
        Gate::define('view-audit-log', function (User $user) {
            if (! $user->isActiveAccount()) {
                return false;
            }
            if ($user->isAdmin() || $user->isHr() || $user->isIt()) {
                return true;
            }
            // Role Rights (Haroon, 2026-12-06): a Head / plain
            // employee gets the read-only audit log only through the
            // role toggle / a per-user grant.
            return RolePermission::allowsForUser($user, 'view-audit-log');
        });
        // Department manager may approve/reject leaves - ONLY of
        // their own department (LeaveController enforces the scope
        // per leave; this gate alone never grants another
        // department's leave).
        Gate::define('approve-leaves', function (User $user) {
            if (! $user->isActiveAccount()) {
                return false;
            }
            if ($user->isAdmin() || $user->isHr()) {
                return true;
            }
            // Role Rights (Haroon, 2026-12-06): a Head's leave
            // decisions live on the role toggle (default ON). There
            // is no per-user grant for a decision right. The
            // approval itself is FINAL (Haroon, 2026-12-07) - no
            // HR step follows a manager approval.
            if ($user->isDepartmentManager()) {
                return RolePermission::roleAllows('department_manager', 'approve-leaves');
            }
            // Acting Head (Haroon, 2026-12-06, Phase 3): delegated
            // to a department - decisions for THAT department
            // (the per-leave scope is enforced in
            // LeaveController::authorizeDepartmentDecision).
            if ($user->hasActiveDelegation()) {
                return true;
            }

            return false;
        });
        // Final approval of LEGACY head_approved leaves only
        // (Haroon, 2026-12-07: manager approval is final now, so
        // new leaves never reach head_approved through the
        // controller). HR/admin ONLY - a department manager gets
        // a 403 here even for their own department. Admin is
        // included because an admin may final-approve exactly
        // like HR.
        Gate::define('final-approve-leaves', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr()));
        Gate::define('manage-leave-balances', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr()));
        // Fix (Panel P1, Role Test Dept Manager): any logged-in user may VIEW
        // the holiday calendar - manage-holidays (admin/HR) still owns
        // create/edit/delete. Leave Balances is Admin/HR ONLY: a
        // department manager does NOT see balances (their own
        // department's or anyone else's) - manage-leave-balances
        // still owns create/update, and view-leave-balances now
        // matches it (Role Testing fix: DM still saw Leave Balances
        // in the nav via this gate).
        Gate::define('view-holidays', fn (User $user) => $user->isActiveAccount());
        // Role Testing fix (DM still saw Holidays in nav): the
        // Holidays NAV LINK uses this gate, not view-holidays -
        // every active login EXCEPT a department manager. The
        // holiday calendar PAGE itself stays viewable by URL for any
        // active user (view-holidays above); only the nav link goes
        // for DM.
        Gate::define('view-holidays-nav', function (User $user) {
            if (! $user->isActiveAccount()) {
                return false;
            }
            if (! $user->isDepartmentManager()) {
                return true;
            }
            // Per-user rights (Haroon, 2026-12-06): a Head gets the
            // Holidays menu link only through an individual grant.
            // The calendar PAGE itself stays open by URL for any
            // active login (view-holidays above) - this gate is the
            // nav link only.
            return UserPermission::isGranted((int) $user->id, 'view-holidays-nav');
        });
        Gate::define('view-leave-balances', function (User $user) {
            if (! $user->isActiveAccount()) {
                return false;
            }
            if ($user->isAdmin() || $user->isHr()) {
                return true;
            }
            // Role Rights (Haroon, 2026-12-06): a Head / IT user /
            // plain employee gets the read-only balances list only
            // through the role toggle / a per-user grant.
            return RolePermission::allowsForUser($user, 'view-leave-balances');
        });
        // HR Fix (Team A, 2026-12-03): leave management (admin or HR),
        // manual/correction punches (admin or HR), punch-correction
        // decisions (admin or HR) and the holiday calendar (admin or HR).
        Gate::define('manage-leaves', fn (User $user) => $user->canManageLeaves());
        Gate::define('manage-punches', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr()));
        // Department manager decides corrections of their own
        // department only (controller enforces the scope per request).
        // Role Rights (Haroon, 2026-12-06): a Head's step-1
        // decisions live on the role toggle (default ON). There is
        // no per-user grant for a decision right.
        Gate::define('manage-punch-corrections', function (User $user) {
            if (! $user->isActiveAccount()) {
                return false;
            }
            if ($user->isAdmin() || $user->isHr()) {
                return true;
            }
            if ($user->isDepartmentManager()) {
                return RolePermission::roleAllows('department_manager', 'manage-punch-corrections');
            }
            // Acting Head (Haroon, 2026-12-06, Phase 3): step-1
            // decisions for the delegated department (scope in
            // PunchCorrectionRequestController::authorizeDepartmentScope).
            if ($user->hasActiveDelegation()) {
                return true;
            }

            return false;
        });
        // Shift change requests (Haroon, 2026-12-04): the same three
        // deciders as corrections - admin, HR, Department Head.
        // The gate alone never grants another department's request:
        // ShiftChangeRequestController enforces the department scope
        // per request, and the two-step flow (Head first, HR final)
        // lives in the controller, not in this gate.
        Gate::define('manage-shift-changes', function (User $user) {
            if (! $user->isActiveAccount()) {
                return false;
            }
            if ($user->isAdmin() || $user->isHr()) {
                return true;
            }
            // Role Rights (Haroon, 2026-12-06): same shape as
            // manage-punch-corrections - role toggle only, no
            // per-user grant for a decision right.
            if ($user->isDepartmentManager()) {
                return RolePermission::roleAllows('department_manager', 'manage-shift-changes');
            }
            // Acting Head (Haroon, 2026-12-06, Phase 3): step-1
            // decisions for the delegated department (scope in
            // ShiftChangeRequestController::authorizeDepartmentScope).
            if ($user->hasActiveDelegation()) {
                return true;
            }

            return false;
        });
        Gate::define('manage-holidays', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr()));
        Gate::define('manage-backups', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isIt()));
        // Security fix (Haroon, 2026-12-06 - D3, research doc):
        // poora database download karna aur restore file karna
        // sirf Admin/super_admin ka kaam hai. IT backups ki list
        // dekh sakta hai aur manual backup chala sakta hai
        // (manage-backups, upar), lekin poora DB dump uske haath
        // mein nahi jana chahiye, aur restore ki darkhwast bhi woh
        // nahi bhej sakta - restore waise bhi maker-checker se
        // guzarta hai (doosra admin approve karta hai).
        Gate::define('manage-backup-files', fn (User $user) => $user->isActiveAccount() && $user->isAdmin());
        // Email Settings (Haroon, 2026-12-04): the email OPTION exists
        // now, live sending comes later. Admin-only page - the settings
        // saved there are planned SMTP values, never live credentials.
        Gate::define('manage-email-settings', fn (User $user) => $user->isActiveAccount() && $user->isAdmin());

        // Auto Check-Out Settings (Haroon, 2026-12-04): the global
        // switch. Admin-only - the settings saved there only ever
        // turn the feature on/off and set the grace; the per-shift
        // opt-in lives on the shift edit page (manage-shifts, also
        // admin-only).
        Gate::define('manage-auto-checkout', fn (User $user) => $user->isActiveAccount() && $user->isAdmin());
        // Year-End Leave Encashment (Haroon, 2026-12-04): OPTIONAL,
        // OFF by default. Changing settings or marking Paid is Admin +
        // HR ONLY (manage-leave-encashment). Viewing the report is any
        // active login - the controller scopes it: Admin/HR see
        // everyone, a Department Head sees only their own department,
        // anyone else (plain employee, IT) sees only their OWN row.
        // IT therefore cannot change or mark anything; it can only ever
        // see its own row, like any other employee.
        Gate::define('manage-leave-encashment', fn (User $user) => $user->isActiveAccount() && ($user->isAdmin() || $user->isHr()));
        // Role Rights page + per-user checklist (Haroon, 2026-12-06):
        // both control panels are super_admin ONLY. A plain admin
        // can never open them and can never grant them to anyone.
        // The Role Rights page itself is never a toggle (locking it
        // would strand the system with no way to unlock anything).
        Gate::define('manage-role-rights', fn (User $user) => $user->isActiveAccount() && $user->isSuperAdmin());
        Gate::define('manage-user-permissions', fn (User $user) => $user->isActiveAccount() && $user->isSuperAdmin());
        // Acting Head delegations (Haroon, 2026-12-06, Phase 3):
        // granting / revoking a delegation is super_admin only.
        Gate::define('manage-delegations', fn (User $user) => $user->isActiveAccount() && $user->isSuperAdmin());
        // Maker-checker approvals queue (Haroon, 2026-12-06,
        // Phase 3): any admin / super_admin may VIEW the queue and
        // decide a request - except their own (the model enforces
        // requester != approver, never just the button).
        Gate::define('view-approvals', fn (User $user) => $user->isActiveAccount() && $user->isAdmin());
        // Role templates (Haroon, 2026-12-06, Phase 3): creating,
        // editing, deleting and applying templates is super_admin
        // only (applying writes role-level toggles too).
        Gate::define('manage-role-templates', fn (User $user) => $user->isActiveAccount() && $user->isSuperAdmin());
        // Password reset by admin / IT (Haroon, 2026-12-06). Target
        // matrix - enforced here, not just by hiding the button:
        //   target employee -> IT (with the individual grant), plain
        //     admin, or super_admin
        //   target hr / it / department_manager / admin / super_admin
        //     -> super_admin ONLY
        //   own password -> NEVER through this action (use the
        //     Update Password form); resetting your own password here
        //     would bypass the current-password step-up check.
        // $target is null when the caller only asks "can this actor
        // reset anyone at all" (e.g. a button column header) - then
        // the answer is the employee-target rule without a target.
        Gate::define('reset-user-passwords', function (User $user, ?User $target = null) {
            if (! $user->isActiveAccount()) {
                return false;
            }
            if ($user->isSuperAdmin()) {
                return $target === null || (int) $target->id !== (int) $user->id;
            }
            if ($target !== null && (int) $target->id === (int) $user->id) {
                return false;
            }
            if ($target !== null && $target->effectiveRole() !== 'employee') {
                return false;
            }
            if ($user->isAdmin()) {
                return true;
            }
            if ($user->isIt()) {
                return UserPermission::isGranted((int) $user->id, 'reset-user-passwords');
            }

            return false;
        });
        Gate::define('view-leave-encashment', function (User $user) {
            if (! $user->isActiveAccount()) {
                return false;
            }
            // Role Rights (Haroon, 2026-12-06): any active login may
            // view - except a Department Head whose role toggle is
            // OFF (Layer 1). There is no per-user grant for this.
            if ($user->isDepartmentManager()) {
                return RolePermission::roleAllows('department_manager', 'view-leave-encashment');
            }

            return true;
        });

        // Login security alerts (2026-12-05): failed logins + lockouts
        // notify Admin/IT in-app and are audit-logged, via
        // LoginSecurityListener. Wired here because the app has no
        // EventServiceProvider and bootstrap/app.php carries no event
        // wiring - the gates above are the existing wiring place.
        // Throttling itself is untouched (5 attempts, email+IP key,
        // in LoginRequest). The listener never sees a password.
        Event::listen(Failed::class, [LoginSecurityListener::class, 'handleFailed']);
        Event::listen(Lockout::class, [LoginSecurityListener::class, 'handleLockout']);
    }

    /**
     * Security Roster gates ke liye Security department ki id.
     * Request-scoped cache (static) - nav har page par gate check
     * karta hai, har dafa query nahi. Table/department na ho to
     * null (fail closed, kabhi exception nahi).
     */
    protected static ?int $securityDepartmentIdCache = null;

    protected static bool $securityDepartmentIdLoaded = false;

    /**
     * Test-only reset for the request-scoped cache above: the test
     * suite runs many tests in ONE PHP process and RefreshDatabase
     * recreates the departments per test, so a Security id cached
     * by an earlier test is stale for the next one (its Security
     * department has a different id) - the roster gates then 403 a
     * Security Head who should pass. Production is one process per
     * request, so the cache is safe there; tests must clear it.
     */
    public static function forgetSecurityDepartmentIdCache(): void
    {
        self::$securityDepartmentIdCache = null;
        self::$securityDepartmentIdLoaded = false;
    }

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
