# Uni Attendance — Deployment Runbook (University Server)

Local on-premise Laravel 13 app (FAST-NUCES, CFD Campus). Laptop prototype
uses SQLite; **the university server runs PostgreSQL 16** (decision locked —
see "Database" below). Follow the steps in order; do not skip the go-live
checks at the end.

## 1. Server prerequisites

- Ubuntu 22.04/24.04 LTS (or the university's standard server OS)
- PHP ^8.3 with extensions: `pdo_pgsql`, `pdo_sqlite`, `mbstring`, `xml`, `curl`, `zip`,
  `bcmath`, `intl`, `gd`, `redis` (production sessions/cache use phpredis - check: `php -m | grep -iE 'pgsql|redis'`)
- Request-body caps (security audit Q3, 2026-12-09): set these two values
  in the server `php.ini` before going live. The repo has no `php.ini`,
  so this runbook is the enforceable place:
  `post_max_size=8M` and `upload_max_filesize=2M`.
  File: `/etc/php/8.4/fpm/php.ini` (php-fpm; use the matching version
  path if the server runs a different PHP 8.3+ minor). After editing,
  restart php-fpm: `sudo systemctl restart php8.4-fpm`.
  Verify with `php -i | grep -E "post_max_size|upload_max_filesize"`.
  - `pdo_sqlite` is required even on the PostgreSQL server: `composer.json`
    requires `ext-pdo_sqlite` (the laptop prototype runs on SQLite, and
    the test suite uses it), so a server without it fails `composer install`.
  - MySQL is NOT a supported deployment target: half-day balances need
    `numeric(8,1)` columns (migration 180100 widens them on PostgreSQL
    only — a MySQL INTEGER column would truncate 0.5-day steps), and the
    punch dedup unique index treats NULL `device_serial` values as
    distinct on every driver, so the app normalises punch times and
    checks duplicates itself instead of relying on a MySQL functional
    index (which would also need MySQL 8.0.13+). Deploy on PostgreSQL 16
    (server) or SQLite (laptop prototype) only.
- Composer 2.x
- PostgreSQL 16 (server + client)
- Node.js >= 20.19 and npm — Vite 8 requires Node 20.19+ (or 22.12+);
  the `"engines"` field in `package.json` enforces it (`npm install`
  warns/refuses on an older Node — check with `node -v`). Needed
  **once per deploy** for `npm run build`
  (the frontend is compiled; `public/build` is gitignored and absent from
  a fresh clone, so a fresh checkout shows a friendly
  "CSS build missing - run npm run build" page (HTTP 503) until the build
  succeeds — this is expected, not a bug, and never a 500)
- Apache or Nginx + HTTPS certificate (university CA / Let's Encrypt)
- Git

## 2. Install (ordered — do not reorder)

```bash
git clone https://github.com/haroonhaider-code/uni-attendance.git
cd uni-attendance
composer install --no-dev --optimize-autoloader
cp .env.production.example .env        # NOT .env.example (dev template!)
# Edit .env: APP_URL, DB_PASSWORD, MAIL_* SMTP host/credentials,
# and ADMIN_PASSWORD (12+ characters, strong).
# NEVER run `composer run setup` on a server: it is the LAPTOP/dev
# bootstrap only (it copies the dev .env.example and runs db:seed).
# The setup script refuses to run when APP_ENV=production (in .env or
# in the environment), but do not rely on the guard — follow this
# runbook's steps instead.
php artisan key:generate
# Create the database + least-privilege user first:
#   sudo -u postgres psql -c "CREATE USER uni_attendance WITH PASSWORD '...';"
#   sudo -u postgres psql -c "CREATE DATABASE uni_attendance OWNER uni_attendance;"
# P0 fix: GRANT ALL PRIVILEGES ON DATABASE alone does NOT grant CREATE on
# schema public on PostgreSQL 16, so migrations failed with "permission
# denied for schema public". Making uni_attendance the database OWNER
# gives it CREATE on public. If the database already exists under a
# different owner, run this instead (as a superuser):
#   sudo -u postgres psql -c "GRANT USAGE, CREATE ON SCHEMA public TO uni_attendance;"
# Round 5 fix (Technical P1-4): pre-create the btree_gist extension as the
# postgres SUPERUSER before migrate --force. Migration 180700 runs
# `CREATE EXTENSION IF NOT EXISTS btree_gist`, which needs superuser (or
# the pg_extension grant) — a plain app user gets "permission denied to
# create extension" and `php artisan migrate` dies mid-run, after the
# earlier migrations already ran. Once pre-created, the statement in the
# migration is a harmless no-op:
#   sudo -u postgres psql -d uni_attendance -c "CREATE EXTENSION IF NOT EXISTS btree_gist;"
php artisan migrate --force
# If migrate FAILS on 2026_12_04_000002 (extend correction uniqueness to
# approved rows): duplicate pending/approved correction rows exist.
# The migration fails loudly on purpose — find them first:
#   SELECT employee_id, date, COUNT(*) FROM punch_correction_requests
#   WHERE status IN ('pending', 'approved') GROUP BY employee_id, date HAVING COUNT(*) > 1;
# Resolve them, then re-run migrate: reject the extra PENDING rows in the
# app; an APPROVED duplicate cannot be un-approved in the app — fix it
# with raw SQL (check first which row the approved punch came from):
#   UPDATE punch_correction_requests SET status = 'rejected' WHERE id = <duplicate id>;
# No row is changed by the migration itself.
php artisan db:seed        # creates haroon@uni.local (ADMIN_PASSWORD from .env)
# The seeder FAILS LOUDLY (exits non-zero) if ADMIN_PASSWORD is missing
# or shorter than 12 characters — a silent no-admin install is impossible.
# Fix .env and re-run db:seed.
# Master Report 7 (Technical P1-5): the old line here claimed "the role
# sync in the seeder runs first, so re-running is safe" — FALSE. The
# seeder's early-return branch (an admin login already exists) skipped
# the role sync entirely, so a re-run NEVER re-linked a login whose
# users.employee_id was NULL — Haroon's own login was exactly that
# case, and the owner-delete test 403'd because of it. Fixed in
# DatabaseSeeder: the early-return branch now repairs ONLY a NULL link
# for haroon@uni.local → employee 7044 (never overwrites an existing
# link). Re-running db:seed is safe — it creates nothing and overwrites
# nothing except that one NULL-link repair.
# WARNING (migrate:fresh): NEVER run `php artisan migrate:fresh` on a
# database that holds real data — it drops every table. Use plain
# `php artisan migrate` for updates; migrate:fresh is only for a clean,
# empty database (see the fresh-install check below).
# Seed BEFORE config:cache: the seeder reads the password via
# config('app.admin_password'); after config:cache, env() is null outside
# config files, so seeding later would silently create no login user.
npm install
npm run build              # creates public/build (gitignored — rebuild on every deploy)
# DO NOT run `php artisan storage:link` on the server (M-12 fix, review
# 2026-12-07, hardened Q8, security audit 2026-12-08): profile photos
# ab private disk (storage/app/private/profile-photos/) par hain aur
# config/filesystems.php mein `links` khaali hai (`'links' => []`),
# is liye storage:link kuch banata hi nahi. Phir bhi kabhi mat chalao: agar
# koi purana public/storage symlink maujood ho to use hatao.
# If the link already exists, REMOVE it: `rm public/storage`. The app
# serves photos through the authenticated route instead, so nothing
# else is needed. Verify at deploy (see section 6): `ls public/storage`
# must fail with "No such file or directory".
php artisan config:cache
php artisan route:cache
php artisan view:cache
sudo chown -R www-data:www-data storage bootstrap/cache
sudo chmod -R 775 storage bootstrap/cache
```

Verify the fresh-install path on a clean database before go-live:
`php artisan migrate:fresh --seed` on an empty PostgreSQL database must
finish green (the 160000 migration is idempotent — it only drops the old
3-column index if it actually exists).

Team 3 review 2026-12-15: this was actually run on PostgreSQL 16 and
FAILED at first — migrations 180400 and 2026_12_04_000010 tried to
DROP INDEX a unique that PostgreSQL holds as a CONSTRAINT (SQLSTATE
2BP01), so a fresh server install could never finish. Both now drop
the constraint first (SQLite path untouched), a full 94-migration
rollback + re-migrate cycle passes on PostgreSQL, and the encrypted
pg_dump backup + restore round-trip is proven. One new loud failure
to expect on an existing database: migration 2026_12_15_000002
(case-insensitive unique on employee_id/email) refuses to run while
case-duplicate rows exist (e.g. E00001 and e00001) and lists them —
resolve the duplicates with HR, then re-run `php artisan migrate`.
Nothing is deleted by the migration itself.

> Demo identity: the seeder creates employee `7044 / Haroon Haider` and
> `haroon@uni.local`. On the production server, replace/remove this demo
> identity BEFORE staff data is entered:
> 1. Log in as `haroon@uni.local` and create the real admin: create the
>    real employee record (Employees page) and the real admin login
>    (`php artisan app:make-admin <real-email>` — sets the login role and
>    links it; see the command's help).
> 2. Log in as the real admin and confirm the admin gates pass.
> 3. Deactivate the demo employee 7044 (Employees page — deactivate, do
>    not delete: deletion is blocked once punches/leaves exist, and a
>    deactivated record keeps its history).
> 4. Delete the `haroon@uni.local` login (Users page) once the real admin
>    works. Do not leave the demo login active on a production server.

## 2b. Staging (security audit Q11, 2026-12-08)

Deploy path is laptop dev → staging → production. The laptop is
dev only (SQLite, `APP_ENV=local`) - it is NOT the staging step,
because it does not run PostgreSQL, Redis, or HTTPS the way the
server does. Staging is a server-like install that proves a release
before it touches production data:

1. Copy `.env.staging.example` to `.env` on the staging host (never
   `.env.example` and never `.env.production.example` - staging has
   its own database `uni_attendance_staging` and its own URL).
2. Follow §2 above with the staging values, then run the §6 go-live
   checks on staging (migrations, login, one backup + one restore
   test). Only a release that passes staging goes to production.
3. Staging uses the same Redis cache/session settings as production
   (`CACHE_STORE=redis`, `SESSION_DRIVER=redis`).

## 2c. Cache + sessions on the server (security audit Q10, 2026-12-08)

- Server: Redis must be installed and running (`sudo apt install
  redis-server`, `sudo systemctl enable --now redis-server`), and
  the server `.env` keeps `CACHE_STORE=redis` +
  `SESSION_DRIVER=redis` (`.env.production.example`). Cache and
  session traffic then never hits PostgreSQL, so it cannot contend
  with attendance queries.
- If Redis is unavailable on the server, fall back to the database
  store on a SEPARATE connection: set `CACHE_STORE=database` and
  `DB_CACHE_CONNECTION=pgsql_cache` in the server `.env`
  (`config/database.php` defines `pgsql_cache` - same server and
  database, separate connection). Do NOT run the database cache on
  the default connection: cache churn would contend with
  attendance reads on the same connection.
- Laptop: leave as-is (`CACHE_STORE=database`,
  `SESSION_DRIVER=database` in `.env.example`) - database cache is
  fine at laptop scale.
- Settings caching inside the app: `EmailSettings` and
  `AutoCheckoutSetting` are cached per request only;
  `DeviceSettings::all()` and `RolePermission::effectiveValues()`
  are cached for 1 hour and cleared on save (`forgetCache()`).
  Per-user gate results are never cached across requests.

## 3. Web server

Document root **must be `public/`**, never the project root.

**Apache** (`/etc/apache2/sites-available/attendance.conf`):

```apache
# P1: HTTP must redirect to HTTPS — the old example had only the 443
# vhost, so plain-http requests were never upgraded (and the go-live
# check "HTTPS works; HTTP redirects to HTTPS" could not pass).
<VirtualHost *:80>
    ServerName attendance.cfd.nu.edu.pk
    Redirect permanent / https://attendance.cfd.nu.edu.pk/
    ErrorLog ${APACHE_LOG_DIR}/attendance-error.log
    CustomLog ${APACHE_LOG_DIR}/attendance-access.log combined
</VirtualHost>

<VirtualHost *:443>
    ServerName attendance.cfd.nu.edu.pk
    DocumentRoot /var/www/uni-attendance/public
    <Directory /var/www/uni-attendance/public>
        AllowOverride All
        Require all granted
    </Directory>
    # Dotfiles block hain — .env, .git waghera kabhi serve na hon.
    # public/.htaccess mein path wala rule bhi hai (.git/config jaisi paths ke liye).
    <FilesMatch "^\.">
        Require all denied
    </FilesMatch>
    SSLEngine on
    SSLCertificateFile /etc/ssl/certs/attendance.crt
    SSLCertificateKeyFile /etc/ssl/private/attendance.key
    ErrorLog ${APACHE_LOG_DIR}/attendance-error.log
    CustomLog ${APACHE_LOG_DIR}/attendance-access.log combined
</VirtualHost>
```

**Nginx** (`/etc/nginx/sites-available/attendance`):

```nginx
# HTTP must redirect to HTTPS.
server {
    listen 80;
    server_name attendance.cfd.nu.edu.pk;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl;
    server_name attendance.cfd.nu.edu.pk;
    root /var/www/uni-attendance/public;
    index index.php;

    ssl_certificate /etc/ssl/certs/attendance.crt;
    ssl_certificate_key /etc/ssl/private/attendance.key;

    # Dotfiles block hain — .env, .git waghera kabhi serve na hon.
    # .well-known pehle aata hai, Let's Encrypt ke challenge ke liye.
    # Regex locations file order mein match hoti hain, pehli match jeetti hai.
    location ~ /\.well-known/ {
        allow all;
    }
    location ~ /\. {
        deny all;
    }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }
}
```

Dotfile block teen jagah hai (defence in depth): project root ki
`.htaccess`, `public/.htaccess`, aur upar wala Nginx block (Apache
vhost mein `FilesMatch` bhi hai). Kisi ek ke miss hone par bhi `.env`
ya `.git/` public na khule.

HTTPS is required: `SESSION_SECURE_COOKIE=true` and `SESSION_ENCRYPT=true`
in the production template only work over HTTPS. If HTTPS is genuinely
impossible on the LAN, document the accepted risk, restrict the app to a
trusted VLAN, and shorten `SESSION_LIFETIME` with `SESSION_EXPIRE_ON_CLOSE=true`.

## 4. Backups (attendance data is the system of record)

**App backup command (preferred — works on laptop SQLite and on the
PostgreSQL server):**

```bash
php artisan backup:database
# Saves to storage/app/backups/backup-YYYY-MM-DD-HHMMSS-<microseconds>-<random>.sqlite (laptop)
# or backup-YYYY-MM-DD-HHMMSS-<microseconds>-<random>.sql (PostgreSQL server, via pg_dump).
# (Round 5 fix: the stamp used to be second-resolution, so two backups in
# the same second wrote the same filename and the second silently
# overwrote the first. The stamp now carries microseconds + a random
# suffix, so a collision is practically impossible.)
# Retention (app command ONLY — see the 30-day note under the manual
# pg_dump alternative below; the two mechanisms keep different numbers):
# keeps the last 7 nightly backups; pre-restore safety
# files (pre-restore-*.sql and database.sqlite.pre-restore-*) are
# counted separately and only the last 3 of each are kept, so a
# restore-heavy week can never evict genuine backups.
# PostgreSQL password is passed only via the PGPASSWORD environment
# variable for the pg_dump child process — never on the command line,
# never hard-coded, never logged.
```

**Nightly schedule:** `routes/console.php` schedules
`backup:database` daily at 02:00. The Laravel scheduler only runs when
the server cron below is installed:

```cron
* * * * * cd /var/www/uni-attendance && php artisan schedule:run >> /var/log/uni-attendance-schedule.log 2>&1
```
(Round 5 P1 #13: scheduler output goes to a LOG FILE, never
`/dev/null` — a 02:00 backup failure used to vanish silently. Check
the log after the first nightly run; rotate it with logrotate.)

**Restore (preferred — `php artisan backup:restore`, Panel Round 3):**

```bash
# List available backups, then restore one by name:
php artisan backup:restore
php artisan backup:restore backup-2026-12-03-020000.sql
# SQLite (laptop): the command verifies the backup file first
# (PRAGMA integrity_check + the app's tables must be present), makes a
# pre-restore safety copy of the live database
# (storage/app/backups/database.sqlite.pre-restore-<stamp>), deletes the
# stale -wal/-shm files, then replaces the file. PostgreSQL (server):
# --force is required (restore overwrites the live database):
php artisan backup:restore backup-2026-12-03-020000.sql --force
# After ANY restore: restart the app AND the queue worker, then migrate:
#   php-fpm: sudo systemctl restart php8.4-fpm   (or: sudo systemctl restart apache2)
#   laptop: stop `php artisan serve` and start it again (a single process only — see below)
#   worker: php artisan queue:restart   (a running worker holds the OLD database file open)
# ...then migrate and confirm the dashboard loads with the restored counts:
php artisan migrate --force
```

**Restore-test procedure (do this once before go-live, then quarterly):
a backup is only a backup when the restore has been tested.**

```bash
# SQLite (laptop): restore onto a COPY, never onto the live file:
cp database/database.sqlite /tmp/database-live-copy.sqlite
cp storage/app/backups/backup-YYYY-MM-DD-HHMMSS.sqlite /tmp/restore-test.sqlite
php -r "require 'vendor/autoload.php'; \$p = new PDO('sqlite:/tmp/restore-test.sqlite'); echo \$p->query('PRAGMA integrity_check')->fetchColumn(), PHP_EOL;"
# Then point a test copy of the app at it (DB_DATABASE=/tmp/restore-test.sqlite),
# run `php artisan migrate --force` and confirm the dashboard counts match
# the backup date. Or simply run `php artisan backup:restore <file>` —
# it verifies the file and keeps a pre-restore safety copy automatically.
# PostgreSQL (server): restore into a THROWAWAY database, never the live one:
createdb uni_attendance_restore_test
psql --single-transaction -U uni_attendance uni_attendance_restore_test -v ON_ERROR_STOP=1 < storage/app/backups/backup-YYYY-MM-DD-HHMMSS.sql
# then run `php artisan migrate --force` against the test DB and confirm
# the counts. Drop the test DB afterwards.
# Manual restore (only if the artisan command is unavailable).
# NEVER restore blind: verify the backup and keep a safety copy of
# the live database FIRST — a bare `cp` / `psql` over live data with
# no check and no safety copy can destroy data with no way back.
# SQLite (laptop): stop the app, verify + safety-copy, then replace:
cp database/database.sqlite database/database.sqlite.pre-restore-$(date +%Y%m%d-%H%M%S)
php -r "$p = new PDO('sqlite:storage/app/backups/backup-YYYY-MM-DD-HHMMSS.sqlite'); echo $p->query('PRAGMA integrity_check')->fetchColumn(), PHP_EOL;"
# (only if the line above prints `ok` AND the safety copy above exists:)
cp storage/app/backups/backup-YYYY-MM-DD-HHMMSS.sqlite database/database.sqlite
rm -f database/database.sqlite-wal database/database.sqlite-shm
# ...then RESTART the app and the queue worker (see "After ANY restore" above),
# run `php artisan migrate --force`, and confirm the dashboard counts.
# PostgreSQL (server): safety-backup the live DB first, then restore
# in ONE transaction so a halfway failure rolls everything back:
pg_dump --clean --if-exists --no-owner --no-privileges -U uni_attendance uni_attendance -f storage/app/backups/pre-restore-$(date +%Y%m%d-%H%M%S).sql
psql --single-transaction -U uni_attendance uni_attendance -v ON_ERROR_STOP=1 -f storage/app/backups/backup-YYYY-MM-DD-HHMMSS.sql
# --clean --if-exists (Round 5 P0 #5): the dump drops existing tables
# first, so it restores onto a populated live database instead of
# failing on the first CREATE TABLE ("relation already exists").
# then run `php artisan migrate --force` against the restored DB and
# confirm the dashboard loads with the restored counts.
```

**Off-server copy:** copy `storage/app/backups/` off the server after
every backup (e.g. `rsync` to the university backup host) — a backup
that lives only on the same disk as the database is not a backup.
Also back up `.env` (server copy only, encrypted/off-server) — losing it
means losing `APP_KEY` (sessions/cookies) and the SMTP credentials.
**Round 6 (updated Master Report 8 P1-16):** the database backup file
does NOT contain the profile photos or the planned settings — but when
`BACKUP_SECONDARY_PATH` is set, `backup:database` now copies them to
the secondary location automatically, next to the database backup:
- `storage/app/private/profile-photos/` → `<secondary>/profile-photos/` (every uploaded profile photo)
- `storage/app/email-settings.json` → `<secondary>/email-settings.json` (planned SMTP settings)
- `storage/app/device-settings.json` → `<secondary>/device-settings.json` (device settings)
When `BACKUP_SECONDARY_PATH` is unset, copy these three paths off-server
by hand (e.g. `rsync`), or a restore onto a fresh disk loses them.
RestoreDatabase lists the same three paths — restore them from the
secondary copy alongside the database file.

**Off-site copy (automatic, 2026-12-03 fix):** when `BACKUP_SECONDARY_PATH`
is set in `.env` (e.g. a mounted backup share), `backup:database` also
copies the finished backup there and logs the copy. No cloud service is
involved — the path is whatever the university provides. Leave it unset
for local-only backups. A failed copy is warned about, but it never
fails the local backup.

**Secondary retention (Master Report 10, 2026-12-04):** the secondary
location is pruned with the SAME retention as the local one — last 7
nightly backups, last 3 pre-restore safety files of each kind. The
profile photos (`<secondary>/profile-photos/`) and the two settings
JSONs are the *current* set, not versions, so they are never pruned.
`backup:restore` copies those three paths back from the secondary
location when `BACKUP_SECONDARY_PATH` is set, and its success message
lists what was / was not restored — when it is unset, restore the
three paths by hand from your own off-server copy.

**Backup encryption at rest (2026-12-05):** when
`BACKUP_ENCRYPTION_KEY` is set in the server `.env`,
`backup:database` encrypts the finished backup file (AES-256-CBC)
and stores it as `backup-<stamp>.sqlite.enc` / `.sql.enc` — the
secondary copy gets the encrypted file too, and `backup:restore`
detects + decrypts it automatically (same command, same filename).
Old plaintext backups keep restoring unchanged, and the
pre-restore safety `pg_dump` is encrypted the same way.

> ⚠ Server par verify nahi hua — key setup, encrypted backup and
> encrypted restore have NOT been run live on the server yet (or on
> the laptop). Automated tests prove the round-trip (backup ->
> restore, encrypted, 2026-12-06 — BackupRestoreRoundTripTest), but
> a live laptop/server run is still pending. Do the steps below on
> the laptop first, then on the server at deploy time.

```bash
# 1. Generate a key (run once; the output is the key — handle it like a password):
php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"
# 2. Put it in .env (server .env, and laptop .env) — NEVER in git, never in chat:
#    BACKUP_ENCRYPTION_KEY=base64:<output of the command above>
# 3. Take an encrypted backup and confirm the .enc file appears:
php artisan backup:database
ls -l storage/app/backups/ | grep '\.enc'
# 4. Restore-test it on a COPY (see the restore-test procedure above):
#    php artisan backup:restore backup-<stamp>.sqlite.enc   (laptop)
#    php artisan backup:restore backup-<stamp>.sql.enc --force   (server, PostgreSQL)
# 5. Confirm the restore worked (dashboard counts match), then delete the test copy.
```

Rules (2026-12-06, D1 — policy badli hai): jab key unset ho to
backup REFUSE hota hai — koi file nahi likhi jati, run FAIL hota
hai aur audit mein `backup.failed` aata hai. Pehle key ke baghair
plaintext backup likh kar warn karta tha; ab khamosh plaintext
backup kabhi nahi banta. LOSING the key means encrypted backups
can NEVER be restored: keep the key with the off-server `.env`
copy (same place the `APP_KEY` backup lives — see "Off-server
copy" above). Rotating the key does NOT re-encrypt old backups —
old `.enc` files still need the OLD key, so keep every retired
key labelled with its dates. The SQLite pre-restore safety copy
(`database.sqlite.pre-restore-*`) IS encrypted (AES-256-CBC, same
key) whenever the WAL checkpoint ran — sirf jab checkpoint na
chale to woh plaintext rehta hai (uske -wal/-shm sidecars ke
saath), taake un-checkpointed data na khoye.

**APP_KEY rotation (APP_PREVIOUS_KEYS — D5):** `APP_KEY` woh key
hai jis se date_of_birth aur leave reason encrypt hote hain
(LegacyEncrypted, neeche dekho). Rotate karne ka tareeqa:
1. Nayi key banao: `php artisan key:generate --show` (output ko
   password ki tarah sambhalo).
2. `.env` mein PURANI key ko `APP_PREVIOUS_KEYS` mein daalo
   (comma-separated, agar kayi purani hon) aur NAYI key ko
   `APP_KEY` mein — dono ek saath, ek deploy mein:
   `APP_KEY=base64:<nayi>` + `APP_PREVIOUS_KEYS=base64:<purani>`.
   Laravel purani keys se decrypt karta rehta hai (config/app.php
   `previous_keys`), is liye purane encrypted rows turant kaam
   karte rehte hain.
3. Deploy ke baad purane rows ko nayi key par dobara save karo
   (koi bhi encrypted row kholo + save karo — SET hamesha nayi
   key se encrypt karta hai). Jab saari rows nayi key par hon, to
   `APP_PREVIOUS_KEYS` se purani key hata do.
4. Agar rotation ke baad koi row decrypt na ho to
   `LegacyEncrypted` Log::error likhta hai (model + column ke
   saath) — log check karo, key wapas lagao, dobara try karo.
   `BACKUP_ENCRYPTION_KEY` ki rotation alag hai (upar dekho) —
   uske liye `APP_PREVIOUS_KEYS` kaam nahi karta.

**What is encrypted at rest (D6 — scope):** date_of_birth aur
leave reason — `LegacyEncrypted` cast, AES-256 via `APP_KEY`
(new saves hamesha encrypted; 2026-12-05 se pehle ki plaintext
rows read par as-is milti hain aur agle save par encrypt ho
jati hain). Backup files — `BACKUP_ENCRYPTION_KEY` (upar dekho).
Sessions — `SESSION_ENCRYPT=true`. Baaki sab BY DESIGN plaintext
hai: names, emails, photos, punch times, leave balances, audit
`old/new_values` (audit mein leave reason / decision_note ki
values MASK hoti hain — health data kabhi plaintext audit mein
nahi jata).

**Restore from the UI (2026-12-03 fix, Round 5 update, 2026-12-06
D3 change):** the Backups page now has a Restore button per backup
(Admin ONLY — IT nahi; confirmation dialog + password confirm).
Restore ki darkhwast maker-checker queue mein jati hai — kuch
restore nahi hota jab tak DOOSRA admin approve na kare. Approval
ke baad restore queue worker par chalta hai (Round 5 fix: a restore
no longer runs synchronously inside the web request — it runs on
the queue worker like the backup run does). Check the audit log
for completion (`backup.restored` / `backup.restore_failed`), then
RESTART the app and the queue worker (see "After ANY restore"
above) before using it — open sessions still point at the old
database file until the restart. If nothing appears in the audit
log within a few minutes, the queue worker is not running. A
restore the operator cancels at the confirmation prompt is
audit-logged as `backup.restore_cancelled` — never as a success.

**Queue worker (Panel P0 fix, 2026-12-03):** `QUEUE_CONNECTION=database`
in `.env`, so queued jobs land in the `jobs` table — but until now no
worker was ever configured, so those jobs would never run. Two layers:
1. The scheduler (`routes/console.php`) runs `queue:work
--stop-when-empty --tries=3 --max-time=55 --timeout=660` every minute,
so the queue is drained at least once a minute whenever the server cron
runs (`schedule:run` - see the nightly-schedule cron above). The
`--timeout=660` matters: the worker default is 60 seconds, but a queued
backup/restore allows pg_dump/psql 600 seconds, so without it the worker
killed a healthy long backup/restore at 60 seconds and retried it. The
queue `retry_after` (720 seconds in `config/queue.php`) stays above that
timeout so a second worker cannot pick up the same job while it runs.
2. For prompt processing, ALSO run a long-running worker under
supervisor (preferred on the server) or systemd:

```ini
# /etc/supervisor/conf.d/uni-attendance-worker.conf
[program:uni-attendance-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/uni-attendance/artisan queue:work --sleep=3 --tries=3 --max-time=3600 --timeout=660
autostart=true
autorestart=true
user=www-data
numprocs=1
redirect_stderr=true
stdout_logfile=/var/log/uni-attendance-worker.log
```

```bash
sudo supervisorctl reread && sudo supervisorctl update
sudo supervisorctl start uni-attendance-worker
# Check it is running: sudo supervisorctl status uni-attendance-worker
# Check the queue is empty: php artisan queue:monitor  (or: SELECT count(*) FROM jobs;)
# Round 5 fix: run EXACTLY ONE long-running worker (numprocs=1 above).
# Two workers can both pick up the same scheduled queue:work run and the
# same queued backup/restore job — the backup overlap lock would refuse
# the second, but a second ingest job would double-process punches.
# Failed jobs: check weekly — `php artisan queue:failed`. A failed job
# sits there silently otherwise (a failed ingest or backup retry never
# announces itself). Retry with `php artisan queue:retry all` after
# fixing the cause, and add the failed count to the same weekly check as
# the 02:00 backup log.
```

**Laptop prototype (SQLite) — performance notes (Round 5, Technical
P1-2):** the ~58s dashboard spike on the laptop was SQLite contention,
not a slow query. `busy_timeout` is 5 seconds PER STATEMENT, not per
page — one page load issues ~30 sequential statements, and sessions +
cache also live on the SAME SQLite file by default, so every session /
cache write contends with attendance reads. On the laptop: run a SINGLE
`php artisan serve` process (a second serve process doubles the
contention and the CSS/JS lines queue behind the page request), keep
`lockForUpdate()` in mind as a no-op on SQLite (the in-transaction
re-checks are the real protection there; the row locks only bite on
PostgreSQL), and re-measure after the Round 5 dashboard fixes
(index-usable date ranges, on-leave ids queried once). On the university
server (PostgreSQL) this class of problem disappears.

**Notifications (Panel P1 fix, 2026-12-03):** leave approve/reject/cancel
decisions now send an IN-APP (database) notification to the leave
owner — visible in the nav bell (unread count) and on the
Notifications page. No email/SMTP is involved: `MAIL_MAILER=log`
still applies, and no mail is sent. Requires the `notifications`
table (migration `2026_12_03_200200` — run `php artisan migrate --force`).

**Year-end leave rollover (Panel P1 fix, 2026-12-03):** the documented
rule is — unused casual lapses, unused sick lapses, unused earned
carries forward up to 5 days, no encashment. Run once in January,
after the last December decision:

```bash
php artisan leave:year-rollover 2026 2027
```

Re-running is safe (the carry is only added once). Mid-year joiners get
a pro-rata entitlement for the joining year (set Joining Date on the
employee record) — see `LeaveBalance::proRatedEntitlement()`.
(Round 5 fix: a non-standard year pair needs `--force`
— `leave:year-rollover 2026 2029 --force` — so a typo cannot open the
wrong year's rows. `--run-by=<name>` names the operator in the audit log;
it defaults to the OS user running the command, never null.)

**Direct pg_dump (alternative, if the artisan command is unavailable):**

```bash
# Nightly pg_dump (cron, e.g. 02:00) — keep 30 days, copy off-server:
# NOTE (Item 23 — retention, reconciled): this 30-day rule applies ONLY
# to this MANUAL direct-pg_dump alternative. The app's own backup
# command (`php artisan backup:database`, the preferred mechanism)
# keeps the last 7 nightly backups + the last 3 pre-restore safety
# files (see §4 above) — two different mechanisms, two different
# numbers. Do not mix them up.
0 2 * * * pg_dump -U uni_attendance uni_attendance | gzip > /backup/uni_attendance-$(date +\%F).sql.gz
# Retention (manual alternative only): delete dumps older than 30 days.
# TESTED RESTORE (do this once before go-live, then quarterly):
#   createdb uni_attendance_restore && gunzip -c <dump>.gz | psql -U uni_attendance uni_attendance_restore
#   then run `php artisan migrate --force` against the restored DB and
#   confirm the dashboard loads with the restored counts.
```

**Log rotation:** the app logs through the `daily` channel
(`LOG_CHANNEL=daily` in `.env`, see §6 go-live checks) — Laravel
keeps 14 days of `storage/logs/laravel-YYYY-MM-DD.log` files and
deletes older ones automatically. Never set `LOG_CHANNEL=single`:
a single log file grows forever on a server. (`config/logging.php`
ships the stock `daily` channel; `LOG_CHANNEL=daily` in `.env` selects it.)

**logrotate (system logs the app does NOT rotate itself):** the scheduler
cron writes to `/var/log/uni-attendance-schedule.log`, each scheduled
command appends to its own `storage/logs/schedule-*.log` file (the queue
worker writes every minute), and the web server writes its access/error
logs. Laravel never rotates any of those, so without logrotate they grow
forever. Add `/etc/logrotate.d/uni-attendance`:

```
/var/log/uni-attendance-schedule.log /var/log/uni-attendance-worker.log /var/log/apache2/attendance-*.log /var/log/nginx/attendance-*.log /var/www/uni-attendance/storage/logs/schedule-*.log {
    weekly
    rotate 8
    compress
    missingok
    notifempty
    copytruncate
}
```

Then check it once with `sudo logrotate -d /etc/logrotate.d/uni-attendance`.

## 4b. Scheduler — every scheduled command (Master Report 8 P1-17)

All eleven scheduled entries live in `routes/console.php` and run only
when the server cron below is installed (see §4):

```cron
* * * * * cd /var/www/uni-attendance && php artisan schedule:run >> /var/log/uni-attendance-schedule.log 2>&1
```

| Command | Frequency | Log file | What it does |
|---|---|---|---|
| `queue:work --stop-when-empty --tries=3 --max-time=55 --timeout=660` | every minute | `storage/logs/schedule-queue.log` | Drains queued jobs (backup/restore runs and device ingestion requests; alert emails and in-app notifications are sent synchronously, not queued). Bounded overlap lock (15 min). |
| `backup:database` | daily 02:00 | `storage/logs/schedule-backup.log` | Nightly database backup (keeps last 7; pre-restore safety files last 3 each). Copies profile photos + `email-settings.json` + `device-settings.json` to `BACKUP_SECONDARY_PATH` when set. |
| `devices:check-offline` | every 5 minutes | `storage/logs/schedule-device-offline.log` | Flags devices not seen for their threshold (last_seen_at only — never a ping) and alerts Admin + IT once per offline episode; logs recovery. |
| `attendance:auto-checkout` | every 15 minutes | `storage/logs/schedule-auto-checkout.log` | Checks out employees who checked in but never checked out, at shift end (+ grace). Does NOTHING while the global switch is OFF (default) or the shift never opted in. |
| `shift-changes:apply-due` | daily 00:05 | `storage/logs/schedule-shift-changes.log` | Applies approved, unapplied shift changes whose effective date is due. |
| `leave:year-rollover` | yearly, 1 January 02:30 | `storage/logs/schedule-rollover.log` | Closes the leave year (casual/sick lapse, earned carries max 5). Runs after the 02:00 backup. Re-running is safe. |
| `attendance:remind-missing-checkin` | every 15 minutes | `storage/logs/schedule-missed-checkin.log` | One missed check-in alert per employee per day, 1 hour after shift start. Leave, holiday, weekly off and before-joining never get one. |
| `overtime:sync-weekend-work` | daily 01:00 | `storage/logs/schedule-weekend-work.log` | Syncs the previous day's weekend-work overtime. Runs after auto check-out so the Out punch has landed. |
| `imports:cleanup-abandoned` | daily 03:00 | `storage/logs/schedule-imports-cleanup.log` | Deletes unconfirmed CSV import files older than a day and staged bulk photos older than 30 days. |
| `two-factor:purge-unconfirmed` | daily 03:15 | `storage/logs/schedule-two-factor-purge.log` | Clears two-factor secrets left unconfirmed for over 7 days. Confirmed enrolments are never touched. |
| `model:prune --model=App\Models\DeviceIngestionLog` | daily 03:30 | `storage/logs/schedule-ingestion-prune.log` | Prunes device ingestion receipts older than 90 days. Accepted punches are never pruned here. |

Go-live checks for the scheduler:
- [ ] The server cron above is installed (`crontab -l` shows it) — without it NOTHING scheduled runs, including the nightly backup.
- [ ] After the first night, each log file in `storage/logs/schedule-*.log` has a fresh entry and no FAILED line.
- [ ] `php artisan schedule:list` shows all eleven entries above (queue worker + ten commands).
- [ ] The queue worker is also running under supervisor (see §4) — the per-minute `queue:work` schedule is the safety net, not the only worker.
- [ ] Log rotation covers the schedule logs (see the logrotate block in §4, including `storage/logs/schedule-*.log`).

## 4c. Migration notes (Master Report 8 P2)

- **Duplicate migration timestamps are legal.** Several migrations share
  the stamp `2026_12_04_000010` (and `000003` / `000006` / `000007` /
  `000008` / `000009` repeat too). Laravel orders migrations by the
  full filename, so same-stamp files run in filename order — the
  timestamp is a sort key, not a unique id. Do not "fix" the stamps.
- **Partial unique indexes are a no-op on MySQL.** The pending+approved
  dedup indexes (corrections, overtime, shift changes) use PostgreSQL /
  SQLite partial indexes (`WHERE status IN (...)`) — MySQL has no
  partial indexes, so those migrations skip the index on MySQL and the
  app-level check is the only protection there. MySQL is NOT a
  supported target for this project (PostgreSQL on the server, SQLite
  on the laptop); the early return exists only so the migration does
  not crash on a stray MySQL connection.
- **Value CHECKs ARE enforced on SQLite now (migration
  2026_12_04_000011).** Migration 2026_12_04_000010_add_value_checks
  skipped SQLite (it cannot ADD a CHECK to an existing table) and
  left the laptop protected by app validation only. Migration
  000011 closes that gap with full table rebuilds of `devices`,
  `leave_encashments` and `overtime_approvals` on SQLite only
  (PostgreSQL/MySQL are a no-op there — 000010 already added the
  CHECKs): every column, FK, index and partial unique is carried
  over, plus the five CHECKs (verification_mode, offline threshold,
  encashment type/status, OT minutes). Existing rows are validated
  first — a violation fails the migration loudly, fix the rows and
  re-run. Do NOT edit 000010 to "fix" the skip: it already ran on
  the laptop and never re-runs.
- **`leave_encashments` unique bypass with NULL employee_id.** The
  unique index on `(employee_id, year, type)` does NOT stop two rows
  with `employee_id = NULL` (NULLs are distinct in a unique index on
  both PostgreSQL and SQLite). That is by design: a NULL employee_id
  means "payment marker of a deleted employee" (migration
  2026_12_04_000009, nullOnDelete) — the row survives deletion, and
  two such orphaned markers for the same year/type are possible but
  harmless (the report never shows orphaned rows; the employee is
  gone). Do not "fix" this by making the column NOT NULL — that would
  delete payment history with the employee.
- **Migration 2026_12_05_000001 (encrypt DOB + leave reason):**
  `employees.date_of_birth` becomes TEXT on PostgreSQL (DATE on the
  laptop SQLite is TEXT affinity already, so no schema change there)
  and the existing plaintext DOB + leave-reason values are encrypted
  in place with APP_KEY. ORDER: `git pull` FIRST, then `php artisan
  migrate --force` — the new model code reads legacy plaintext fine,
  but the OLD code crashes on encrypted payloads, so migrating before
  the pull breaks employee pages until the pull lands. Back up first
  (`php artisan backup:database`); a missing APP_KEY fails the
  migration loudly on purpose. Re-running is safe (already-encrypted
  rows are skipped). After this migration, APP_KEY must never change
  without re-encrypting: a rotated APP_KEY makes old DOB/reason
  values unreadable (same rule already applied to sessions).

## 4d. Time sync — NTP (server + devices)

> ⚠ Server par verify nahi hua — none of the steps below has been
> run on the university server or on the K40 Pro yet. Do them at
> deploy time and tick the checks off then.

Punch times, leave dates, audit timestamps and the auto-checkout
job all trust the SERVER clock, and the K40 Pro stamps punches with
ITS clock — if the two disagree, punches land on the wrong day or
the wrong shift. Both clocks must agree to the second, in
Asia/Karachi.

**Server (Ubuntu 24.04, systemd-timesyncd — the default):**

```bash
# 1. Set the timezone (the app already uses Asia/Karachi in config/app.php —
#    the OS clock must match it, or log timestamps and app timestamps disagree):
sudo timedatectl set-timezone Asia/Karachi
# 2. Enable NTP sync:
sudo timedatectl set-ntp true
# 3. Verify — all three lines must say yes/synchronised:
timedatectl status
#    Expected: "System clock synchronized: yes", "NTP service: active",
#    "Time zone: Asia/Karachi (PKT, +0500)".
# 4. If NTP stays "inactive" (no timesyncd), install chrony instead:
sudo apt update && sudo apt install -y chrony
sudo systemctl enable --now chrony
chronyc tracking        # "Leap status" must be Normal, "Stratum" 3 or lower
chronyc sources -v      # at least one source must show ^* (selected) or ^+ (combined)
```

Do NOT run timesyncd and chrony together — pick one (chrony if the
university NTP server needs an explicit entry in
`/etc/chrony/chrony.conf`: `server <university-ntp-ip> iburst`).
If the campus LAN has no internet NTP access, point chrony at the
university's internal NTP server — ask IT for its address (see §10:
the patch owner also owns this).

**K40 Pro device clock:** the device has no NTP client of its own in
the ADMS plan — its clock is set from the server when it next
contacts ADMS (or by hand in the device menu). After the server NTP
steps above pass, check the device clock against the server clock
(`date` on the server vs the time shown on the device screen) — if
they differ by more than a minute, re-sync the device before
go-live and re-check after every device reboot. A device whose clock
drifts will keep stamping wrong punch times with no error anywhere.

**Ongoing check (monthly, with the patch window in §10):**
`timedatectl status` (or `chronyc tracking`) + one device-clock
spot check. A clock that stops syncing fails silently — put it on
the same monthly checklist as the backup-restore test.

## 5. Upgrade procedure (every release)

```bash
cd /var/www/uni-attendance
# Round 5 P1 #13: BACKUP FIRST — always, before git pull / migrate.
# A bad migration with no backup has no way back.
php artisan backup:database
# P1: put the app in maintenance mode BEFORE migrating, so no user
# writes land halfway through a migration, and bring it back up after.
php artisan down
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
# Q8 (security audit 2026-12-08): the migrate above moves any existing
# profile photos from storage/app/public/profile-photos/ to the private
# disk (storage/app/private/profile-photos/) automatically - no manual
# file move needed. Verify after migrate: `ls storage/app/private/
# profile-photos/` lists the photos, and `ls public/storage` fails.
npm install && npm run build        # public/build is gitignored — rebuild every time
# Round 5 fix: a stale public/hot file (left by a dead `npm run dev`)
# makes every page 503 with a "Vite dev server is not running" message.
# A production deploy must never have one:
rm -f public/hot
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan up
# Restart php-fpm / Apache after the deploy, AND the queue worker — a
# running worker holds the OLD code and the OLD database file open:
#   sudo systemctl restart php8.4-fpm   (or: sudo systemctl restart apache2)
#   php artisan queue:restart
#   laptop: stop `php artisan serve` and start it again (single process only).
```

**Rollback (if the new release is broken):** the upgrade above starts with
`php artisan backup:database` — that backup is the rollback. Do NOT run
`migrate:rollback` blindly on a live database (a down-migration can drop
data). Instead:

```bash
cd /var/www/uni-attendance
git log --oneline -5                    # note the last GOOD commit
git checkout <last-good-commit>         # or: git revert <bad-commit>
composer install --no-dev --optimize-autoloader
npm install && npm run build
php artisan backup:restore <backup-taken-before-this-upgrade> --force
php artisan migrate --force             # re-applies migrations for the good commit
php artisan config:cache && php artisan route:cache && php artisan view:cache
# Restart php-fpm / Apache AND the queue worker (same as the upgrade above),
# then confirm the dashboard loads.
```

If only the code is broken (no bad migration ran), `git checkout` +
rebuild + cache-clear is enough — no restore needed.

## 5b. Deploy + rollback dry-run checklist

> ⚠ Server par verify nahi hua — this dry run has NOT been done on
> the university server yet. Do it once on the LAPTOP first (SQLite),
> then once on the server before the first real deploy, and tick each
> box only after its verify step passes.

A deploy is only "done" when the verify step after it passes. Do the
steps in order; stop at the first failure and roll back (see below)
instead of pushing on.

**Deploy dry run (laptop first, then server):**

```bash
# 0. Baseline — record what "good" looks like BEFORE touching anything:
php artisan backup:database            # verify: a new backup-<stamp> file exists
git log --oneline -3                   # note the current HEAD (the rollback target)
git status                             # verify: clean, nothing uncommitted
# 1. Maintenance mode on (server only — on the laptop, stop `php artisan serve` instead):
php artisan down
# 2. Pull + install:
git pull                               # verify: "Already up to date" or the expected new commits
composer install --no-dev --optimize-autoloader   # verify: exit 0, no "failed" lines
# 3. Migrate (pull FIRST, migrate SECOND — see §4c, migration 2026_12_05_000001):
php artisan migrate --force            # verify: "DONE" for every migration, exit 0
# 4. Frontend + caches:
npm install && npm run build           # verify: public/build exists, no build errors
rm -f public/hot                       # a stale hot file 503s every page — never skip
php artisan config:cache && php artisan route:cache && php artisan view:cache
# 5. Bring the app back up:
php artisan up                         # server: maintenance off
sudo systemctl restart php8.4-fpm      # or: sudo systemctl restart apache2
php artisan queue:restart              # laptop: restart `php artisan serve` (single process)
# 6. Verify (ALL must pass — any failure = roll back, do not "fix forward" live):
#    - [ ] Dashboard loads, styled (no 503 "CSS build missing" page)
#    - [ ] Login works (admin login) and the nav bell + counts render
#    - [ ] php artisan schedule:list shows all eleven entries (§4b)
#    - [ ] `crontab -l` on the server shows the scheduler cron (§4b) - without it NOTHING scheduled runs, including the nightly backup (M-15)
#    - [ ] The admin / IT dashboard "Scheduled jobs and queue" line shows a fresh last backup and a small waiting-jobs count (M-15)
#    - [ ] No public/storage symlink exists (`ls public/storage` fails) - profile photos are served only through the authenticated route (M-12)
#    - [ ] Session cookies are Secure on the server: APP_URL is https and SESSION_SECURE_COOKIE is not set to false (config/session.php defaults secure to true when APP_URL is https; the laptop stays HTTP so it stays false there) (M-16)
#    - [ ] php artisan backup:database succeeds (a fresh backup exists)
#    - [ ] Audit log shows the deploy-time entries (backup.completed)
```

**Rollback dry run (same session, right after the deploy dry run):**

```bash
# 1. Maintenance mode on (server) / stop serve (laptop):
php artisan down
# 2. Code back to the pre-deploy HEAD noted in step 0:
git checkout <pre-deploy-commit>       # or: git revert <bad-commit>
composer install --no-dev --optimize-autoloader
npm install && npm run build
rm -f public/hot
# 3. Data back to the pre-deploy backup (the backup from step 0):
php artisan backup:restore <backup-taken-in-step-0> --force
php artisan migrate --force            # re-applies the good commit's migrations
php artisan config:cache && php artisan route:cache && php artisan view:cache
# 4. Back up + verify (same checks as the deploy verify above):
php artisan up
sudo systemctl restart php8.4-fpm     # or: sudo systemctl restart apache2
php artisan queue:restart              # laptop: restart `php artisan serve`
# 5. Confirm the rollback: `git log --oneline -1` shows the pre-deploy
#    commit, and the dashboard counts match the pre-deploy backup.
```

If EITHER dry run fails on the laptop, do not attempt it on the server
— fix it on the laptop first. The server dry run is the same commands
with the server paths (`/var/www/uni-attendance`, PostgreSQL, `--force`
on restores).

## 6. Go-live checks (all must pass)

- [ ] `APP_DEBUG=false` and `APP_ENV=production` in the server `.env`
      (an error page must never show a stack trace to a LAN user)
- [ ] `LOG_CHANNEL=daily`, `LOG_LEVEL=warning` (never `single`/`debug`)
- [ ] `storage/logs/` is owner-only (reset links land in plaintext logs
      while `MAIL_MAILER=log` - see "Deferred: SMTP go-live" below)
- [ ] Email sending (SMTP) — **DEFERRED, not a must-pass item — Haroon's
      decision pending** (see "Deferred: SMTP go-live" below). The Email
      Settings page saves planned SMTP settings only (labelled "not yet
      active"); only the server `.env` `MAIL_*` values drive mail, and
      `MAIL_MAILER=log` is the correct state until Haroon picks a provider.
      Until then, password-reset emails cannot be sent — that is expected,
      not a failed check. Do not pick an SMTP provider in this runbook —
      the decision is Haroon's, and email verification stays off until then.
### Deferred: SMTP go-live (blocked — Haroon's decision pending)

- SMTP / email verification is not decided yet (no provider, no credentials).
- When Haroon decides: set `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`,
  `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION`,
  `MAIL_TIMEOUT=10` (security audit Q12 - a slow/unreachable SMTP
  host must not hang the request; the timeout is already in
  `.env.production.example` and `config/mail.php`) and
  `MAIL_FROM_ADDRESS=attendance.cfd@nu.edu.pk` in the server `.env`,
  then send a test "forgot password" email and confirm it arrives
  (log mailer writes reset links in plaintext into the log file, so
  `MAIL_MAILER` must no longer be `log` at that point).
- Logs are secret-bearing while the log mailer is in use (red-team R7,
  2026-12-09 - covered by this decision, not by a code fix: the laptop
  flow relies on log links until SMTP is chosen, so the log mailer
  stays). On the server: restrict read access to `storage/logs/`
  (owner-only - e.g. `chmod 750 storage/logs` and log files `640`, no
  group/other read), rotate and purge logs regularly (`LOG_CHANNEL=daily`
  keeps 14 days), never copy a log file off the server or into a backup
  that leaves the server, and never ship the log-mailer template to
  production. Anyone who can read the logs can reset any account while
  `MAIL_MAILER=log` is set.
- The Email Settings page's saved JSON (`storage/app/email-settings.json`)
  is planned-only and is NOT applied by the app — the `.env` values
  above are what actually send mail. Do not treat a saved planned
  setting as a configured mailer.

- [ ] `ADMIN_PASSWORD` is 12+ characters (the seeder enforces this)
- [ ] `APP_KEY` generated; `SESSION_ENCRYPT=true`, `SESSION_SECURE_COOKIE=true`
- [ ] HTTPS works; HTTP redirects to HTTPS
- [ ] `migrate:fresh --seed` proven on a clean database
- [ ] Nightly `php artisan backup:database` (02:00 via the scheduler
      cron) running and a restore tested once (`php artisan backup:restore`
      on a copy / test database — see §4 restore-test procedure)
- [ ] `npm run build` succeeded — pages render styled (public/build exists)

## 7. Devices - ADMS push (built) and TCP 4370

- ADMS ingestion IS built: the K40 Pro pushes punches to the server
  over HTTP(S) at `/iclock/cdata` (GET/POST, CSRF-exempt, device-auth
  in code). Secured devices must present serial + fixed IP + comm key;
  wrong key or unknown serial is refused. Enrol each device in the
  Devices page with its exact serial, fixed LAN IP and comm key, and
  set the same comm key + server address on the device itself.
- Legacy grace: a device row flagged `adms_legacy_insecure` may still
  push serial-only until it is secured. This is a known open risk -
  secure the real K40 (comm key + fixed IP), verify punches arrive,
  then clear the legacy flag. Do not go live with legacy grace on.
- **Firewall direction matters.** ADMS is device -> server HTTP(S), so
  the server only needs its web port (443, or 80 on the LAN) reachable
  FROM the device IPs / campus LAN segment. TCP 4370 is the device SDK
  port: the server connects OUT to the device on 4370 for SDK pull
  backfill. Do NOT open inbound 4370 on the server. Neither the web
  port nor 4370 must ever be reachable from the internet.

```bash
sudo ufw allow from 192.168.1.50 to any port 443 proto tcp    # K40 Pro #1 ADMS push - repeat per device
sudo ufw deny 4370/tcp                                         # server inbound SDK port: closed
sudo ufw status numbered                                       # verify rules match the real LAN segment
```

  Adjust IPs/ports to the real campus segment. Verify from outside
  the LAN that the attendance site and 4370 are closed, and from the
  device that ADMS pushes succeed, before going live.
- Offline behaviour: the K40 Pro stores punches on-device and re-pushes
  when the server is back (store-and-forward). Ingestion validates a
  +/-15 minute window, consent tick, known employee and duplicates;
  rejected pushes are logged with a reason in the ingestion log.
- Never log ADMS request payloads; accept only employee_id, punch
  time/type and device serial. Template/image fields are ignored.

## 8. Fonts

No external font CDN: Bunny Fonts links were removed from the layouts —
the app uses the system font stack and works fully offline on the LAN.

## 9. PostgreSQL decision

Production database is PostgreSQL 16 with a dedicated user
(`uni_attendance`, least privilege). SQLite (`database/database.sqlite`)
is the laptop-prototype database only and is forbidden for production:
no backup story, no concurrent-write safety, and the whole system would
be one copyable file.

### 9b. PgBouncer - connection pooling (Q9, security audit 2026-12-08)

Laravel opens one PostgreSQL connection per request and holds no pool
itself, so under PHP-FPM every request is a fresh connection. Put
PgBouncer in front of PostgreSQL on the server, transaction pooling
(`pool_mode = transaction`), listening on port 6432:

1. Install PgBouncer (`sudo apt install pgbouncer`) and point it at the
   local PostgreSQL (host 127.0.0.1, port 5432, database `uni_attendance`).
2. In the server `.env`, set `DB_PORT=6432` (host stays 127.0.0.1) so the
   app connects through PgBouncer, and keep `PGCONNECT_TIMEOUT=5` so a
   hung connect fails fast instead of hanging the request.
3. `config/database.php` already sets `PDO::ATTR_TIMEOUT => 5` on the
   pgsql connection; that is the connect timeout, not a query timeout,
   and not a pool.

Notes, not guesses: transaction pooling shares one server connection
across client transactions, so nothing in the app may rely on
session-level PostgreSQL state (no `SET` that must survive past one
transaction, no advisory locks, no `LISTEN`). The app uses none of
those today (row locks are inside transactions, which is exactly what
transaction pooling supports). If the pool ever fills up, the symptom
is slow logins/dashboard loads, not wrong data; raise
`default_pool_size` / `max_client_conn` in `pgbouncer.ini` before
raising anything in the app.

## 10. Patch ownership — OS + PHP security updates

> ⚠ Server par verify nahi hua — no patch owner is named yet, no
> patch window has ever run, and unattended-upgrades is NOT
> installed/confirmed on the server. Everything in this section is
> a proposal until Haroon names the owner.

- **Owner: TBD — Haroon to name a person.** One named person (not "IT
  in general") owns OS + PHP security patches on the university
  server: applying them, verifying the app still boots after them,
  and recording each run. Until a name is written here, the server
  is unpatched by default — that is the current state, not a plan.
- **Suggested schedule:**
  - `unattended-upgrades` ON for security patches only (Ubuntu):
    ```bash
    sudo apt install -y unattended-upgrades
    sudo dpkg-reconfigure -plow unattended-upgrades   # answer Yes
    # Verify it only takes security updates:
    grep -r "security" /etc/apt/apt.conf.d/50unattended-upgrades
    # Check what it did: /var/log/unattended-upgrades/unattended-upgrades.log
    ```
    Security patches apply automatically; everything else waits for
    the monthly window (an automatic non-security upgrade can pull a
    new PHP minor that the app has never run on).
  - **Monthly window (first Saturday of the month, 30 minutes):** the
    owner runs `sudo apt update && sudo apt upgrade`, then the §5b
    deploy-verify checks (dashboard loads, login works,
    `backup:database` succeeds) and the §4d NTP check
    (`timedatectl status` + one device-clock spot check). A failed
    check rolls back with the §5b rollback steps.
  - **PHP security releases:** when Ubuntu ships a PHP security
    update, apply it in the next monthly window at the latest — do
    not wait for the next quarter. After any PHP upgrade, re-run
    `php -m | grep -i pgsql` and the §5b verify checks before
    calling the window done.
- **What the owner does NOT do without Haroon:** major OS upgrades
  (22.04 → 24.04), PHP major/minor version changes, or any change
  that needs the app code to change. Those go through the §5b
  deploy dry run first.
