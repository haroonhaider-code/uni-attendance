# Biometric Attendance - FAST NUCES CFD

Local on-premise biometric attendance software for FAST-NUCES,
Chiniot-Faisalabad Campus. Laravel 13 + Blade/Alpine/Tailwind.
Laptop prototype runs on SQLite; the university server target is
PostgreSQL 16 + Redis (see `DEPLOY.md`).

Features: role-based dashboards (super admin, admin, HR, IT,
Department Head, employee), employees/departments/shifts, ZKTeco
K40 Pro ADMS punch ingestion (multi-brand device records, CSV/USB
fallback), leave with Department Head final approval, punch
corrections, overtime, security/maintenance rosters, reports and
payroll export, audit log, encrypted backups.

## Laptop setup (Windows, PowerShell)

Run one command per line. Do not join commands with `&&` on older
PowerShell.

```
git pull
```

```
composer install --ignore-platform-req=ext-pdo_pgsql --ignore-platform-req=ext-pdo_sqlite
```

(The ignore flags are for the laptop CLI php.ini, which lacks those
extensions; the web side runs SQLite fine.)

```
php artisan migrate
```

```
npm install
```

```
npm run build
```

```
php artisan view:clear
```

Never run `php artisan migrate:fresh` on a database with real data.

First install on a new machine: copy `.env.example` to `.env`, set a
strong `ADMIN_PASSWORD` and `BACKUP_ENCRYPTION_KEY` in `.env`, then
run `composer run setup`. Re-running setup never rotates an existing
`APP_KEY`.

## Rules that must not change silently

- Visible frontend text: English only, short. Code comments: Roman Urdu.
- No em dash anywhere in the software. No horizontal scrollbar.
- Header colour locked; dark navy footer; sky-700/slate/white scheme.
- Department Head leave approval is final (role-wide toggle in Role Rights).
- No punch (manual or device) without the employee consent tick.
- Email-only alerts. No public sign-up. Port 4370 LAN-only, never internet.
- Deploy to the university server only when Haroon says the laptop
  build is perfect. `DEPLOY.md` is the server runbook.

## Tests

```
php artisan test
```
