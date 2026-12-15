<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Services\BackupEncryption;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

class RestoreDatabase extends Command
{
    /**
     * Restore the attendance database from a backup created by
     * backup:database (Panel Round 3 - a backup is only a backup when
     * the restore has been tested; see DEPLOY.md §4 for the procedure).
     *
     * SQLite (laptop): verifies the backup file first, checkpoints
     * the WAL and makes a safety copy of the CURRENT database
     * (including its -wal/-shm files), then replaces it. PostgreSQL
     * (server): verifies the .sql first, takes a fresh pg_dump safety
     * backup of the live database, then restores via psql with
     * --single-transaction (all-or-nothing) - --force is required.
     * Both pg_dump calls use --clean --if-exists (Round 5 P0 #5) so
     * the dump restores onto a populated live database instead of
     * failing on the first CREATE TABLE ("relation already exists").
     * Stop `php artisan serve` / the queue worker before restoring,
     * and run `php artisan migrate --force` afterwards.
     *
     * Encrypted backups (2026-12-05): a backup taken with
     * BACKUP_ENCRYPTION_KEY set is stored as backup-<stamp>.sqlite.enc
     * / .sql.enc (AES-256-CBC, BackupEncryption). This command detects
     * the encrypted header, decrypts to a temporary file, verifies +
     * restores from that, and deletes the temporary file - the
     * operator restores an encrypted backup exactly like a plaintext
     * one, by name. Old plaintext backups keep restoring unchanged.
     * Decryption needs the SAME BACKUP_ENCRYPTION_KEY in .env; a
     * missing/wrong key fails BEFORE anything is touched.
     *
     * Round 6 scope note (updated Master Report 8 P1-16, fixed
     * Master Report 10 P1-4): a restore restores the DATABASE plus -
     * when BACKUP_SECONDARY_PATH is set - the profile photos
     * (storage/app/private/profile-photos/) and
     * storage/app/email-settings.json + storage/app/device-settings.json
     * that backup:database copied to the secondary location
     * (profile-photos/, email-settings.json, device-settings.json -
     * see DEPLOY.md §4). Before this fix restore never copied them
     * back and never told the operator, so a restore onto a fresh
     * disk silently lost every photo and the planned SMTP/device
     * settings. The success message now lists what was / was not
     * restored from the secondary copy. When BACKUP_SECONDARY_PATH
     * is unset there is no secondary copy to restore from - the
     * message says so, and the operator restores those three paths
     * by hand from their own off-server copy.
     *
     * @var string
     */
    protected $signature = 'backup:restore
        {file? : Backup file name in storage/app/backups, or a full path}
        {--force : Skip the confirmation prompt (required for PostgreSQL restores)}';

    /**
     * @var string
     */
    protected $description = 'Restore the attendance database from a backup:database file (verifies first, keeps a pre-restore safety copy).';

    /**
     * A restore the operator CANCELLED at the confirmation prompt is
     * neither a success nor a failure - it is a cancellation, and it
     * must be audit-logged as one (Review P1-11: the old code returned
     * SUCCESS from the cancel path, so handle() logged 'backup.restored'
     * for a restore that never happened). Exit code 2 = cancelled.
     */
    public const CANCELLED = 2;

    public function handle(): int
    {
        // Reliability (Team 6, 2026-12-12): do restore ek saath
        // kabhi na chalen. Backup par overlap lock pehle se tha,
        // restore par NAHI tha, to queue retry ya doosra worker
        // wahi restore dobara chala sakta tha jab pehla database
        // ke beech mein tha. Lock 1 ghante ka hai, doosra restore
        // saaf FAIL hota hai aur audit mein bhi aata hai. Lock
        // store kharab ho to warn kar ke aage barho, backup wali
        // hi rule hai, warna kharab cache restore ko hamesha ke
        // liye rok deta. Yeh lock restore ko tez NAHI karta.
        $lock = null;
        try {
            $lock = Cache::lock('backup-or-restore-running', 3600);
            if (! $lock->acquire()) {
                $this->error('Another restore is already running - refusing to start a second one. If no restore is actually running, the stale lock expires after 1 hour.');
                try {
                    AuditLog::record('backup.restore_failed', null, null, ['driver' => config('database.default'), 'file' => (string) ($this->argument('file') ?? ''), 'result' => 'failure', 'reason' => 'overlap lock held - another restore already running']);
                } catch (\Throwable $e) {
                    $this->warn('Restore audit log could not be written: '.$e->getMessage());
                }

                return self::FAILURE;
            }
        } catch (\Throwable $e) {
            // Integration review (2026-12-15): backup wala hi rule -
            // lock store down ho to restore bhi fail-closed rahe.
            $this->error('Restore overlap lock unavailable ('.$e->getMessage().') - refusing to run without overlap protection.');

            return self::FAILURE;
        }

        try {
            return $this->handleLocked();
        } finally {
            try {
                $lock?->release();
            } catch (\Throwable) {
                // Restore ne database badal diya ho to lock wali
                // row bhi badal sakti hai. Release fail ho to bhi
                // restore ka asal nateeja wahi rehta hai.
            }
        }
    }

    protected function handleLocked(): int
    {
        // IT fix (Role Testing): restore success AND failure are audit-logged,
        // same wrapper pattern as BackupDatabase - every return path of
        // runRestore() is covered. Best-effort: audit failure never masks
        // the real restore result.
        $code = $this->runRestore();

        $action = $code === self::SUCCESS ? 'backup.restored'
            : ($code === self::CANCELLED ? 'backup.restore_cancelled' : 'backup.restore_failed');
        $result = $code === self::SUCCESS ? 'success'
            : ($code === self::CANCELLED ? 'cancelled' : 'failure');

        try {
            AuditLog::record(
                $action,
                null,
                null,
                ['driver' => config('database.default'), 'file' => (string) ($this->argument('file') ?? ''), 'result' => $result]
            );
        } catch (\Throwable $e) {
            $this->warn('Restore audit log could not be written: '.$e->getMessage());
        }

        return $code;
    }

    /**
     * Backup folder - M-20 (2026-12-07, test isolation): config se
     * (filesystems.disks.backups.root, default storage/app/backups).
     * BackupDatabase, BackupController (backups disk) aur restore -
     * teeno ek hi jagah padhte/likhte hain. Tests har test ke liye
     * alag temp folder laga sakte hain; production mein wahi purana
     * path rehta hai, behaviour nahi badalta. Ye sirf folder ka
     * raasta hai - koi backup yahan se delete ya move nahi hota.
     */
    protected function backupDir(): string
    {
        return (string) config('filesystems.disks.backups.root', storage_path('app/backups'));
    }

    protected function runRestore(): int
    {
        $dir = $this->backupDir();
        $driver = config('database.default');

        $file = (string) ($this->argument('file') ?? '');
        if ($file === '') {
            $files = glob($dir . DIRECTORY_SEPARATOR . 'backup-*') ?: [];
            if ($files === []) {
                $this->error('No backups found in storage/app/backups - run `php artisan backup:database` first.');
            } else {
                $this->error('Please name a backup file, e.g.:');
                foreach (array_slice($files, -7) as $f) {
                    $this->line('  php artisan backup:restore ' . basename($f));
                }
            }

            return self::FAILURE;
        }

        $path = is_file($file) ? $file : $dir . DIRECTORY_SEPARATOR . basename($file);
        if (! is_file($path)) {
            $this->error("Backup file not found: {$path}");

            return self::FAILURE;
        }

        // Encrypted backup (2026-12-05): detect the encrypted header
        // and decrypt to a temporary file FIRST - every verify +
        // restore step below then works on the plaintext temp file,
        // exactly like a plaintext backup. The temp file is deleted
        // in the finally below, whatever the outcome. Decryption
        // failure (missing/wrong BACKUP_ENCRYPTION_KEY, corrupt
        // file) fails here, BEFORE the live database is touched.
        $decryptedTemp = null;
        if (BackupEncryption::isEncrypted($path)) {
            try {
                $decryptedTemp = $this->decryptToTemp($path, (string) $driver);
                $this->info('Encrypted backup detected - decrypted for verification (temporary file, deleted after the restore).');
            } catch (\Throwable $e) {
                $this->error('Encrypted backup could not be decrypted: '.$e->getMessage().' - check BACKUP_ENCRYPTION_KEY in .env. Nothing was changed.');

                return self::FAILURE;
            }
            $path = $decryptedTemp;
        }

        try {
            if ($driver === 'sqlite') {
                return $this->restoreSqlite($path);
            }

            if ($driver === 'pgsql') {
                return $this->restorePostgres($path);
            }

            $this->error("Unsupported database driver for restore: {$driver} (supported: sqlite, pgsql).");

            return self::FAILURE;
        } finally {
            if ($decryptedTemp !== null) {
                @unlink($decryptedTemp);
            }
        }
    }

    /**
     * Decrypt an encrypted backup to a temporary file in
     * storage/app/backups (same extension the driver expects -
     * .sqlite / .sql - so the verify + restore steps below accept
     * it). Returns the temp path. Throws when decryption fails.
     */
    protected function decryptToTemp(string $path, string $driver): string
    {
        $ext = $driver === 'pgsql' ? 'sql' : 'sqlite';
        $temp = $this->backupDir().DIRECTORY_SEPARATOR.'decrypt-'.Str::random(12).'.'.$ext;
        BackupEncryption::decryptFile($path, $temp);

        return $temp;
    }

    /**
     * Encrypt a file in place when BACKUP_ENCRYPTION_KEY is set
     * (pre-restore safety dumps). Returns the '.enc' path, or the
     * original path when the key is unset / encryption failed -
     * the safety copy is kept either way, and the failure is
     * warned about, never silent.
     */
    protected function maybeEncryptFile(string $path): string
    {
        if (! BackupEncryption::enabled()) {
            $this->warn('BACKUP_ENCRYPTION_KEY is not set - the pre-restore safety copy is stored UNENCRYPTED. Set it in .env to encrypt safety copies too (see DEPLOY.md §4).');

            return $path;
        }
        try {
            $encrypted = BackupEncryption::encryptFile($path);
            @unlink($path);

            return $encrypted;
        } catch (\Throwable $e) {
            $this->warn('Pre-restore safety copy encryption FAILED ('.$e->getMessage().') - keeping the plaintext safety copy.');
            @unlink($path.'.enc');

            return $path;
        }
    }

    protected function restoreSqlite(string $path): int
    {
        $live = config('database.connections.sqlite.database');
        if (! $live) {
            $this->error('SQLite database is not configured.');

            return self::FAILURE;
        }

        // 1. Verify the backup BEFORE touching the live database.
        if ($error = $this->verifySqliteFile($path)) {
            $this->error('Backup file failed verification - nothing was changed: ' . $error);

            return self::FAILURE;
        }

        // 2. Confirm FIRST (Round 5 fix, Technical P2-3): the old order
        // took the safety copy BEFORE asking - a cancelled restore still
        // left a pre-restore copy behind (and a WAL checkpoint had
        // already run), so "cancel" was not side-effect free. The
        // safety-copy filename is computed here so the prompt can name
        // it, but nothing is copied until the operator says yes.
        $stamp = now()->format('Y-m-d-His-u').'-'.Str::random(6);
        // Round 6 (Panel Round 5, IT FAIL): the safety copy used to
        // live next to the live database (database/database.sqlite.
        // pre-restore-<stamp>), where no retention glob ever saw it -
        // copies accumulated forever. It now lives in
        // storage/app/backups/, where BackupDatabase prunes it (keeps
        // the last 3). The copy is a plain SQLite file (encrypted to
        // .enc below when BACKUP_ENCRYPTION_KEY is set and the WAL
        // checkpoint ran) and can be restored with:
        // php artisan backup:restore
        // database.sqlite.pre-restore-<stamp>[.enc] --force
        $safetyDir = $this->backupDir();
        if (! is_dir($safetyDir)) {
            mkdir($safetyDir, 0755, true);
        }
        $safety = $safetyDir . DIRECTORY_SEPARATOR . 'database.sqlite.pre-restore-' . $stamp;
        if (! $this->option('force') && ! $this->confirm("Restore {$path} over the live database? The current database will be saved as " . basename($safety) . '.')) {
            $this->info('Restore cancelled - live database untouched, no safety copy taken.');

            return self::CANCELLED;
        }

        // 3. Safety copy of the current database (never restore blind).
        // Round 5 P1 #14: FIRST checkpoint the WAL - un-checkpointed
        // punches live in the -wal file, and a copy of the bare .sqlite
        // file alone would miss them. PRAGMA wal_checkpoint(TRUNCATE)
        // flushes the WAL into the main file (best effort: if it fails
        // we still copy the -wal/-shm files alongside, so the safety
        // copy stays complete either way).
        $checkpointOk = true;
        try {
            $livePdo = new \PDO('sqlite:' . $live);
            $livePdo->exec('PRAGMA wal_checkpoint(TRUNCATE)');
        } catch (\Throwable $e) {
            $checkpointOk = false;
            $this->warn('WAL checkpoint did not run (' . $e->getMessage() . ') - copying -wal/-shm files with the safety copy instead.');
        }
        if (is_file($live) && ! copy($live, $safety)) {
            $this->error('Could not make a pre-restore safety copy of the live database - aborting.');

            return self::FAILURE;
        }
        foreach (['-wal', '-shm'] as $suffix) {
            if (is_file($live . $suffix)) {
                @copy($live . $suffix, $safety . $suffix);
            }
        }
        // Audit fix (2026-12-05): the SQLite safety copy was stored
        // PLAINTEXT even when BACKUP_ENCRYPTION_KEY is set - every
        // other backup file (nightly backups, the PostgreSQL safety
        // dump above) is encrypted, so the safety copy was the one
        // plaintext database in storage/app/backups. When the WAL
        // checkpoint ran, the copied file is self-contained, so
        // encrypt it with the same maybeEncryptFile() the PostgreSQL
        // path uses (key unset = plaintext + loud warning, same as
        // a nightly backup); the -wal/-shm sidecars belong to the
        // plaintext file and are deleted with it - the encrypted
        // copy restores standalone (backup:restore detects + decrypts
        // it by name, .enc suffix included). When the checkpoint did
        // NOT run, the -wal may still hold live rows, so the safety
        // copy stays plaintext WITH its sidecars - encrypting it
        // would silently drop un-checkpointed data.
        if ($checkpointOk && is_file($safety)) {
            $encryptedSafety = $this->maybeEncryptFile($safety);
            if ($encryptedSafety !== $safety) {
                foreach (['-wal', '-shm'] as $suffix) {
                    @unlink($safety . $suffix);
                }
                $safety = $encryptedSafety;
            }
        }

        // 4. Replace. The -wal/-shm files belong to the OLD database
        // file and must go, or the restored file would be read with
        // stale WAL data.
        @unlink($live . '-wal');
        @unlink($live . '-shm');
        if (! copy($path, $live)) {
            $this->error('Restore copy failed - the safety copy is at: ' . $safety);

            return self::FAILURE;
        }

        // 5. Verify the restored file, then report.
        if ($error = $this->verifySqliteFile($live)) {
            $this->error('Restored database failed verification: ' . $error . ' - the pre-restore copy is at: ' . $safety);

            return self::FAILURE;
        }

        $this->info('Database restored from: ' . basename($path));
        $this->info('Pre-restore safety copy: ' . $safety);
        $this->reportSecondaryRestore($this->restoreSecondaryExtras());
        $this->info('Now run: php artisan migrate --force  (then check the dashboard counts).');

        return self::SUCCESS;
    }

    protected function restorePostgres(string $path): int
    {
        $conn = config('database.connections.pgsql');

        if (! $this->option('force')) {
            $this->error('PostgreSQL restore OVERWRITES the live database. Re-run with --force (after stopping the app and taking a fresh backup:database).');

            return self::FAILURE;
        }

        if (! str_ends_with($path, '.sql')) {
            $this->error('PostgreSQL restore needs a .sql backup (from pg_dump via backup:database).');

            return self::FAILURE;
        }

        // Round 4 P0 #12: verify the backup file BEFORE touching the
        // live database - an empty or truncated .sql must never be
        // restored over live data.
        if (filesize($path) === 0) {
            $this->error('Backup file is empty (0 bytes) - nothing was restored.');

            return self::FAILURE;
        }
        // Item 14: verify CONTENT, not only filesize - a truncated
        // dump that still has bytes would otherwise overwrite live
        // data with a partial restore.
        if ($error = $this->verifyPgDumpFile($path)) {
            $this->error('Backup file failed content verification - nothing was restored: '.$error);

            return self::FAILURE;
        }
        // Round 5 fix (Technical P2-3): a dump can carry a `\connect
        // <dbname>` line (pg_dump --create, or a hand-made dump). psql
        // would silently switch to THAT database and restore there -
        // the wrong database - while this command reported success
        // against the configured one. Refuse when the dump names a
        // different database than the configured connection.
        if ($error = $this->checkDumpConnectDatabase($path, (string) ($conn['database'] ?? ''))) {
            $this->error('Backup file failed verification - nothing was restored: '.$error);

            return self::FAILURE;
        }

        // Round 4 P0 #12: pre-restore SAFETY BACKUP of the live
        // database (pg_dump, same as backup:database). If the restore
        // fails halfway, the live data can be brought back from this
        // file - without it, a failed restore could mean data loss.
        $stamp = now()->format('Y-m-d-His-u').'-'.Str::random(6);
        $safetyDir = $this->backupDir();
        if (! is_dir($safetyDir)) {
            mkdir($safetyDir, 0755, true);
        }
        $safety = $safetyDir . DIRECTORY_SEPARATOR . "pre-restore-{$stamp}.sql";
        $this->info('Taking a pre-restore safety backup of the live database...');
        if ($this->pgDump($conn, $safety) !== 0) {
            $this->error('Pre-restore safety backup (pg_dump) failed - aborting, live database untouched.');

            return self::FAILURE;
        }
        // Encryption at rest (2026-12-05): the safety dump is a
        // backup file too - encrypt it like a nightly backup when
        // BACKUP_ENCRYPTION_KEY is set. backup:restore decrypts
        // it by name exactly like any other encrypted backup, so
        // the "restore it with" message below stays correct.
        $safety = $this->maybeEncryptFile($safety);
        $this->info('Pre-restore safety backup: ' . basename($safety));

        // Password only via the PGPASSWORD environment variable for the
        // child process - never on the command line, never hard-coded,
        // never logged.
        $env = array_merge($_SERVER, ['PGPASSWORD' => (string) ($conn['password'] ?? '')]);
        // --single-transaction: the whole restore runs in ONE
        // transaction - if it fails halfway, NOTHING is applied and
        // the database is not left half-restored.
        // Security audit Q12 (2026-12-08): psql ab Symfony Process
        // se chalta hai, 600 second timeout ke saath - yeh restore
        // ka time cap karta hai, restore ko tez NAHI karta; latka
        // hua psql ab hamesha ke liye nahi rukta. Array command hai,
        // shell string NAHI, is liye koi argument shell mein toot
        // NAHI sakta. Process stdout / stderr khud buffer karta hai,
        // is liye pipe bharne se deadlock NAHI hota (purana
        // proc_open code dono pipe ek ke baad ek parhta tha).
        $process = new Process([
            'psql',
            '--single-transaction',
            '-h', (string) ($conn['host'] ?? '127.0.0.1'),
            '-p', (string) ($conn['port'] ?? '5432'),
            '-U', (string) ($conn['username'] ?? ''),
            '-d', (string) ($conn['database'] ?? ''),
            '-v', 'ON_ERROR_STOP=1',
            '-f', $path,
        ], null, $env);
        $process->setTimeout(600);
        try {
            $process->run();
        } catch (ProcessTimedOutException $e) {
            $this->error('psql restore timed out after 600 seconds - restore did not complete; the live database is unchanged (single transaction).');

            return self::FAILURE;
        } catch (\Throwable $e) {
            $this->error('Could not start psql: '.$e->getMessage());

            return self::FAILURE;
        }
        $stdout = $process->getOutput();
        $stderr = $process->getErrorOutput();
        $code = $process->getExitCode();
        if ($code !== 0) {
            $this->error('psql restore failed: ' . trim((string) $stderr . ' ' . $stdout));

            return self::FAILURE;
        }

        $this->info('Database restored from: ' . basename($path));
        $this->info('Pre-restore safety backup: ' . basename($safety) . ' (restore it with: php artisan backup:restore ' . basename($safety) . ' --force)');
        $this->reportSecondaryRestore($this->restoreSecondaryExtras());
        $this->info('Now run: php artisan migrate --force  (then check the dashboard counts).');

        return self::SUCCESS;
    }

    /**
     * Master Report 10 P1-4: copy the backup extras BACK from the
     * secondary location (the mirror of BackupDatabase::
     * copySecondaryExtras()). Profile photos go back to
     * storage/app/private/profile-photos/ (existing files are
     * overwritten by the secondary copy - the secondary copy IS the
     * backed-up state, same as the database file itself), and the
     * two settings JSONs go back to storage/app/. Returns a report
     * of what was restored and what was not, so the operator is
     * never left guessing: ['restored' => [...], 'missing' =>
     * [...], 'note' => ?string]. A missing secondary copy is NOT a
     * restore failure - the database restore already succeeded -
     * but it is reported loudly, never silently. When
     * BACKUP_SECONDARY_PATH is unset there is no secondary copy at
     * all; the note says so.
     */
    protected function restoreSecondaryExtras(): array
    {
        $report = ['restored' => [], 'missing' => [], 'note' => null];
        $secondary = config('app.backup_secondary_path');
        if (! $secondary) {
            $report['note'] = 'No secondary backup location is configured (BACKUP_SECONDARY_PATH is unset) - profile photos and settings were NOT restored from a secondary copy. Restore storage/app/private/profile-photos/, storage/app/email-settings.json and storage/app/device-settings.json by hand from your off-server copy if you have one.';

            return $report;
        }

        $secondaryDir = rtrim((string) $secondary, DIRECTORY_SEPARATOR);

        $photosDir = $secondaryDir.DIRECTORY_SEPARATOR.'profile-photos';
        if (is_dir($photosDir)) {
            $targetDir = storage_path('app/private/profile-photos');
            if (! is_dir($targetDir)) {
                @mkdir($targetDir, 0755, true);
            }
            $copied = 0;
            foreach (glob($photosDir.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
                if (is_file($file) && @copy($file, $targetDir.DIRECTORY_SEPARATOR.basename($file))) {
                    $copied++;
                }
            }
            $report['restored'][] = "{$copied} profile photo(s) from {$photosDir}";
        } else {
            $report['missing'][] = "profile photos (no profile-photos/ directory in {$secondaryDir})";
        }

        foreach ([
            \App\Services\EmailSettings::path() => 'email-settings.json',
            \App\Services\DeviceSettings::path() => 'device-settings.json',
        ] as $target => $name) {
            $source = $secondaryDir.DIRECTORY_SEPARATOR.$name;
            if (is_file($source)) {
                if (@copy($source, $target)) {
                    $report['restored'][] = $name.' (settings restored from secondary copy)';
                } else {
                    $report['missing'][] = $name.' (secondary copy exists at '.$source.' but could not be copied - check permissions)';
                }
            } else {
                $report['missing'][] = $name.' (no '.$name.' in '.$secondaryDir.')';
            }
        }

        return $report;
    }

    /** Print the secondary-extras report from restoreSecondaryExtras(). */
    protected function reportSecondaryRestore(array $report): void
    {
        foreach ($report['restored'] as $line) {
            $this->info('Secondary copy restored: '.$line.'.');
        }
        foreach ($report['missing'] as $line) {
            $this->warn('Secondary copy NOT restored: '.$line.'.');
        }
        if ($report['note'] !== null) {
            $this->warn($report['note']);
        }
    }

    /**
     * Run pg_dump for the given connection into $path. Returns the
     * pg_dump exit code (0 = ok). Password via PGPASSWORD env only.
     */
    protected function pgDump(array $conn, string $path): int
    {
        $env = array_merge($_SERVER, ['PGPASSWORD' => (string) ($conn['password'] ?? '')]);
        // Round 5 P0 #5: --clean --if-exists - a safety dump must
        // itself be restorable onto a populated database.
        // Security audit Q12 (2026-12-08): safety pg_dump bhi
        // Symfony Process se chalta hai, 600 second timeout ke
        // saath - BackupDatabase wala pattern, wahi cap. Array
        // command hai, shell string NAHI; Process stdout / stderr
        // khud buffer karta hai, pipe deadlock NAHI hota.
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
            $this->error('pg_dump timed out after 600 seconds - no safety backup was kept (partial file removed).');
            @unlink($path);

            return 1;
        } catch (\Throwable $e) {
            $this->error('Could not start pg_dump: '.$e->getMessage());

            return 1;
        }
        $stderr = $process->getErrorOutput();
        $code = $process->getExitCode();
        if ($code !== 0 || ! is_file($path) || filesize($path) === 0) {
            $this->error('pg_dump failed: ' . trim((string) $stderr));
            @unlink($path);

            return $code === 0 ? 1 : $code;
        }
        // Item 14: the pre-restore safety dump is only useful if it
        // is complete - verify its content too (same footer check as
        // BackupDatabase), not just exit code + filesize.
        if ($error = $this->verifyPgDumpFile($path)) {
            $this->error('Pre-restore safety pg_dump failed content verification: '.$error);
            @unlink($path);

            return 1;
        }

        return 0;
    }

    /**
     * Verify a pg_dump plain-format (.sql) file by CONTENT.
     * Delegates to BackupDatabase::verifyPgDumpFile() - the SAME rule
     * backup:database uses - so restore can never drift from backup
     * again: the dump-complete footer must be present AND a CREATE
     * TABLE / COPY entry must exist for EVERY app table in the
     * shared app-table list (BackupDatabase::appTableNames()), streamed
     * line by line, never loaded whole into memory. The old check
     * here (footer + one CREATE TABLE in the first 64 KB) passed a
     * truncated dump that kept the footer while losing later tables.
     * Returns an error string, or null when complete.
     */
    protected function verifyPgDumpFile(string $path): ?string
    {
        return BackupDatabase::verifyPgDumpFile($path);
    }

    /**
     * Round 5 fix (Technical P2-3): a pg_dump file may start with a
     * `\connect <dbname>` line (pg_dump --create, or a dump taken from
     * another database). psql obeys it and restores into THAT database,
     * not the one on the command line. Returns an error string when
     * the dump names a different database than $expectedDatabase, or
     * null when there is no \connect line / it matches.
     */
    protected function checkDumpConnectDatabase(string $path, string $expectedDatabase): ?string
    {
        $head = @file_get_contents($path, false, null, 0, 65536);
        if ($head === false) {
            return 'dump file could not be read.';
        }
        if (! preg_match('/^\\\\connect\s+(?:"([^"]+)"|\'([^\']+)\'|(\S+))/m', $head, $m)) {
            return null;
        }
        $dumpDb = ($m[1] ?? '') !== '' ? $m[1] : ((($m[2] ?? '') !== '') ? $m[2] : ($m[3] ?? ''));
        if ($dumpDb !== $expectedDatabase) {
            return 'dump connects to database "'.$dumpDb.'" (\\connect) but this connection uses "'.$expectedDatabase.'" - restoring would write into the wrong database. Restore it against "'.$dumpDb.'" instead, or re-dump without --create.';
        }

        return null;
    }

    /**
     * Verify a SQLite file with PRAGMA integrity_check. Returns an error
     * string, or null when the file is healthy.
     */
    protected function verifySqliteFile(string $path): ?string
    {
        try {
            $pdo = new \PDO('sqlite:' . $path, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
            $result = $pdo->query('PRAGMA integrity_check')->fetchColumn();
            if ($result !== 'ok') {
                return 'integrity_check returned: ' . var_export($result, true);
            }
            if (filesize($path) < 512) {
                return 'file is suspiciously small (' . filesize($path) . ' bytes).';
            }
            // Round 5 fix (Technical P2-3): integrity + size only prove
            // the file is a valid SQLite file - an EMPTY database (no
            // tables) passes both, and restoring it would wipe the live
            // data. Assert the app's tables are actually in the file.
            // Fix (2026-12-05): the check used to hardcode only 6
            // tables here while BackupDatabase checks 19 - a backup
            // that lost devices, shifts, departments, overtime or
            // encashment data still passed as "complete". It now calls
            // BackupDatabase::missingAppTables(), the SAME shared
            // app-table list backup:database uses, so the two commands
            // can never drift apart again. The PDO connection is
            // closed before that call re-opens the file.
            $pdo = null;
            $missing = BackupDatabase::missingAppTables($path);
            if ($missing !== []) {
                return 'file is missing app tables: '.implode(', ', $missing).' - not a complete attendance database.';
            }
        } catch (\Throwable $e) {
            return 'verification failed: ' . $e->getMessage();
        }

        return null;
    }
}
