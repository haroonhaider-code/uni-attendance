# Department Manager role — fix log (Haroon, 2026-12-03)

CORRECTION: the earlier "HR Manager" wording is CANCELLED. This is the
**Department Manager / Department Head**. Role value is exactly
`department_manager` everywhere (`department_head` is only a display
label in the role dropdowns, never a stored value). No `hr_manager`
role exists anywhere.

## Rule

- Each department's manager (e.g. IT Manager, Computing Labs Head) sees
  ONLY their own department's employees, punches and leaves.
- They approve/reject/cancel ONLY their own department's leaves.
- Other departments' data is invisible and undecidable (403 on direct URL).
- Department scope comes from the manager's LINKED employee record
  (`users.employee_id` → `employees.department_id`). No link / no
  department = fail closed (sees nothing, decides nothing).
- The `approve-leaves` Gate grants the CAPABILITY; the controllers
  enforce the SCOPE. A Gate pass alone never opens another department.

## Merge note (why this log lists only a few files)

A parallel implementation of the same role landed on `main` while this
work was in progress (role enum, `isDepartmentManager()` /
`managedDepartmentId()`, leave + punch + dashboard scoping, gates,
role dropdowns, super_admin-only assignment). This change does NOT
re-do that work and does NOT overwrite it — it was rebased onto the
fresh `main` and adds only the gaps that were still open. The files
below are the complete delta of THIS push.

## What NOT changed (deliberate)

- `hr` role keeps its existing all-department leave/HR behaviour.
- Department Manager gets NO: employee create/edit/delete, user
  management, departments/shifts, devices, backups, reports, leave
  balances, audit log, manual punch creation (`manage-punches`).
- `users.role` is a plain string (migration 170000) — no users migration
  needed; only the allowed-value lists were extended (already on main).

## Files changed in THIS push

- `database/migrations/2026_12_03_190100_add_department_manager_to_employees.php` (NEW):
  adds `department_manager` to the `employees.role` CHECK/enum
  (`employee, hr, it, department_manager, admin, super_admin`). The
  parallel work never added this migration (180000 still lists only
  `hr/it`) — without it, saving `department_manager` on the employee
  record FAILS the DB CHECK on PostgreSQL/SQLite. Sets the FULL list,
  so it works whether migration 180000 ran on the laptop or not.
  PostgreSQL discovers the CHECK name via `pg_constraint` (never
  assumes it); SQLite rebuilds the table like 180000. Down-migration
  refuses while `department_manager` rows exist.
- `app/Models/User.php`: additive scope helpers built on the canonical
  `managedDepartmentId()` — `departmentEmployeeIds()`,
  `departmentEmployeeCodes()`, `canViewDepartmentEmployee()`,
  `canManageDepartmentLeave()` (the task's requested helpers).
- `app/Http/Controllers/EmployeeController.php`:
  - Search leak FIX: the search `orWhere('employee_id', ...)` was
    bare, so `(dept AND name) OR employee_id` leaked another
    department's employee matching an employee_id. Search is now
    grouped inside a `where()` closure.
  - `show()` for another same-department employee now renders the new
    read-only view instead of redirecting to the edit form.
  - `edit()`/`update()` now use new `authorizeEmployeeEdit()`
    (admin or own record only). Before this, a Department Manager
    could EDIT any same-department employee (name/designation/email),
    because `authorizeEmployeeAccess()` — which allows same-department
    VIEW — was shared by edit/update.
- `resources/views/layouts/navigation.blade.php`: Employees link shown
  for `view-department-employees` too (desktop + mobile). Before this,
  a Department Manager had no Employees link at all (only admins did).
- `resources/views/dashboard-hr.blade.php`: the Department Manager
  reuses this view — its Monthly Report / Leave Entitlements /
  Holidays quick-action buttons and the "All balances" + footer
  Monthly Report links are now `@can`-guarded (`view-reports`,
  `manage-leave-balances`, `manage-holidays`). HR passes all of them;
  a Department Manager passes none, so the dead 403 buttons are gone.
- `resources/views/employees/show.blade.php` (NEW): read-only employee
  record view for a Department Manager (no form, no edit/delete).

## Already on main before this push (NOT re-done here)

- `app/Models/User.php`: rank, `isDepartmentManager()`,
  `managedDepartmentId()`, `canManageLeaves()`, allow-list.
- `app/Models/Employee.php`: allow-list incl. `department_manager`.
- `app/Providers/AppServiceProvider.php`: `approve-leaves` includes the
  Department Manager; `view-department-employees` gate.
- `app/Http/Controllers/LeaveController.php`: index + balances scoping,
  `authorizeLeaveAccess()` / `authorizeDepartmentDecision()` on
  approve/reject/cancel.
- `app/Http/Controllers/AttendancePunchController.php`: punch list +
  filter datalist scoped to own department.
- `app/Http/Controllers/DashboardController.php`:
  `departmentManagerDashboard()` — every count/list scoped to own
  department, reusing the HR view.
- `app/Http/Controllers/EmployeeController.php` + `UserController.php`:
  role validation + super_admin-only assignment of
  `department_manager`.
- Role dropdowns in employees/users create/edit views.

## Test cases (run on Haroon's laptop after `git pull` + `migrate`)

Setup: Department A (e.g. Computing Labs) with Manager M + Employee E1;
Department B (e.g. IT) with Employee E2 + a pending leave each; an
admin; an `hr` user; a plain employee.

- Migration: `php artisan migrate` — PASS if it succeeds and an
  employee can be saved with role `department_manager` (before this
  push the DB CHECK rejected it).
- As M (department_manager, linked to a Computing Labs employee record):
  open /dashboard — PASS if it shows the HR-view dashboard with
  Computing Labs numbers only, and NO Monthly Report / Leave
  Entitlements / Holidays buttons are shown.
- As M: /employees — PASS if only Computing Labs employees are listed;
  search "E2" (employee_id) — PASS if E2 does NOT appear (search leak).
- As M: open /employees/{E2} directly — PASS if 403.
- As M: open /employees/{E1} — PASS if the read-only record shows (no
  edit form); open /employees/{E1}/edit directly — PASS if 403; POST
  an update to E1 by direct URL — PASS if 403.
- As M: /leaves — PASS if only Computing Labs leaves (+ M's own) are
  listed; E2's leave must NOT appear.
- As M: POST approve E1's pending leave — PASS (approved, decided_by = M).
- As M: POST approve/reject E2's pending leave by direct URL — PASS if
  403 and the leave stays pending.
- As M: POST cancel E2's approved leave by direct URL — PASS if 403.
- As M: approve/reject/cancel M's OWN leave — PASS if blocked
  (self-decision error, same rule as admin/HR).
- As M: /punches — PASS if only Computing Labs punches (+ own) appear;
  filter employee_id=E2 — PASS if the list is empty.
- As M: open /reports/monthly, /leave-balances, /users, /devices
  directly — PASS if 403 (no new access granted).
- As M with NO linked employee / NO department — PASS if dashboard,
  employees, leaves and punches are all empty (fail closed, no error).
- As admin: everything unchanged — PASS if all departments, all leaves,
  all punches still visible and decidable.
- As hr: unchanged — PASS if all departments' leaves still visible and
  decidable (HR is NOT department-scoped).
- As plain employee E1: unchanged — PASS if only own leaves/punches
  visible; /employees — PASS if 403.
- Role assignment: admin sets an employee's role to
  `department_manager` (Employees edit / Users edit) — PASS if saved
  and the login's effective role becomes `department_manager`
  (synced to the linked login, like hr/it); a plain admin (not
  super_admin) assigning `department_manager` — PASS if refused
  (super_admin-only, same as admin).
