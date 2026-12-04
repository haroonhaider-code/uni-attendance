# Department Manager role — fix log (Haroon, 2026-12-03)

CORRECTION: the earlier "HR Manager" wording is CANCELLED. This is the
**Department Manager / Department Head**. Role value is exactly
`department_manager` everywhere (`department_head` is only a display
label in the role dropdowns, never a stored value). No `hr_manager`
role exists anywhere.

## Two-step leave approval (2026-12-04)

Leave approval is now TWO steps, not one:

1. **Step 1 — Department Head:** a Department Head approving a
   PENDING leave of their own department sets status `head_approved`
   (new value in the leaves.status list, migration
   `2026_12_04_000006_add_head_approved_to_leaves_status`). The
   balance is NOT consumed — the days stay RESERVED, exactly like a
   pending leave (`pendingDays()` counts head_approved too, and a new
   filing cannot overlap one). The owner is told "approved by your
   Department Head and sent to HR for final approval" — NEVER just
   "approved" at step 1. HR/admin are notified to final-approve.
2. **Step 2 — HR final approval:** HR/admin final-approve a
   head_approved leave (`POST leaves/{leave}/final-approve`, Gate
   `final-approve-leaves`) — status becomes `approved` and ONLY then
   are the balance days consumed (re-checked at this step). A
   Department Head gets a 403 on the final step, even for their own
   department. HR/admin rejecting a head_approved leave is final
   (`rejected`, nothing consumed); a Head rejecting one gets a 403.
3. **HR/admin direct approval unchanged:** HR/admin approving a
   PENDING leave directly still goes straight to `approved`, as
   before — the two-step flow is only forced when the Head decides
   first. A Head rejecting a PENDING leave is final (`rejected`).
4. **Visibility:** HR/admin dashboards and the leaves list show
   head_approved leaves in a SEPARATE "Awaiting final approval"
   queue/section (never mixed into plain pending); the leaves list
   also has a `head_approved` ("Awaiting final approval") filter and
   a "Head approved — awaiting HR" badge.
5. **Filing:** filing a leave notifies the Department Head of that
   department and HR/admin (in-app notification).
6. **Demo login:** the seeder creates a demo Department Head
   (employee 7050, login `head@uni.local`, Computing Labs) when
   `DEMO_MANAGER_PASSWORD` (12+ chars) is set in .env; otherwise the
   login is skipped with a warning and only the employee record is
   created.
7. **Guard:** a Department Head cannot be saved without a linked
   employee who belongs to a department (UserController +
   EmployeeController refuse it; the create/edit views warn inline).

CORRECTION (2026-12-04): the Department Manager has its OWN
dashboard view, `resources/views/dashboard-department-manager.blade.php`
(v7, 2026-12-03) — it does NOT reuse the HR view. The lines below
that said "reuses this view" / "reusing the HR view" were stale and
are corrected in this push (see the struck notes in the file list).

`department_head` is display-only, never a stored value: the only
stored role value is `department_manager` (users.role and
employees.role, allow-listed in both models). The label shown to
Haroon/admins is "Department Manager / Department Head".

PENDING HAROON'S DECISION (not done in this push): P2-1 (audit
visibility — who sees the leave decision audit trail) and P2-2
(department report). Both need Haroon's decision first.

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
- `resources/views/dashboard-hr.blade.php`: STALE NOTE CORRECTED
  (2026-12-04) — the Department Manager does NOT reuse this view any
  more. Since v7 (2026-12-03) it has its OWN view,
  `resources/views/dashboard-department-manager.blade.php`
  ("Department Dashboard", "Department Manager" pill, own-department
  wording), and `DashboardController::departmentManagerDashboard()`
  returns that view. The @can guards on this HR view's Monthly Report
  / Leave Entitlements / Holidays buttons still stand (a manager
  passes none of them), but no manager ever renders this file.
- `resources/views/dashboard-department-manager.blade.php` (own view,
  NOT the HR view): the manager's pending-approvals list is
  pending-only — a head_approved leave leaves this queue once the
  Head approves it (their step is done); it then lives in the HR
  "Awaiting final approval" queue and in the leaves list with the
  "Head approved — awaiting HR" badge.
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
  department, rendering the manager's OWN
  `dashboard-department-manager` view (CORRECTED 2026-12-04: the old
  note here said "reusing the HR view" — that ended with v7 on
  2026-12-03).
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
  open /dashboard — PASS if it shows the manager's OWN Department
  Dashboard view (`dashboard-department-manager.blade.php`, "Department
  Dashboard" title, "Department Manager" pill — NOT the HR view) with
  Computing Labs numbers only, and NO Monthly Report button is shown.
  (CORRECTED 2026-12-04: the old test said "the HR-view dashboard" —
  the manager has had its own view since v7, 2026-12-03.)
- As M: /employees — PASS if only Computing Labs employees are listed;
  search "E2" (employee_id) — PASS if E2 does NOT appear (search leak).
- As M: open /employees/{E2} directly — PASS if 403.
- As M: open /employees/{E1} — PASS if the read-only record shows (no
  edit form); open /employees/{E1}/edit directly — PASS if 403; POST
  an update to E1 by direct URL — PASS if 403.
- As M: /leaves — PASS if only Computing Labs leaves (+ M's own) are
  listed; E2's leave must NOT appear.
- Two-step flow (2026-12-04 — replaces the old one-step approve test):
  E1 files a leave (team member) — PASS if M (Department Head) and HR
  both get a "needs a decision" notification.
- As M: POST approve E1's pending leave — PASS if status becomes
  `head_approved` (NOT `approved`, decided_by = M) and E1's balance
  `used` is UNCHANGED (days only reserved); PASS if E1's notification
  says "approved by your Department Head and sent to HR for final
  approval" (never just "approved"); PASS if the leave leaves M's
  pending-approvals queue and appears in HR's "Awaiting final
  approval" queue (dashboard + leaves list, separate section, not
  mixed into pending).
- As M: POST final-approve E1's head_approved leave by direct URL —
  PASS if 403 and the leave stays head_approved with balance unchanged.
- As M: POST reject E1's head_approved leave by direct URL — PASS if
  403 and the leave stays head_approved.
- As HR: open /dashboard — PASS if the "Awaiting final approval"
  section lists E1's leave with Final Approve / Reject buttons.
- As HR: POST final-approve E1's head_approved leave — PASS if status
  becomes `approved`, decided_by = HR, and E1's balance `used` grows
  by the leave days (consumed ONLY now); PASS if E1's notification
  now says "approved".
- As HR: POST reject a head_approved leave (fresh one, Head-approved
  first) — PASS if status becomes `rejected` and balance `used` is
  unchanged.
- As HR: POST approve a PENDING leave directly — PASS if it goes
  straight to `approved` with balance consumed (no forced two-step).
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
- Manager guard (2026-12-04, P1-2): set a login's role to
  `department_manager` with NO linked employee (Users create/edit) —
  PASS if refused with the link/department error; set an employee's
  role to `department_manager` with NO department (Employees
  create/edit) — PASS if refused; a Department Head with no link /
  no department shows the amber warning on the Users/Employees edit
  forms.
- Demo login (2026-12-04, P1-1): set `DEMO_MANAGER_PASSWORD` (12+
  chars) in .env, run `php artisan db:seed` — PASS if login
  `head@uni.local` exists with role `department_manager`, linked to
  employee 7050 in Computing Labs. Without the env var — PASS if
  seeding still succeeds and warns that the demo login was skipped.
