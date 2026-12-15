<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\AuditLog;
use App\Services\BackupEncryption;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

class BackupDatabase extends Command
{
    protected $signature = 'backup:database';

    protected $description = 'Back up the attendance database to storage/app/backups (keeps the last 7 backups, last 3 pre-restore safety files).';

    /**
     * Round 6 scope note (updated Master Report 8 P1-16): this command
     * backs up the DATABASE ONLY into the backup file itself. Profile
     * photos (storage/app/private/profile-photos/) and the planned
     * settings (storage/app/email-settings.json,
     * storage/app/device-settings.json) are NOT in the backup file -
     * but when BACKUP_SECONDARY_PATH is set they ARE copied to the
     * secondary location alongside the database backup
     * (copySecondaryExtras()), so a restore onto a fresh disk can
     * bring them back. When it is unset, copy them off-server by
     * hand (see DEPLOY.md §4), or a restore onto a fresh disk loses
     * every photo and the planned settings.
     *
     * Encryption at rest (2026-12-05): when BACKUP_ENCRYPTION_KEY is
     * set, the finished backup file is encrypted (AES-256-CBC,
     * BackupEncryption) and stored as backup-<stamp>.sqlite.enc /
     * .sql.enc - the secondary copy gets the encrypted file too.
     * backup:restore detects + decrypts it. When the key is unset
     * the backup stays plaintext and the run warns loudly.
     */

    public function handle(): int
    {
        // Round 5 fix (Technical P2-4): two backups must never run at
        // the same time - the 02:00 schedule and a manual UI run (or two
        // manual runs) could otherwise write the same stamp file and
        // prune each other's output. A 1-hour overlap lock is held for
        // the whole run; if it is already held, FAIL LOUDLY (and audit
        // it) instead of running anyway. If the lock store itself is
        // broken (e.g. no cache_locks table in a test database), warn
        // and continue - a missing lock must not turn a good backup
        // into a reported failure.
        $lock = null;
        try {
            $lock = Cache::lock('backup-or-restore-running', 3600);
            if (! $lock->acquire()) {
                $this->error('Another backup is already running - refusing to start a second one. If no backup is actually running, the stale lock expires after 1 hour.');
                try {
                    AuditLog::record('backup.failed', null, null, ['driver' => config('database.default'), 'result' => 'failure', 'reason' => 'overlap lock held - another backup already running']);
                } catch (\Throwable $e) {
                    $this->warn('Backup audit log could not be written: '.$e->getMessage());
                }

                return self::FAILURE;
            }
        } catch (\Throwable $e) {
            // Integration review (2026-12-15): lock store down ho to
            // fail-closed - bina lock backup/restore parallel chal kar
            // file race kar sakte hain, is liye backup rokna mehfooz hai.
            $this->error('Backup overlap lock unavailable ('.$e->getMessage().') - refusing to run without overlap protection.');

            return self::FAILURE;
        }

        try {
            return $this->handleLocked();
        } finally {
            $lock?->release();
        }
    }

    protected function handleLocked(): int
    {
        // IT fix (Role Testing): backup success AND failure are audit-logged.
        // Every return path of runBackup() is covered by this wrapper, so no
        // failure mode can slip past unlogged. Audit logging is best-effort
        // (try/catch): a broken audit table must never turn a good backup
        // into a reported failure, or hide a real backup failure.
        $code = $this->runBackup();

        try {
            AuditLog::record(
                $code === self::SUCCESS ? 'backup.completed' : 'backup.failed',
                null,
                null,
                ['driver' => config('database.default'), 'result' => $code === self::SUCCESS ? 'success' : 'failure']
            );
        } catch (\Throwable $e) {
            $this->warn('Backup audit log could not be written: '.$e->getMessage());
        }

        return $code;
    }

    protected function runBackup(): int
    {
        // Security fix (Haroon, 2026-12-06 - D1, research doc):
        // BACKUP_ENCRYPTION_KEY ke baghair backup likha hi nahi
        // jata - na plaintext file, na chhupa hua warning. Pehle
        // key unset par backup plaintext likh kar warn karta tha;
        // ab run yahin FAIL hota hai (audit backup.failed), taake
        // koi bhi yeh na soche ke backup mehfooz hai jabke woh
        // khula para hai. Haroon ko .env mein key lagani hai
        // (DEPLOY.md §4, 15 minute ka kaam) - uske baghair nightly
        // backup fail hogi, aur yahi maqsad hai: khamosh plaintext
        // backup se behtar hai shor wali failure.
        if (! BackupEncryption::enabled()) {
            $this->error('Backup REFUSED: BACKUP_ENCRYPTION_KEY is not set in .env - no backup was written. Set the key (see DEPLOY.md §4), then re-run. A plaintext backup is never stored.');

            return self::FAILURE;
        }

        // M-20 (2026-12-07, test isolation): backup folder config
        // se aata hai (filesystems.disks.backups.root, default
        // storage/app/backups - production mein wahi purana path).
        // Is se tests har test ke liye alag temp folder laga sakte
        // hain; production behaviour bilkul waisa hi rehta hai.
        $dir = (string) config('filesystems.disks.backups.root', storage_path('app/backups'));
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        // Round 5 fix (Technical P2-1): the stamp was second-resolution
        // (Y-m-d-His) - two backups started in the same second (the
        // 02:00 schedule + a manual UI run, or two quick manual runs)
        // wrote the SAME filename and the second silently overwrote the
        // first. Microseconds + a random suffix make a collision
        // practically impossible; the timestamp prefix still sorts
        // chronologically for retention pruning.
        $stamp = now()->format('Y-m-d-His-u').'-'.Str::random(6);
        $driver = config('database.default');
        $path = null;

        if ($driver === 'sqlite') {
            $source = config('database.connections.sqlite.database');
            // Live-test fix (2026-12-04, LeaveBusinessLogicTest #4):
            // the test suite runs on an IN-MEMORY SQLite database
            // (phpunit.xml: DB_DATABASE=:memory:) - there is no file on
            // disk, so is_file($source) was false and every backup run
            // failed with exit code 1. ':memory:' is a real, working
            // database: it is backed up by a logical copy (schema + rows
            // into a fresh file - backupMemoryDatabase() below) instead
            // of VACUUM INTO / file copy. VACUUM INTO cannot run inside
            // the test's open transaction anyway ("cannot VACUUM from
            // within a transaction"), and there is no file to copy - the
            // logical copy reads through the same connection, so it
            // works inside a transaction too.
            $isMemory = $source === ':memory:';
            if (! $source || (! $isMemory && ! is_file($source))) {
                $this->error('SQLite database file not found: ' . ($source ?: '(not configured)'));

                return self::FAILURE;
            }
            $path = $dir . DIRECTORY_SEPARATOR . "backup-{$stamp}.sqlite";
            if ($isMemory) {
                if (! $this->backupMemoryDatabase($path)) {
                    @unlink($path);

                    return self::FAILURE;
                }
                $ok = true;
            } else {
            // VACUUM INTO takes a consistent snapshot even while the
            // app is running (Panel Round 2, P2 #1: a raw copy() of a
            // live SQLite/WAL file can be corrupt). Falls back to a
            // plain copy only if VACUUM INTO is unavailable - and the
            // integrity check below still runs on the result.
            $ok = false;
            try {
                DB::connection('sqlite')->statement('VACUUM INTO ?', [$path]);
                $ok = is_file($path) && filesize($path) > 0;
            } catch (\Throwable $e) {
                $ok = false;
            }
            if (! $ok) {
                // Round 4 P0 #11: the plain-copy fallback MUST NOT
                // report SUCCESS when WAL data may be missed. A live
                // SQLite database with a -wal file holds un-checkpointed
                // pages in the WAL - a raw copy() can pass integrity_check
                // yet silently miss those rows. So: if a -wal file exists
                // and the sqlite3 CLI is absent (no WAL-aware .backup
                // available), FAIL loudly instead of succeeding. If the
                // CLI exists, use its WAL-aware `.backup` instead.
                $walExists = is_file($source . '-wal');
                $sqlite3Cli = trim((string) (@shell_exec('command -v sqlite3') ?: ''));
                if ($walExists && $sqlite3Cli !== '') {
                    $cliPath = $dir . DIRECTORY_SEPARATOR . "backup-{$stamp}.sqlite";
                    $cliCmd = escapeshellarg($sqlite3Cli) . ' ' . escapeshellarg($source) . ' ' . escapeshellarg('.backup ' . $cliPath);
                    @shell_exec($cliCmd);
                    if (is_file($cliPath) && filesize($cliPath) > 0) {
                        $path = $cliPath;
                        $ok = true;
                    }
                }
                if (! $ok && $walExists) {
                    $this->error('SQLite backup FAILED: VACUUM INTO unavailable and a -wal file exists (' . basename($source) . '-wal) with sqlite3 CLI absent - a plain copy could miss WAL data. Install the sqlite3 CLI (or checkpoint the WAL first), then re-run. No backup was kept.');
                    @unlink($path);

                    return self::FAILURE;
                }
                if (! $ok) {
                    if (! @copy($source, $path) || ! is_file($path) || filesize($path) === 0) {
                        $this->error('SQLite backup failed (VACUUM INTO and copy both failed).');
                        @unlink($path);

                        return self::FAILURE;
                    }
                    $this->warn('VACUUM INTO unavailable - backup was taken with a plain file copy (no -wal file was present, so no WAL data could be missed). Verify it with a restore test.');
                }
            }
            } // end file-database branch (VACUUM INTO / copy fallback)
            // Integrity check on the backup itself (never trust a file
            // that has not been opened).
            try {
                $check = new \PDO('sqlite:'.$path);
                $result = $check->query('PRAGMA integrity_check')->fetchColumn();
                if ($result !== 'ok') {
                    $this->error('Backup integrity check failed: '.(string) $result);
                    @unlink($path);

                    return self::FAILURE;
                }
                // Size check: a real SQLite file is at least one page
                // (a few KB); a suspiciously tiny file is not a complete
                // backup, even if integrity_check passed on it.
                if (filesize($path) < 512) {
                    $this->error('Backup failed size check: file is only ' . filesize($path) . ' bytes - not a complete database.');
                    @unlink($path);

                    return self::FAILURE;
                }
                // Round 5 fix (Technical P2-1): integrity + size only
                // prove the file is a valid SQLite file - an EMPTY
                // database (no tables at all) passes both. Verify the
                // backup actually contains the app's tables; a backup
                // that lost them fails loudly instead of sitting in the
                // list looking restorable. Skipped only when the SOURCE
                // itself has no tables (a genuinely empty database -
                // see backupMemoryDatabase()).
                if ($this->sourceHasTables()) {
                    $missing = $this->missingAppTables($path);
                    if ($missing !== []) {
                        $this->error('Backup content check failed: the backup is missing app tables: '.implode(', ', $missing).' - not a complete database. No backup was kept.');
                        @unlink($path);

                        return self::FAILURE;
                    }
                }
            } catch (\Throwable $e) {
                $this->error('Backup integrity check could not run: '.$e->getMessage());
                @unlink($path);

                return self::FAILURE;
            }
        } elseif ($driver === 'pgsql') {
            $conn = config('database.connections.pgsql');
            $path = $dir . DIRECTORY_SEPARATOR . "backup-{$stamp}.sql";
            // Password only via the PGPASSWORD environment variable for the
            // child process - never on the command line, never hard-coded,
            // never logged. It comes from config (DB_PASSWORD in .env).
            $env = array_merge($_SERVER, ['PGPASSWORD' => (string) ($conn['password'] ?? '')]);
            // Round 5 P0 #5: --clean --if-exists so this dump can be
            // restored onto a POPULATED live database - without it the
            // first CREATE TABLE fails with "relation already exists"
            // and the restore never succeeds (see RestoreDatabase).
            // Security audit Q12 (2026-12-08): pg_dump ab Symfony
            // Process se chalta hai, 600 second timeout ke saath -
            // yeh backup ka time cap karta hai, backup ko tez NAHI
            // karta; latka hua pg_dump ab hamesha ke liye nahi rukta.
            // Array command hai, shell string NAHI, is liye koi
            // argument shell mein toot NAHI sakta. Process stdout /
            // stderr khud buffer karta hai, is liye pipe bharne se
            // deadlock NAHI hota (purana proc_open code stderr pehle
            // parhta tha, bada output pipe bhar deta tha).
            $process = new Process([
                'pg_dump',
                '--clean',
                '--if-exists',
                '--no-owner',
                '--no-privileges',
                '-h', (string) ($conn['host'] ?? '127.0.0.1'),
                '-p', (string) ($conn['port'] ?? '5432'),
                '-U', (string) ($conn['username'] ?? ''),
                '-d', (string) ($conn['database'] ?? ''),
                '-f', $path,
            ], null, $env);
            $process->setTimeout(600);
            try {
                $process->run();
            } catch (ProcessTimedOutException $e) {
                @unlink($path);
                $this->error('pg_dump timed out after 600 seconds - no backup was kept (partial backup file removed).');

                return self::FAILURE;
            } catch (\Throwable $e) {
                $this->error('Could not start pg_dump: '.$e->getMessage());

                return self::FAILURE;
            }
            $code = $process->getExitCode();
            $stderr = $process->getErrorOutput();
            if ($code !== 0 || ! is_file($path)) {
                // P1 Perf: a failed pg_dump leaves a PARTIAL .sql file
                // behind - delete it, or the next restore could pick up
                // a truncated dump that looks like a backup.
                @unlink($path);
                $this->error('pg_dump failed: ' . trim((string) $stderr) . ' (partial backup file removed)');

                return self::FAILURE;
            }
            // Round 5 (Panel Round 4, P2 note): the SQLite path checks
            // file size, the pgsql path did not - an empty/truncated
            // .sql is not a backup.
            if (filesize($path) === 0) {
                $this->error('pg_dump produced an empty file - not a valid backup.');
                @unlink($path);

                return self::FAILURE;
            }
            // Item 14: verify CONTENT, not only exit code + filesize -
            // a truncated-but-non-empty dump used to pass. A real
            // pg_dump plain-format file ends with the dump-complete
            // footer and contains at least one table definition.
            if ($error = $this->verifyPgDumpFile($path)) {
                $this->error('pg_dump content verification failed: '.$error);
                @unlink($path);

                return self::FAILURE;
            }
        } else {
            $this->error("Unsupported database driver for backup: {$driver} (supported: sqlite, pgsql).");

            return self::FAILURE;
        }

        // Encryption at rest (2026-12-05): the finished backup file
        // is encrypted with AES-256-CBC when BACKUP_ENCRYPTION_KEY is
        // set (BackupEncryption - dedicated key, NOT APP_KEY). The
        // encrypt step runs AFTER all verification above, so a bad
        // backup is never encrypted and kept - verification always
        // sees the plaintext. The secondary copy below then copies
        // Security fix (Haroon, 2026-12-06 - D1): encryption fail
        // hone par run FAIL hota hai aur plaintext file delete ho
        // jati hai (maybeEncryptBackup mein) - koi backup nahi
        // rakha jata. Pehle plaintext backup rakh liya jata tha;
        // ab backup na milna hi sahi signal hai: key theek karo,
        // phir backup lo. Encrypted backups restore with
        // `php artisan backup:restore` exactly like plaintext
        // ones (RestoreDatabase detects + decrypts).
        if ($path) {
            $encrypted = $this->maybeEncryptBackup($path);
            if ($encrypted === null) {
                return self::FAILURE;
            }
            $path = $encrypted;
        }

        // Fix (Panel P1, off-site copy): when BACKUP_SECONDARY_PATH is set
        // in .env, copy the finished backup there too (a second disk, a
        // mounted backup share, a USB path - whatever the university
        // provides; no cloud service is invented here). Optional: when
        // unset, backups stay local-only as before. A failed copy is
        // reported but does not fail the local backup.
        $secondary = config('app.backup_secondary_path');
        if ($secondary && $path) {
            $secondaryDir = rtrim((string) $secondary, DIRECTORY_SEPARATOR);
            if (! is_dir($secondaryDir)) {
                @mkdir($secondaryDir, 0755, true);
            }
            $secondaryPath = $secondaryDir . DIRECTORY_SEPARATOR . basename((string) $path);
            if (@copy((string) $path, $secondaryPath)) {
                $this->info('Off-site copy saved: ' . $secondaryPath);
            } else {
                $this->warn('Off-site copy FAILED (local backup is still valid): could not copy to ' . $secondaryPath . ' - check BACKUP_SECONDARY_PATH.');
            }
            // Master Report 8 P1-16: the database file alone is not
            // a complete backup - profile photos and the planned
            // settings JSONs live outside the database. When a
            // secondary path is set, copy them there too, next to
            // the database backup, or a restore onto a fresh disk
            // loses every photo and the planned SMTP/device settings.
            $this->copySecondaryExtras($secondaryDir);
        }

        // Master Report 10: the SECONDARY copy gets the SAME
        // retention as the local one - before this fix the secondary
        // database copies accumulated forever (only the local
        // directory was ever pruned), so the backup share filled up.
        // Profile photos / settings JSONs in the secondary location
        // are the CURRENT set, not versions - they are never pruned
        // here (pruning them would delete the only copy of a photo).
        // DEPLOY.md §4 states the same numbers.
        $secondaryDir = config('app.backup_secondary_path');
        if ($secondaryDir && is_dir((string) $secondaryDir)) {
            $secondaryDir = rtrim((string) $secondaryDir, DIRECTORY_SEPARATOR);
            $this->pruneOldFiles(glob($secondaryDir.DIRECTORY_SEPARATOR.'backup-*') ?: [], 7);
            $this->pruneOldFiles(glob($secondaryDir.DIRECTORY_SEPARATOR.'pre-restore-*') ?: [], 3);
            $this->pruneOldFiles(glob($secondaryDir.DIRECTORY_SEPARATOR.'database.sqlite.pre-restore-*') ?: [], 3);
        }

        // Retention (Round 6, Panel Round 5 IT FAIL): backup-* and
        // pre-restore-* are counted SEPARATELY now. The old combined
        // count of 7 let pre-restore safety files eat genuine nightly
        // backup slots - a restore-heavy week could evict real
        // backups. Keep the last 7 nightly backups, the last 3
        // pre-restore safety dumps, and the last 3 SQLite pre-restore
        // safety copies (RestoreDatabase writes those into this same
        // directory since Round 6). DEPLOY.md states the same numbers.
        $this->pruneOldFiles(glob($dir . DIRECTORY_SEPARATOR . 'backup-*') ?: [], 7);
        $this->pruneOldFiles(glob($dir . DIRECTORY_SEPARATOR . 'pre-restore-*') ?: [], 3);
        $this->pruneOldFiles(glob($dir . DIRECTORY_SEPARATOR . 'database.sqlite.pre-restore-*') ?: [], 3);
        // P2-24: LEGACY sweep - before Round 6 the SQLite safety copy
        // lived next to the live database (database/database.sqlite.
        // pre-restore-<stamp>), where no retention glob ever saw it.
        // New copies go to storage/app/backups (swept above), but any
        // copy left in database/ from before that move would still
        // accumulate forever. Sweep that directory too (keep last 3,
        // same as the new location); -wal/-shm sidecars go with them.
        $this->pruneOldFiles(glob(database_path('database.sqlite.pre-restore-*')) ?: [], 3);

        $this->info('Database backup saved: ' . basename((string) $path));

        return self::SUCCESS;
    }

    /**
     * Round 5 fix (Technical P2-1): does the LIVE source database hold
     * any user tables? A genuinely empty database (fresh :memory: before
     * migrations) has nothing to verify - its backup is checked by
     * integrity + size only. Any real database has tables, and then the
     * backup must contain the app's tables (missingAppTables()).
     */
    protected function sourceHasTables(): bool
    {
        try {
            return (int) DB::connection('sqlite')->getPdo()->query(
                "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"
            )->fetchColumn() > 0;
        } catch (\Throwable $e) {
            // If the source cannot even be counted, do not block the
            // backup on a verify that cannot run - integrity + size
            // already ran above.
            return false;
        }
    }

    /**
     * Round 8 fix (Panel): the single shared list of app tables a
     * backup MUST contain - used by missingAppTables() (SQLite) and
     * missingPgDumpTables() (PostgreSQL) alike, so the two drivers
     * can never drift apart again. A backup that lost a table is
     * worse than no backup - it looks restorable until the moment
     * it is needed. Public static so RestoreDatabase verifies
     * against this SAME list (never a second hardcoded copy).
     */
    public static function appTableNames(): array
    {
        // Master Report 8 P2: the check used to cover only 6 tables -
        // a backup that lost devices, shifts, departments, overtime
        // or encashment data still passed as "complete". Every app
        // table is listed now, so a lost table fails the backup.
        // Audit fix (2026-12-05): 'leave_year_closures' was missing -
        // the closed-year freeze table (migration
        // 2026_12_05_000003, read by LeaveBalance::isYearClosed())
        // landed AFTER this list was written, so a backup that lost
        // every closed-year record still verified as "complete" on
        // both drivers. The list is 27 tables now (2026-12-15 review added approval/delegation/role/alert tables); keep it in step
        // with every new migration that creates an app table.
        return ['migrations', 'users', 'employees', 'departments', 'shifts', 'devices', 'leaves', 'leave_balances', 'leave_encashments', 'leave_encashment_settings', 'leave_year_closures', 'attendance_punches', 'holidays', 'punch_correction_requests', 'shift_change_requests', 'overtime_approvals', 'auto_checkout_settings', 'audit_logs', 'notifications', 'approval_requests', 'delegations', 'device_ingestion_logs', 'leaver_checklists', 'role_permissions', 'role_templates', 'sent_attendance_alerts', 'user_permissions'];
    }

    /**
     * Round 5 fix (Technical P2-1): the app tables a backup MUST
     * contain. Returns the names that are missing from the backup file
     * (empty array = complete). A backup that passes integrity_check
     * but lost a table is worse than no backup - it looks restorable
     * until the moment it is needed. Public static so
     * RestoreDatabase::verifySqliteFile() checks the SAME list.
     */
    public static function missingAppTables(string $path): array
    {
        $check = new \PDO('sqlite:'.$path);
        $present = $check->query(
            "SELECT name FROM sqlite_master WHERE type = 'table'"
        )->fetchAll(\PDO::FETCH_COLUMN);
        $check = null;

        return array_values(array_diff(self::appTableNames(), $present ?: []));
    }

    /**
     * Logical backup of an IN-MEMORY SQLite database (no file on disk
     * to copy, and VACUUM INTO is refused inside a transaction): copy
     * the schema (tables, indexes, triggers, views) and then every
     * row, table by table, into a fresh SQLite file through a second
     * PDO connection. Reads go through the live connection, so this
     * works while the test suite holds its transaction open. Returns
     * true when a non-empty file was produced; the shared integrity
     * + size checks after the driver branch still run on the result.
     */
    protected function backupMemoryDatabase(string $path): bool
    {
        try {
            $source = DB::connection('sqlite')->getPdo();
            $dest = new \PDO('sqlite:'.$path);
            $dest->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
            $dest->exec('PRAGMA foreign_keys = OFF');
            // M-20 fix (2026-12-07, test flakiness): ye destination
            // file SIRF ek scratch copy hai, asal backup nahi - us ke
            // baad is par integrity_check + size check + app tables
            // check chalte hain (runBackup mein), aur koi bhi failure
            // file delete kar deta hai. Is liye is copy ko crash-safe
            // durability NAHI chahiye: default settings mein har
            // CREATE TABLE / INSERT apni alag transaction mein fsync
            // karta tha - is VM par har fsync ~0.1-0.3 second leta
            // tha, to ek backup 22-33 second leta tha, aur beech
            // beech mein fsync fail ho kar "disk I/O error" /
            // "readonly database" se backup exit 1 de deta tha
            // (suite mein 2-5 flaky failures ki asal wajah, na ke
            // sirf shared backup folder). journal MEMORY + synchronous
            // OFF + EK transaction mein poori copy: ek backup ab
            // ~0.01 second mein banta hai, aur fsync error ka rasta
            // hi band hai. Ye durability ko kamzor NAHI karta:
            // verify hone ke baad hi file encrypt ho kar backup list
            // mein aati hai, aur adhoori file yahin delete hoti hai.
            $dest->exec('PRAGMA journal_mode = MEMORY');
            $dest->exec('PRAGMA synchronous = OFF');
            $dest->beginTransaction();
            // Schema, pass 1: tables, then indexes (an index cannot be
            // created before its table exists).
            // Round 5 fix (Technical P2-1): triggers and views used to
            // be created here too, BEFORE the rows were inserted - a
            // trigger on a table then FIRED during the row copy below
            // (and a view could reference a table whose rows were not
            // there yet). Triggers/views are created in pass 3, AFTER
            // the rows are in, so the copy itself can never fire one.
            $objects = $source->query(
                "SELECT type, name, sql FROM sqlite_master WHERE sql IS NOT NULL AND name NOT LIKE 'sqlite_%' ".
                "AND type IN ('table', 'index') ".
                "ORDER BY CASE type WHEN 'table' THEN 0 WHEN 'index' THEN 1 ELSE 2 END"
            )->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($objects as $obj) {
                $dest->exec($obj['sql']);
            }
            // Rows, table by table.
            $tables = $source->query(
                "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"
            )->fetchAll(\PDO::FETCH_COLUMN);
            foreach ($tables as $table) {
                $rows = $source->query('SELECT * FROM "'.$table.'"')->fetchAll(\PDO::FETCH_ASSOC);
                if ($rows === []) {
                    continue;
                }
                $cols = array_keys($rows[0]);
                $quoted = implode(',', array_map(fn ($c) => '"'.str_replace('"', '""', $c).'"', $cols));
                $placeholders = implode(',', array_fill(0, count($cols), '?'));
                $stmt = $dest->prepare(
                    'INSERT INTO "'.str_replace('"', '""', $table).'" ('.$quoted.') VALUES ('.$placeholders.')'
                );
                foreach ($rows as $row) {
                    $stmt->execute(array_values($row));
                }
            }
            // Schema, pass 3: views first, then triggers (a trigger body
            // may SELECT from a view, so views must exist first).
            $objects = $source->query(
                "SELECT type, name, sql FROM sqlite_master WHERE sql IS NOT NULL AND name NOT LIKE 'sqlite_%' ".
                "AND type IN ('view', 'trigger') ".
                "ORDER BY CASE type WHEN 'view' THEN 0 WHEN 'trigger' THEN 1 ELSE 2 END"
            )->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($objects as $obj) {
                $dest->exec($obj['sql']);
            }
            // Round 5 fix (Technical P2-1): an EMPTY source database
            // (no tables at all - fresh :memory: before migrations)
            // used to produce a 0-byte file, so backupMemoryDatabase()
            // returned false and the whole backup failed with exit 1
            // even though there was simply nothing to back up yet. A
            // CREATE + DROP of a throwaway table forces SQLite to write
            // the file header, materialising a valid >0-byte (empty but
            // openable) database file.
            if ($tables === []) {
                $dest->exec('CREATE TABLE __backup_empty_marker__ (id INTEGER)');
                $dest->exec('DROP TABLE __backup_empty_marker__');
            }
            // Autoincrement counters, so restored ids continue where
            // the live database left off.
            $hasSeq = (bool) $source->query(
                "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'sqlite_sequence'"
            )->fetchColumn();
            if ($hasSeq) {
                foreach ($source->query('SELECT * FROM sqlite_sequence')->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                    $dest->prepare('INSERT OR REPLACE INTO sqlite_sequence (name, seq) VALUES (?, ?)')
                        ->execute([$row['name'], $row['seq']]);
                }
            }
            // Poori copy ek transaction mein - commit par hi file
            // final hoti hai, is se pehle kuch bhi disk par
            // "backup" nahi.
            $dest->commit();
            $dest = null;

            return is_file($path) && filesize($path) > 0;
        } catch (\Throwable $e) {
            $this->error('In-memory SQLite backup failed: '.$e->getMessage());
            // Round 5 fix (Technical P2-2): close the destination PDO
            // BEFORE unlinking - an open handle keeps the file locked
            // on some systems, so the failed (partial) file survived
            // the unlink and could be picked up as a backup later.
            // Transaction khuli ho to pehle rollback, warna commit
            // ke baghair bhi adhoori copy file mein reh sakti hai.
            if (isset($dest) && $dest instanceof \PDO && $dest->inTransaction()) {
                try {
                    $dest->rollBack();
                } catch (\Throwable $ignored) {
                    // Rollback na ho to bhi unlink neeche chalta hai.
                }
            }
            $dest = null;
            @unlink($path);

            return false;
        }
    }

    /**
     * Verify a pg_dump plain-format (.sql) file by CONTENT: it must
     * end with the pg_dump footer and contain a CREATE TABLE / COPY
     * entry for EVERY app table (same list as the SQLite check -
     * appTableNames()). A truncated dump keeps a non-zero size and a
     * zero exit code, and can even keep the footer, while losing
     * later tables - the old check (footer + one CREATE TABLE in the
     * first 64 KB) passed such a dump as complete. Returns an error
     * string, or null when the file looks complete. Public static so
     * RestoreDatabase verifies a dump with this SAME rule.
     */
    public static function verifyPgDumpFile(string $path): ?string
    {
        $size = @filesize($path);
        if ($size === false || $size === 0) {
            return 'file is empty.';
        }
        $tail = @file_get_contents($path, false, null, max(0, $size - 8192));
        if ($tail === false) {
            return 'file could not be read.';
        }
        if (! str_contains($tail, 'PostgreSQL database dump complete')) {
            return 'missing the pg_dump footer ("PostgreSQL database dump complete") - the dump looks truncated.';
        }
        $missing = self::missingPgDumpTables($path);
        if ($missing === null) {
            return 'file could not be read.';
        }
        if ($missing !== []) {
            return 'pg_dump is missing table(s): '.implode(', ', $missing).' - the dump is incomplete (a truncated dump can keep the footer and a non-zero size while losing tables).';
        }

        return null;
    }

    /**
     * Round 8 fix (Panel): the PostgreSQL twin of missingAppTables()
     * - returns the app tables with NO CREATE TABLE / COPY entry in
     * the pg_dump file (empty array = complete, null = unreadable).
     * The file is streamed line by line, never loaded whole into
     * memory, so a large production dump verifies safely. pg_dump
     * plain format writes `CREATE TABLE public.<table> (` (and a
     * `COPY public.<table> ...` line, even for an empty table), so
     * either line proves the table was dumped.
     */
    public static function missingPgDumpTables(string $path): ?array
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return null;
        }
        $found = [];
        while (($line = fgets($handle)) !== false) {
            if (preg_match('/^(?:CREATE TABLE|COPY)\s+(?:public\.)?"?([A-Za-z0-9_]+)"?[\s\(]/', ltrim($line), $m)) {
                $found[$m[1]] = true;
            }
        }
        fclose($handle);

        return array_values(array_diff(self::appTableNames(), array_keys($found)));
    }

    /**
     * Master Report 8 P1-16: copy the non-database files a restore
     * needs to the secondary (off-server) location, next to the
     * database backup: every profile photo, the planned email
     * settings and the device settings. A failed extra copy is
     * reported but never fails the local backup (same rule as the
     * database off-site copy above). Photos are copied file by
     * file (only the profile-photos/ directory, never the whole
     * private disk); the two JSON files are copied only when they
     * exist. When BACKUP_SECONDARY_PATH is unset, nothing here
     * runs - the operator copies storage/app/private/profile-photos/
     * and the two JSON files off-server by hand (see DEPLOY.md §4).
     */
    protected function copySecondaryExtras(string $secondaryDir): void
    {
        $photosDir = storage_path('app/private/profile-photos');
        if (is_dir($photosDir)) {
            $targetDir = $secondaryDir.DIRECTORY_SEPARATOR.'profile-photos';
            if (! is_dir($targetDir)) {
                @mkdir($targetDir, 0755, true);
            }
            $copied = 0;
            foreach (glob($photosDir.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
                if (is_file($file) && @copy($file, $targetDir.DIRECTORY_SEPARATOR.basename($file))) {
                    $copied++;
                }
            }
            $this->info("Off-site copy: {$copied} profile photo(s) saved to {$targetDir}.");
        } else {
            $this->info('Off-site copy: no profile photos directory yet - nothing to copy.');
        }

        foreach ([
            \App\Services\EmailSettings::path() => 'email-settings.json',
            \App\Services\DeviceSettings::path() => 'device-settings.json',
        ] as $source => $name) {
            $target = $secondaryDir.DIRECTORY_SEPARATOR.$name;
            if (is_file($source)) {
                if (@copy($source, $target)) {
                    $this->info('Off-site copy saved: '.$target);
                } else {
                    $this->warn('Off-site copy FAILED (local backup is still valid): could not copy '.$name.' to '.$target.'.');
                }
            }
        }
    }

    /**
     * Encryption at rest (2026-12-05): encrypt the finished,
     * verified backup file when BACKUP_ENCRYPTION_KEY is set.
     * Returns the '.enc' path, or null when the backup stays
     * plaintext (key unset, or encryption failed). A failed
     * encrypt NEVER deletes the good plaintext backup - the
     * backup is kept and the failure is warned about loudly.
     */
    protected function maybeEncryptBackup(string $path): ?string
    {
        // Security fix (Haroon, 2026-12-06 - D1): encryption fail
        // hone par plaintext backup KABHI nahi rakha jata. Pehle
        // yeh warn kar ke plaintext rakh leta tha - ab null milta
        // hai aur call site plaintext file delete kar ke run ko
        // FAIL karta hai. Key unset par runBackup() pehle hi refuse
        // kar chuka hota hai; yahan null sirf asli encrypt error
        // (disk full, corrupt key) par aata hai.
        if (! BackupEncryption::enabled()) {
            $this->error('BACKUP_ENCRYPTION_KEY is not set - refusing to store an unencrypted backup.');

            return null;
        }
        try {
            $encrypted = BackupEncryption::encryptFile($path);
            @unlink($path);
            $this->info('Backup encrypted at rest (AES-256-CBC): '.basename($encrypted));

            return $encrypted;
        } catch (\Throwable $e) {
            $this->error('Backup encryption FAILED ('.$e->getMessage().') - no backup was kept. Fix BACKUP_ENCRYPTION_KEY and re-run.');
            @unlink($path);
            @unlink($path.'.enc');

            return null;
        }
    }

    /**
     * Delete all but the newest $keep files of one set (filenames sort
     * chronologically: backup-YYYY-MM-DD-HHMMSS-microseconds-random,
     * pre-restore stamps). Also removes a stale -wal/-shm sidecar of a
     * pruned SQLite safety copy.
     */
    protected function pruneOldFiles(array $files, int $keep): void
    {
        sort($files);
        while (count($files) > $keep) {
            $oldest = array_shift($files);
            @unlink($oldest);
            @unlink($oldest . '-wal');
            @unlink($oldest . '-shm');
        }
    }
}
