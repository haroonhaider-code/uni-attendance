# Live Test Failures — Fix Round 9 (2026-12-06)

Haroon's live full-suite run at HEAD `1c7aa8e9` (2026-12-06 ~16:11 PKT):
**140 passed, 5 failed (819 assertions, 58.43s).**

The `{leaf}` fix from round 8 is PROVEN live: all 4 owner-delete tests pass,
MustChangePasswordTest 4/4 passes, GET `/leaves/1` passes for HR / DM /
employee. All 5 remaining failures were in RouteGateCoverageTest only.

## Failure 1 — admin GET /departments/3: expected 200, got 302

- **Root cause:** `app/Http/Controllers/DepartmentController.php` `show()`
  (lines 60-65) redirected to `departments.edit` by design, and
  `resources/views/departments/show.blade.php` did not exist at all
  (404 on GitHub). App gap, not a test bug — the same pattern as
  `DeviceController::show()` before round 8 built the devices show view.
  The test fixture is correct (a real department created in setUp).
  The route is a plain `Route::resource('departments', ...)`
  (routes/web.php:51, parameter `{department}` — regular singular, no
  `{leaf}`-type trap).
- **Fix:**
  - `DepartmentController::show()` now returns
    `view('departments.show', ...)` after the same `manage-departments`
    gate, passing `department`, `employeeCount` (same
    `Employee::where('department_id', ...)->count()` pattern as `edit()`),
    and `employees` ordered by name — commit `ea28c0f3`.
  - New `resources/views/departments/show.blade.php` (78 lines) — mirrors
    `devices/show.blade.php` structure and departments index/edit style:
    FAST NUCES eyebrow, "Department — {name}" heading, read-only
    subtitle, Edit button guarded by `@can('manage-departments')`, Back
    to Departments button, details card (Name, Code with "Not set"
    fallback, Employees count, Created date), employee table
    (Employee ID, Name, Designation — all fields verified on the Employee
    model) with an empty state. No new routes, no gate changes —
    commit `0a20cd4f`.
  - Blade safety: no packed directives (`@endif@if` etc.), no `@php`
    blocks; compiled OK with the real BladeCompiler (PHP 8.3 +
    illuminate/view 13), `php -l` clean on the controller.

## Failures 2-5 — hr (:613), it (:710), department manager (:811), employee (:927)

- **Error:** `Call to undefined method
  Symfony\Component\HttpFoundation\StreamedResponse::status()` at
  `tests/Feature/RouteGateCoverageTest.php:290` (the `check()` helper's
  `'ok'` branch).
- **Root cause:** `$this->call()` returns a TestResponse and
  `$response->status()` is forwarded to the base response. Normal
  responses are `Illuminate\Http\Response` (has `status()`), but CSV
  download routes return a `StreamedResponse`, which has no `status()`
  method. First streamed route per role, in check-list order:
  - **HR:** `reports.monthly.csv` (test line 679, `'ok'`) →
    `ReportController::exportCsv` (line 200,
    `response()->streamDownload(...)`), gate `view-payroll` first.
  - **IT:** `reports.monthly.csv` + `reports.payroll.csv` (lines 774-775)
    are `'forbidden'` — the gate aborts 403 BEFORE streaming, so those
    return normal 403 responses and do not error. First streamed `'ok'`
    is `audit-logs.csv` (line 782) → `AuditLogController::exportCsv`
    (line 56, `streamDownload`), gate `view-audit-log` first.
  - **Department manager:** `reports.monthly.csv` (line 882, `'ok'`) →
    `ReportController::exportCsv`, gate `view-payroll` first.
  - **Employee:** `reports.monthly.csv` (line 991, `'ok'`) →
    `ReportController::exportCsv`, gate `view-payroll` first.
  - Super admin passes because its check list contains no CSV routes.
  - Both report CSV routes map in routes/web.php (`reports.monthly.csv`
    :124, `reports.payroll.csv` :129) to `ReportController::exportCsv`;
    `audit-logs.csv` (:175) maps to `AuditLogController::exportCsv`.
- **Fix (test file only, `tests/Feature/RouteGateCoverageTest.php`,
  commit `5eb58a4b`):**
  - All 8 `->status()` replaced with `->getStatusCode()` — defined on
    Symfony's base `Response`, works for Response, StreamedResponse,
    RedirectResponse: 6 in `check()` (lines 290, 292, 294, 297, 299, 300)
    and 2 in `checkWithConfirmedPassword()` (lines 315, 318). Grep
    confirmed 0 `->status()` remain.
  - In the `check()` `'ok'` branch only (new lines 291-295): if
    `$response->baseResponse instanceof StreamedResponse`, asserts the
    `Content-Disposition` header contains `attachment` — proves the route
    genuinely returned the CSV download, not just any 200. The stream is
    never executed (no `streamedContent()` call).
  - **No route skipped, no expectation weakened:** `'ok'` CSV routes still
    assert 200 + attachment (gate passed → 200 + download); `'forbidden'`
    CSV routes (IT monthly/payroll) still assert 403 (gate blocks before
    streaming). `php -l` clean on the test file.

## What must stay green (all passed in the same live run)

- LeaveBusinessLogicTest 46/46, MustChangePasswordTest 4/4,
  MissedPunchAlertsTest 13/13, ShiftScheduleTest 14/14,
  AutoCheckoutTest 12/12, ClosedYearFreezeTest 7/7,
  DeviceOfflineAlertTest 5/5, PayrollExportTest 8/8,
  RouteGateCoverageTest super admin / guest / deactivated / restore.

## Commits (on main, in order)

- `5eb58a4b` — test helper: `getStatusCode()` + streamed attachment assert.
- `ea28c0f3` — DepartmentController::show() returns read-only view.
- `0a20cd4f` — new `departments/show.blade.php` detail view.

## New HEAD (verified as main tip via GitHub API)

`0a20cd4fbfd1ce2d612b4cfcf6bc2499b93ad17f` — "Add read-only
departments/show.blade.php detail view (Group C fix, 2026-12-06)",
2026-12-06T11:14:55Z. Verified at tip by API read-back: test file has
0 `->status()` / 8 `->getStatusCode()` with the StreamedResponse assert
present; DepartmentController returns the show view (no redirect to edit
in `show()`); `departments/show.blade.php` exists (5510 bytes).

## Haroon's re-test (PowerShell, one command per line)

- `git checkout main`
- `git pull` — HEAD `0a20cd4f` honi chahiye (fix log push ke baad HEAD badlega — pull ke baad `git log --oneline -1` se naya HEAD check karein)
- `php artisan test` — full suite, **145 pass / 0 fail expected** (NEVER `migrate:fresh`)
- `php artisan view:clear`
- `taskkill /F /IM php.exe`
- `php artisan serve` — fresh serve, browser Ctrl+F5
- Manual check: `/departments/3` (ya koi bhi department) admin se kholo — read-only detail page dikhni chahiye, edit par redirect nahi hona chahiye.

## Notes

- Static work only in this VM — no artisan/test run here (no laptop DB);
  live verification rests on Haroon's laptop run.
- No secrets pushed; docs branch untouched; no gate/RBAC weakened;
  12-char password rule untouched.
