# Permission Matrix — University Biometric Attendance (FAST NUCES CFD)

- **Source code read:** `main` branch, commit `c6ba8a0b5479bf79f7e4546d0854a65d7285e3c8`
  (2026-12-05 07:39 UTC). NOTE: the task brief named HEAD `ede061fa`;
  by the time this document was written, `main` had moved ahead to
  `c6ba8a0b` — the matrix below is built from `c6ba8a0b`, not `ede061fa`.
- **Method:** static read only — `routes/web.php`, `routes/auth.php`,
  every controller in `app/Http/Controllers/`, all 30 `Gate::define`
  calls in `app/Providers/AppServiceProvider.php`, `app/Models/User.php`
  (`effectiveRole()`, `isAdmin()`, `isActiveAccount()`), and
  `app/Http/Requests/Auth/LoginRequest.php` (deactivation at login).
  No code was run; nothing below is live-verified.
- **Roles:** `admin`, `super_admin`, `hr` (HR), `it` (IT), `department_manager`
  (DM / Department Head), `employee` (plain employee).
- **Legend:** ✅ allowed · ❌ 403 · ◐ allowed but scoped / conditional ·
  ↩️ not a 403 — redirect with an error message instead · **verify nahi hua**
  = could not be determined from the static read, do not assume.

## 1. How roles and gates work

- **Effective role** (`User::effectiveRole()`): the HIGHER of `users.role`
  and the linked `Employee.role` (rank: employee 0, hr/it/department_manager 1,
  admin 2, super_admin 3; unknown values rank 0). `isAdmin()` is true for
  `admin` **and** `super_admin`, so the two are identical on every gate.
  The only places `super_admin` differs from `admin` are:
  `UserController::store` (only a `super_admin` may create a login with role
  `admin` / `super_admin` / `department_manager` — a plain admin gets an
  error redirect, not a 403) and the last-`super_admin` guards
  (`ProfileController::destroy`, `UserController::destroy`,
  `EmployeeController::destroy`).
- **Active account:** every gate requires `isActiveAccount()` — the linked
  employee record must have `is_active = true` (an unlinked login counts as
  active). A deactivated employee **cannot log in at all**
  (`LoginRequest` refuses with "Your account is deactivated"); the gate
  check therefore only bites on a stale session. Routes with **no gate**
  (dashboard, notifications, profile, punch/leaves/corrections list pages)
  do **not** re-check `is_active` in the controller — a deactivated user
  with a stale session reaching one of those pages is **verify nahi hua**.
- **There is no `AuthServiceProvider`** — all gates live in
  `AppServiceProvider::boot()`.
- **Self-decision rule:** nobody approves / rejects / cancels / deletes /
  marks-paid their **own** record — not even a `super_admin`
  (`blockSelfDecision()` in `LeaveController`, `PunchCorrectionRequestController`,
  `ShiftChangeRequestController`, `OvertimeApprovalController`,
  `LeaveEncashmentController`). It is a 403, and the buttons are hidden in
  the views, so it only ever arrives via a direct request.
- **Department scope:** a DM only ever sees / decides their **own**
  department (`managedDepartmentId()` = linked employee's `department_id`).
  An unlinked DM (no department) sees nothing — never all departments.
  Admin and HR are unscoped (global).

## 2. Gate table (all 30 gates in `AppServiceProvider`)

| Gate | admin | super_admin | HR | IT | DM | employee |
|---|---|---|---|---|---|---|
| `manage-employees` | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| `view-department-employees` | ✅ | ✅ | ✅ | ❌ | ✅ (own dept) | ❌ |
| `manage-devices` | ✅ | ✅ | ❌ | ✅ | ❌ | ❌ |
| `change-device-verification-mode` | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| `manage-departments` | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| `manage-shifts` | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| `view-reports` | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `view-payroll` | ✅ | ✅ | ✅ | ❌ | ✅ (own dept, CSV only — see §3) | ✅ (own row only) |
| `manage-overtime` | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `file-overtime` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ (any active login; own entries only) |
| `view-audit-log` | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ |
| `approve-leaves` | ✅ | ✅ | ✅ | ❌ | ✅ (own dept) | ❌ |
| `final-approve-leaves` | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `view-own-attendance` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ (any active login) |
| `view-hr-dashboard` | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `view-it-dashboard` | ✅ | ✅ | ❌ | ✅ | ❌ | ❌ |
| `manage-leave-balances` | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `view-holidays` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ (any active login) |
| `view-holidays-nav` | ✅ | ✅ | ✅ | ✅ | ❌ (nav link only; page itself still open by URL) | ✅ |
| `view-leave-balances` | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `manage-leaves` | ✅ | ✅ | ✅ | ❌ | ✅ (own dept) | ❌ |
| `manage-punches` | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `manage-punch-corrections` | ✅ | ✅ | ✅ | ❌ | ✅ (own dept) | ❌ |
| `manage-shift-changes` | ✅ | ✅ | ✅ | ❌ | ✅ (own dept) | ❌ |
| `manage-holidays` | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `manage-backups` | ✅ | ✅ | ❌ | ✅ | ❌ | ❌ |
| `manage-email-settings` | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| `manage-auto-checkout` | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| `manage-leave-encashment` | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `view-leave-encashment` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ (any active login; scoped) |

**Unused gates — verify nahi hua:** `view-hr-dashboard`,
`view-it-dashboard` and `view-own-attendance` are defined but **no
controller, route or view references them** (searched `app/`). The
dashboards are dispatched by `effectiveRole()` in
`DashboardController::index`, not by these gates. Whether they are
dead code or intended for future use could not be determined statically.

## 3. Route matrix — `routes/web.php` (107 routes)

All routes below are inside the `auth` middleware group except `GET /`.
"Gate" is the `Gate::authorize` / `Gate::allows` call in the controller
method; where there is no gate, the controller's own scope check is named.

### 3.1 Home, dashboard, My Record, profile, notifications

| Route | Gate / check | admin | super_admin | HR | IT | DM | employee |
|---|---|---|---|---|---|---|---|
| `GET /` (welcome) | none — public | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| `GET /dashboard` | none — role arm in `DashboardController::index` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| `GET /my-record` | none — `EmployeeController::myRecord` → `show()` rules; unlinked login ↩️ redirects to dashboard with "ask an admin to link it" | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ (linked) / ↩️ (unlinked) |
| `GET /profile` | none — own profile only | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| `PATCH /profile` | none — own only; `name`/`email` are forced back to stored values, only `email_notifications` changes | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| `DELETE /profile` | none — own only, `current_password` required; last `super_admin` ↩️ refused with error | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ (last super_admin ↩️) |
| `POST /profile/photo` | none — own only, JPG/PNG/WebP ≤ 2 MB | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| `DELETE /profile/photo` | none — own only | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| `GET /notifications` | none — own notifications only | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| `POST /notifications/read-all` | none — own only | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| `POST /notifications/{id}/read` | none — own only; another user's id → 404, not 403 | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ (own id; other's id 404) |

### 3.2 Employees (`employees` resource + `users` resource)

| Route | Gate / check | admin | super_admin | HR | IT | DM | employee |
|---|---|---|---|---|---|---|---|
| `GET /employees` | `view-department-employees` | ✅ | ✅ | ✅ | ❌ | ✅ own dept | ❌ |
| `GET /employees/create` | `manage-employees` | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| `POST /employees` | `manage-employees` | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| `GET /employees/{id}` | `authorizeEmployeeAccess` — admin any; HR any (read-only); DM own dept; IT/employee own record only | ✅ | ✅ | ✅ | ◐ own only | ◐ own dept | ◐ own only |
| `GET /employees/{id}/edit` | `authorizeEmployeeEdit` (`canEditEmployee`) — admin/HR/IT any; DM own dept; employee NEVER, not even own record | ✅ | ✅ | ✅ | ✅ | ◐ own dept | ❌ |
| `PUT/PATCH /employees/{id}` | same as edit | ✅ | ✅ | ✅ | ✅ | ◐ own dept | ❌ |
| `DELETE /employees/{id}` | `manage-employees`; self-delete ↩️ refused; last admin / last super_admin ↩️ refused; employee with punch/leave history ↩️ refused (deactivate instead) | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| `GET /users` | `manage-employees` | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| `GET /users/create` | `manage-employees` | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| `POST /users` | `manage-employees`; only `super_admin` may assign role `admin` / `super_admin` / `department_manager` (plain admin ↩️ error, not 403); DM role needs a linked employee with a department (↩️ otherwise) | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| `GET /users/{id}/edit` | `manage-employees` | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| `PUT/PATCH /users/{id}` | `manage-employees` | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| `DELETE /users/{id}` | `manage-employees`; self-delete ↩️; last admin / last super_admin ↩️ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |

No `GET /users/{id}` route exists (`users` resource excludes `show`).

### 3.3 Departments, shifts, devices

| Route | Gate / check | admin | super_admin | HR | IT | DM | employee |
|---|---|---|---|---|---|---|---|
| `departments` resource (7 routes) | `manage-departments` | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| `shifts` resource (7 routes) | `manage-shifts` | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| `devices` resource (7 routes) | `manage-devices`, plus `change-device-verification-mode` on mode set/change (see below) | ✅ | ✅ | ❌ | ✅ | ❌ | ❌ |
| `POST /devices` (store) | `manage-devices`; a non-admin asking for `verification_mode` other than `fingerprint` ❌ 403; omitted mode defaults to `fingerprint` | ✅ | ✅ | ❌ | ◐ fingerprint only | ❌ | ❌ |
| `PUT/PATCH /devices/{id}` (update) | `manage-devices`; IT may edit every other field, but CHANGING `verification_mode` ❌ 403 (an omitted mode field is not a change) | ✅ | ✅ | ❌ | ◐ no mode change | ❌ | ❌ |
| `GET /device-settings`, `POST /device-settings` | `manage-devices` | ✅ | ✅ | ❌ | ✅ | ❌ | ❌ |
| `POST /devices/{id}/test-connection` | `manage-devices` (config check only, never claims the device is online) | ✅ | ✅ | ❌ | ✅ | ❌ | ❌ |
| `GET /devices/{id}/ingestion-status`, `POST /devices/{id}/ingest` | `manage-devices` (ingestion is a stub — logs "not yet live", writes nothing) | ✅ | ✅ | ❌ | ✅ | ❌ | ❌ |

### 3.4 Punches and punch corrections

| Route | Gate / check | admin | super_admin | HR | IT | DM | employee |
|---|---|---|---|---|---|---|---|
| `GET /punches` | none — scoped: admin/HR all; DM own dept (`?employee_id=` of a real other-dept employee ❌ 403); IT/employee own code only; unlinked login sees an empty list + notice, not 403 | ✅ | ✅ | ✅ | ✅ own only | ✅ own dept | ✅ own only |
| `POST /punches` | `manage-punches` | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `GET /punch-corrections` | none — deciders see all (DM own dept); others own only | ✅ | ✅ | ✅ | ✅ own only | ✅ own dept | ✅ own only |
| `GET /punch-corrections/create` | none — deciders may file for any employee (DM own dept); others self only | ✅ | ✅ | ✅ | ✅ self | ✅ own dept | ✅ self |
| `POST /punch-corrections` | none — same scope; DM filing for another dept ❌ 403; non-decider filing is forced to own record | ✅ | ✅ | ✅ | ✅ self | ◐ own dept | ✅ self |
| `POST /punch-corrections/{id}/approve` | `manage-punch-corrections`; DM = step 1 only (head-approve, forwards to HR, no punch created); admin/HR = final (creates punch); self ❌ 403; DM other dept ❌ 403 | ✅ | ✅ | ✅ | ❌ | ✅ own dept, step 1 | ❌ |
| `POST /punch-corrections/{id}/reject` | `manage-punch-corrections`; self ❌ 403; DM other dept ❌ 403 | ✅ | ✅ | ✅ | ❌ | ✅ own dept | ❌ |

### 3.5 Shift changes

Same shape as punch corrections, gate `manage-shift-changes`.

| Route | Gate / check | admin | super_admin | HR | IT | DM | employee |
|---|---|---|---|---|---|---|---|
| `GET /shift-changes` | none — deciders all (DM own dept); others own only | ✅ | ✅ | ✅ | ✅ own only | ✅ own dept | ✅ own only |
| `GET /shift-changes/create` | none — deciders any (DM own dept); others self only | ✅ | ✅ | ✅ | ✅ self | ✅ own dept | ✅ self |
| `POST /shift-changes` | none — DM other dept ❌ 403; non-decider forced to own record | ✅ | ✅ | ✅ | ✅ self | ◐ own dept | ✅ self |
| `POST /shift-changes/{id}/approve` | `manage-shift-changes`; DM = step 1 only (`pending` → `head_approved`); admin/HR = final (applies the shift); self ❌ 403; DM other dept ❌ 403 | ✅ | ✅ | ✅ | ❌ | ✅ own dept, step 1 | ❌ |
| `POST /shift-changes/{id}/reject` | `manage-shift-changes`; self ❌ 403; DM other dept ❌ 403 | ✅ | ✅ | ✅ | ❌ | ✅ own dept | ❌ |

### 3.6 Leaves

| Route | Gate / check | admin | super_admin | HR | IT | DM | employee |
|---|---|---|---|---|---|---|---|
| `GET /leaves` | none — approvers see all (DM own dept); others own only | ✅ | ✅ | ✅ | ✅ own only | ✅ own dept | ✅ own only |
| `GET /leaves/create` | none — `manage-leaves` may file for others (DM own dept; `?employee_id=` of another dept ❌ 403); others self only | ✅ | ✅ | ✅ | ✅ self | ✅ own dept | ✅ self |
| `POST /leaves` | none — same scope; DM other dept ❌ 403; non-manager forced to own record; unlinked non-manager ↩️ error (not 403) | ✅ | ✅ | ✅ | ✅ self | ◐ own dept | ✅ self |
| `GET /leaves/{id}` | `authorizeLeaveAccess` — approvers any (DM own dept); others own only | ✅ | ✅ | ✅ | ◐ own only | ◐ own dept | ◐ own only |
| `GET /leaves/{id}/edit` | `authorizeLeaveAccess` + `authorizeLeaveEdit` (DM cannot edit another's); rejected/cancelled ❌ 403 for everyone; non-pending ❌ 403 for non-managers; owner cannot edit own decided leave ❌ 403 | ◐ | ◐ | ◐ | ◐ own pending only | ◐ own-dept pending, never another's | ◐ own pending only |
| `PUT/PATCH /leaves/{id}` | same as edit, plus owner may never change `employee_id` of own leave ❌ 403 | ◐ | ◐ | ◐ | ◐ own pending only | ◐ own-dept pending, never another's | ◐ own pending only |
| `DELETE /leaves/{id}` | owner/admin rule, no gate: pending — owner or admin; rejected/cancelled — admin only; approved/`head_approved` — NEVER, ↩️ error redirect (not 403) | ◐ | ◐ | ❌ other's pending | ❌ | ❌ other's pending | ◐ own pending only |
| `POST /leaves/{id}/approve` | `approve-leaves`; DM = step 1 (`pending` → `head_approved`); admin/HR = final (`approved`, consumes balance); self ❌ 403; DM other dept ❌ 403; already `head_approved` ↩️ error (use final-approve) | ✅ | ✅ | ✅ | ❌ | ✅ own dept, step 1 | ❌ |
| `POST /leaves/{id}/reject` | `approve-leaves`; pending or `head_approved` only; DM may NOT reject a `head_approved` leave ❌ 403 (HR/admin only); self ❌ 403; DM other dept ❌ 403 | ✅ | ✅ | ✅ | ❌ | ◐ pending only, own dept | ❌ |
| `POST /leaves/{id}/final-approve` | `final-approve-leaves`; moves `head_approved` → `approved`; DM ❌ 403 even for own dept; self ❌ 403 | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `POST /leaves/{id}/cancel` | pending/`head_approved` — owner or approver (DM own dept); approved — approver only + mandatory note, never the owner (❌ 403 self); rejected/cancelled — **verify nahi hua** (no explicit branch read for these statuses in `cancel()`) | ◐ | ◐ | ◐ | ◐ own pending only | ◐ own dept | ◐ own pending only |

### 3.7 Holidays, leave balances, encashment

| Route | Gate / check | admin | super_admin | HR | IT | DM | employee |
|---|---|---|---|---|---|---|---|
| `GET /holidays` | `view-holidays` (any active login) | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| `GET /holidays/create`, `POST /holidays`, `GET /holidays/{id}/edit`, `PUT/PATCH /holidays/{id}`, `DELETE /holidays/{id}` | `manage-holidays` | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `GET /leave-balances` | `view-leave-balances` | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `POST /leave-balances`, `PATCH /leave-balances/{id}` | `manage-leave-balances` | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `GET /year-end-encashment` | `view-leave-encashment` (any active; scoped: admin/HR all, DM own dept, others own row) | ✅ | ✅ | ✅ | ✅ own row | ✅ own dept | ✅ own row |
| `GET /year-end-encashment/settings`, `POST /year-end-encashment/settings` | `manage-leave-encashment` | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `POST /year-end-encashment/mark-paid`, `POST /year-end-encashment/mark-unpaid` | `manage-leave-encashment`; self ❌ 403; year must be settled (rollover run) or ↩️ error | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |

No `GET /holidays/{id}` route exists (`holidays` resource excludes `show`).

### 3.8 Reports, overtime, audit log, email/auto-checkout settings, backups

| Route | Gate / check | admin | super_admin | HR | IT | DM | employee |
|---|---|---|---|---|---|---|---|
| `GET /reports/monthly` | `view-payroll` + explicit DM abort: DM ❌ 403 (payroll HTML is admin/HR only; DM sees own dept on dashboard, not this page) | ✅ | ✅ | ✅ | ❌ | ❌ | ✅ own row |
| `GET /reports/monthly.csv`, `GET /reports/payroll.csv` | `view-payroll` (same gate, no DM abort — DM gets own-dept CSV) | ✅ | ✅ | ✅ | ❌ | ✅ own dept | ✅ own row |
| `GET /reports/daily` | `view-reports` | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `GET /overtime-approvals` | `manage-overtime` (all) or `file-overtime` (own only) — every active login opens it, scoped | ✅ | ✅ | ✅ | ✅ own only | ✅ own only | ✅ own only |
| `POST /overtime-approvals` | same two gates; non-manager filing for anyone else ❌ 403; admin/HR filing for THEMSELVES ↩️ error (not 403); minutes capped by the real after-shift stay (no verifiable stay ↩️ error) | ✅ | ✅ | ✅ | ✅ self | ✅ self | ✅ self |
| `POST /overtime-approvals/{id}/approve`, `POST /overtime-approvals/{id}/reject` | `manage-overtime`; self ❌ 403 | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `GET /audit-logs`, `GET /audit-logs.csv` | `view-audit-log` (read-only; no edit/delete routes exist) | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ |
| `GET /email-settings`, `POST /email-settings`, `POST /email-settings/test` | `manage-email-settings`; test refuses while sending is OFF (↩️, not 403) | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| `GET /auto-checkout-settings`, `POST /auto-checkout-settings` | `manage-auto-checkout` | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| `GET /backups`, `POST /backups/run`, `POST /backups/{file}/restore`, `GET /backups/{file}/download` | `manage-backups`; restore additionally has `password.confirm` middleware (unconfirmed password ↩️ redirects to confirm-password BEFORE the gate runs); download of a missing file → 404 after the gate | ✅ | ✅ | ❌ | ✅ | ❌ | ❌ |

## 4. Route matrix — `routes/auth.php` (13 routes, no role gates)

Guest-only: `GET/POST /login`, `GET/POST /forgot-password`,
`GET /reset-password/{token}`, `POST /reset-password`
(registration routes are commented out — no public sign-up).
Auth-only, no role check: `GET /verify-email`,
`GET /verify-email/{id}/{hash}`, `POST /email/verification-notification`,
`GET/POST /confirm-password`, `PUT /password`, `POST /logout`.
Email verification itself is unenforced (`MustVerifyEmail` off until SMTP
is decided — see `User.php` comment), so the verify routes are reachable
but change nothing today.

## 5. Things that could NOT be verified (verify nahi hua)

- **Live behaviour:** nothing here was executed. The companion test
  `tests/Feature/RouteGateCoverageTest.php` asserts the table above, but
  it has not been run (static work only) — see its header.
- **Base commit drift:** brief said HEAD `ede061fa`; file was built from
  `c6ba8a0b` (2026-12-05 07:39 UTC). Any gate/route change between the
  two commits is not covered by a diff here.
- **Unused gates** `view-hr-dashboard`, `view-it-dashboard`,
  `view-own-attendance`: defined, never referenced — dead code or
  future use, undetermined.
- **Deactivated account + stale session on gate-less routes**
  (dashboard, notifications, profile, list pages): no `is_active`
  check in those controllers; login is blocked, but a stale session's
  exact response is undetermined.
- **`POST /leaves/{id}/cancel` for rejected/cancelled leaves:** no
  explicit branch for those statuses was found in `cancel()` — the
  outcome (error redirect vs silent no-op) is undetermined.
- **Unlinked logins:** several owner checks resolve ownership via the
  email fallback (`actorEmployeeId()`); an unlinked login whose email
  matches no employee record owns nothing (fail closed) — but the exact
  response per route for that case was not traced route by route.
- **`backups/run` and `backups/{file}/restore` allowed-side behaviour:**
  `run` dispatches `backup:database` (sync queue = runs inside the
  request); `restore` rewrites the whole database. Gate is proven by
  `backups.index`; the run/restore side effects were deliberately not
  exercised in the test.
- **View-level hiding vs route-level 403:** nav links hide many forbidden
  pages (e.g. DM never sees the payroll link), but the matrix records
  the route-level answer only — a hidden link is not a 403.

## 6. Sources (exact files read, `main` @ `c6ba8a0b`)

`routes/web.php`, `routes/auth.php`,
`app/Providers/AppServiceProvider.php` (all 30 gates; no
`AuthServiceProvider` exists), `app/Models/User.php`,
`app/Http/Requests/Auth/LoginRequest.php` (deactivation),
controllers: `AttendancePunchController`, `AuditLogController`,
`AutoCheckoutSettingsController`, `BackupController`,
`DashboardController`, `DepartmentController`, `DeviceController`,
`DeviceIngestionController`, `DeviceSettingsController`,
`EmailSettingsController`, `EmployeeController`, `HolidayController`,
`LeaveBalanceController`, `LeaveController`, `LeaveEncashmentController`,
`NotificationController`, `OvertimeApprovalController`,
`ProfileController`, `PunchCorrectionRequestController`,
`ReportController`, `ShiftChangeRequestController`, `ShiftController`,
`UserController`.
