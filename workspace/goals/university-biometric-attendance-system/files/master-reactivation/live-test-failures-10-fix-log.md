# Live Test Failures — Fix Log Round 10

- Live run: HEAD `8f708a29`, 2026-12-06 ~16:17 PKT — **144 pass / 1 fail** (949 assertions, 35.43 s)
- Only failure: `RouteGateCoverageTest > test_employee_role_gate_coverage` (line 1017)
- Fix: test file only. No app code changed. No gate/RBAC weakened. No password rule touched.
- New HEAD: `fc0ee347701753c2f5418e92de6ab81644c6068c` (verified as main tip via GitHub API)

## The failure

```
Failed asserting that a row in the table [leaves] matches the attributes {
    "employee_id": 3,
    "from_date": "2026-12-29",
    "status": "pending"
}.
Found similar results: [
    { "employee_id": 3, "from_date": "2026-12-22", "status": "cancelled" },
    { "employee_id": 3, "from_date": "2026-12-08", "status": "pending" }
].
```

- Line 1014 (`$ownLeaveToCancel` is now `cancelled`) PASSED.
- Line 1015 (`$ownLeaveToDelete` is gone from the DB) PASSED.
- Line 1017 (a pending leave for employee 3 from `2026-12-29`) FAILED.

## Root cause — TEST bug, app behaved correctly

The test reused the exact same date range for two different purposes, and ran them in the wrong order:

1. Fixture (test setup): `$ownLeaveToDelete = pendingLeave(staffEmployee, $fromD, $toD)` — a pending leave for employee 3, `2026-12-29` → `2026-12-30` (`leaveDates(23)` from the 2026-12-06 run date).
2. Check list, earlier entry: `POST leaves.store` with `employee_id = otherStaffEmployee->id`, `from_date = $fromD`, `to_date = $toD`, reason "Tried filing for other." — expected `redirect`.

What `LeaveController::store()` does with that POST (verified in code, `app/Http/Controllers/LeaveController.php`):

- The filer is a plain employee, so `Gate::allows('manage-leaves')` is false and the controller overrides the target: `$data['employee_id'] = $this->actorEmployeeId()` (= employee 3, self). The "silently files for self" behaviour itself works.
- It then calls `hasOverlap(3, '2026-12-29', '2026-12-30', ...)` — and `$ownLeaveToDelete` is a pending leave for employee 3 on exactly those dates. `hasOverlap()` counts `pending`/`head_approved`/`approved` leaves, so it returns true.
- `store()` returns `back()->withErrors(...)` — "already has a pending/approved leave on these dates (overlap)". That IS a redirect, so the check's `redirect` expectation passed while nothing was created.
- Later in the same check list, `DELETE leaves.destroy $ownLeaveToDelete` removed the fixture. At assertion time no `2026-12-29` pending leave existed for employee 3 — exactly what the failure output shows.

So the overlap guard did its job. The app must reject a second pending leave on dates already covered by a pending leave. The test's expectation was only satisfiable if the POST ran after the delete, or on a free range — it did neither.

Ruled out (checked in code, not guessed):

- Re-target failure: the override runs before the overlap check (`store()`, override block then `hasOverlap` call), and the overlap fired against employee 3's own fixture — proof the override happened.
- Balance exhaustion: at POST time employee 3 had 6 reserved casual days (3 fixtures x 2 working days) of a 15-day entitlement; the new leave needs 2 working days. Not the blocker, and the overlap check runs first anyway.
- Holiday/off-day range: `2026-12-29`/`30` are Tue/Wed, working days on the Faculty Shift. Not the blocker.
- Date drift: `leaveDates()` is relative to `Carbon::today()`; the run date 2026-12-06 gives `$fromD = 2026-12-29` exactly as the failure shows.

## Fix — test only

File: `tests/Feature/RouteGateCoverageTest.php` (employee test only)

- New free range: `[$fromE, $toE] = $this->leaveDates(4)` → `2026-12-10` (Thu) → `2026-12-11` (Fri). Two working days, collides with no fixture in this test (fixtures: Dec 8–9, 15–16, 22–23, 29–30; punches Dec 4; OT Dec 3). Balance at POST time: 6 of 15 casual days reserved, 2 requested — fits.
- The `POST leaves.store` "Tried filing for other." entry now files `from_date = $fromE`, `to_date = $toE`.
- The line-1017 assertion now checks `from_date = $fromE` (pending, employee 3).
- Comments added at both places explaining why `$fromD` cannot be reused (fixture occupies it until the DELETE runs later in the list).

No other role test has this pattern: the admin/HR/DM "file for other" POSTs target a different employee whose fixtures do not cover those dates, and they pass. Only the employee test re-targets to self onto an occupied range.

## Verification

- `php -l` clean on the edited test file.
- Diff vs main tip: only the 3 intended changes in the employee test (new range, POST dates, assertion dates + comments). The round-9 `getStatusCode()` helper fix (8 occurrences) is preserved.
- NOTE — raw.githubusercontent.com served a STALE copy of this file (still `->status()`, 1069 lines) during this round. The file was re-fetched from the GitHub API contents endpoint (authoritative, 1074 lines, blob `96ecdc18...`) and the fix was applied to that copy. Never trust raw CDN freshness for this file again — verify via API.
- No artisan/test run in this VM (no laptop DB). Live verification rests on Haroon's laptop run.

## Commits

- (test fix, commit `5906ed5a`) `tests/Feature/RouteGateCoverageTest.php` — employee "file for other" POST + assertion moved to a free date range
- (this log, commit `fc0ee347`) `workspace/goals/university-biometric-attendance-system/files/master-reactivation/live-test-failures-10-fix-log.md`

## Haroon's re-test steps (PowerShell, one command per line)

- `git checkout main`
- `git pull` — HEAD (new tip) honi chahiye
- `php artisan test --filter=RouteGateCoverageTest` — 9 pass expected
- `php artisan test` — full suite, **145 pass / 0 fail** expected, NEVER `migrate:fresh`
- `php artisan view:clear`
- `taskkill /F /IM php.exe`
- `php artisan serve` — fresh serve, browser Ctrl+F5

## What stays green (passed in the same live run, untouched)

- LeaveBusinessLogicTest 46/46, MustChangePasswordTest 4/4, MissedPunchAlertsTest 13/13, ShiftScheduleTest 14/14, AutoCheckoutTest 12/12, ClosedYearFreezeTest 7/7, DeviceOfflineAlertTest 5/5, PayrollExportTest 8/8, RouteGateCoverageTest admin / super admin / HR / IT / department manager / guest / deactivated / restore
