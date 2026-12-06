# Live Test Failures — Fix Log Round 11

- Live run: HEAD `062d0f30`, 2026-12-06 ~16:22 PKT — **142 passed, 3 failed (946 assertions)**.
- RouteGateCoverageTest 9/9 passed standalone FIRST (398 assertions) — the round-10 fix is confirmed.
- The 3 new failures passed in the two previous full runs (`1c7aa8e9`, `8f708a29`).
- All 3 share one signature: expected `'smtp_off'`, actual `'disabled'` for `email_status`.

## Failures

1. `DeviceOfflineAlertTest.php:117` — `offline device gets one alert per episode`
   `assertSame('smtp_off', $offline->data['email_status'])` — notification WAS created.
2. `MissedPunchAlertsTest.php:121` — `alerts employee with no checkin after trigger`
   `assertSame('smtp_off', $data['email_status'])` — alert + audit assertions before it passed.
3. `MissedPunchAlertsTest.php:251` — `missed checkout alert sent on auto checkout`
   Same assertion, same `'disabled'` actual.

## Root cause — test-isolation bug, NOT an app bug (proved from the code)

The email alert toggles live in a **local JSON file on disk**,
`storage/app/email-settings.json` (`EmailSettings::path()`). The test
suite's DB is `:memory:` SQLite (`phpunit.xml`), but `storage_path()`
is NOT redirected — the JSON is the real file on Haroon's laptop.
`RefreshDatabase` resets only the DB, never this file, so it persists
across test classes AND across separate `php artisan test` runs.

The poison write, step by step:

1. `tests/Feature/RouteGateCoverageTest.php:510-513` (admin check) POSTs
   `email-settings.update` with only `mail_host`, `mail_port`,
   `mail_from_address`, `mail_from_name` — NO `email_alerts_*` fields.
2. `EmailSettingsController::update()` reads the toggles with
   `$request->boolean('email_alerts_enabled')` etc. — an absent field
   reads as `false`. All four toggles become `false`.
3. `EmailSettings::save()` writes them into
   `storage/app/email-settings.json` (atomic temp + rename).
4. `AlertMailer::send()` checks `EmailSettings::alertEmailEnabled($type)`
   FIRST — master switch `false` → returns `'disabled'` before ever
   reaching the SMTP check. The notification data stores `'disabled'`.

Why the order matters (timeline evidence):

- In a single full run PHPUnit runs test files alphabetically:
  `DeviceOfflineAlertTest` and `MissedPunchAlertsTest` run BEFORE
  `RouteGateCoverageTest`, so they see the defaults (all toggles ON →
  `'smtp_off'`). The poison lands after them and nothing later reads
  the toggles — full runs at `1c7aa8e9` and `8f708a29` passed.
- In this run Haroon ran `php artisan test --filter=RouteGateCoverageTest`
  FIRST → the poison landed on disk → then the full suite's alert tests
  read `'disabled'`. Exactly the 3 observed failures, and only those 3.
- The only change since the passing runs was the round-10 test fix
  (date range) + a fix-log file — neither touches email logic. The
  `--filter`-first order is the trigger, not the code change.

Ruled out from the code:

- App defaults are correct: `EmailSettings::defaults()` sets all four
  toggles `true`; `all()` merges the stored file over defaults.
- The real form always submits the toggle fields
  (`email-settings/index.blade.php:101-123` — hidden `0` + checkbox `1`
  per toggle), so a real browser save behaves correctly. The coverage
  test POST omitting them is unrealistic.
- The only writer to the JSON is `EmailSettingsController::update()`
  (grep: one `EmailSettings::save` call site). No seeder writes it.
- `EmailSettings` has no in-request static cache — every read hits the
  file, so the poison takes effect immediately.

Same-pattern note (NOT a failure, not changed in app code):
`DeviceSettings` (`storage/app/device-settings.json`) is the same
on-disk pattern with an in-request static cache
(`DeviceOfflineAlertTest::setUp()` already calls `forgetCache()`).
Its coverage-test POST (`device-settings.update` with `[]`) cannot
write — `DeviceSettingsController::update()` requires
`offline_threshold_minutes`, so validation blocks the empty POST.
The TestCase fix below covers both files anyway, so the class of
leak is closed for both.

## Fixes (test code only — no app behaviour changed)

### Fix 1 — `tests/Feature/RouteGateCoverageTest.php` (commit `7cc77c07`)

The admin `email-settings.update` POST now includes the four toggles
as `1`, mirroring the real form with all boxes checked, with a comment
explaining why the fields must be present. This stops the poison at
its source — and self-heals the already-poisoned file on Haroon's
laptop on the next coverage run (the POST rewrites the JSON all-true).

### Fix 2 — `tests/TestCase.php` (commit `8126bfbe`)

Base `TestCase::setUp()` now stashes + deletes both on-disk settings
JSON files (`EmailSettings::path()`, `DeviceSettings::path()`) before
every test, so every test starts from the documented defaults (all
alert toggles ON); `tearDown()` restores the stashed contents verbatim
(or deletes a file a test created when none existed) and calls
`DeviceSettings::forgetCache()`. Tests can therefore never eat
Haroon's saved planned SMTP/device settings, and no test can ever
again depend on — or be poisoned by — leftover disk state, in any
run order.

Deliberately NOT done:

- The 3 assertions were NOT changed to expect `'disabled'` — that
  would bless silent alerts.
- No app change: defaults are `true`, the controller's `boolean()`
  read is correct for the real form, and `AlertMailer`'s
  `'disabled'`-before-`'smtp_off'` order is the honest behaviour
  (a switched-off alert type must report disabled, not pending).

## Verification

- `php -l` clean on both changed files.
- Diffs vs main tip verified: RouteGateCoverageTest diff is exactly
  the comment + 2 toggle lines; TestCase diff is exactly the stash /
  restore setUp + tearDown.
- No artisan/test run in this VM (no laptop DB) — live verification
  rests on Haroon's laptop run.
- Both files re-fetched from the GitHub API contents endpoint
  (authoritative — raw CDN served a stale copy in round 10) before
  editing, and read back from the API after pushing.

## Commits (on main, in order)

- `7cc77c07` — coverage test posts email alert toggles
- `8126bfbe` — TestCase stash + reset on-disk settings JSON
- (fix log — this file)

## Haroon's laptop — one manual cleanup (test junk, safe to delete)

`storage/app/email-settings.json` on the laptop currently holds the
poisoned values written by the coverage-test POST (`mail_host`
`smtp.example.com`, all four toggles `false`). It is 100% test junk:
Haroon never saved real SMTP settings (SMTP is undecided) and the
controller's `update()` is the only writer. Delete it before the
re-test so the live app's Email Settings page also shows the true
defaults again (all toggles ON, sender `attendance.cfd@nu.edu.pk`):

```powershell
del storage\app\email-settings.json
```

(If it says the file is not found, it is already gone — fine. The
test fixes make the suite pass either way; the delete only cleans
the live app's page.)

## Re-test (PowerShell, one command per line)

```powershell
git checkout main
git pull
php artisan test --filter=DeviceOfflineAlertTest
php artisan test --filter=MissedPunchAlertsTest
php artisan test
php artisan view:clear
taskkill /F /IM php.exe
php artisan serve
```

Expected: DeviceOfflineAlertTest 5/5, MissedPunchAlertsTest 13/13,
full suite **145 pass / 0 fail** (NEVER `migrate:fresh`).

## Stays green (untouched, passed in the same live run)

- RouteGateCoverageTest 9/9, LeaveBusinessLogicTest 46/46,
  MustChangePasswordTest 4/4, ShiftScheduleTest 14/14,
  AutoCheckoutTest 12/12, ClosedYearFreezeTest 7/7,
  PayrollExportTest 8/8, ProfileTest, Auth.
