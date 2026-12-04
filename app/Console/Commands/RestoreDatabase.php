<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use Illuminate\Console\Command;

class RestoreDatabase extends Command
{
    /**
     * Restore the attendance database from a backup created by
     * backup:database (Panel Round 3 — a backup is only a backup when
     * the restore has been tested; see DEPLOY.md §4 for the procedure).
     *
     * SQLite (laptop): verifies the backup file first, checkpoints
     * the WAL and makes a safety copy of the CURRENT database
     * (including its -wal/-shm files), then replaces it. PostgreSQL
     * (server): verifies the .sql first, takes a fresh pg_dump safety
     * backup of the live database, then restores via psql with
     * --single-transaction (all-or-nothing) — --force is required.
     * Both pg_dump calls use --clean --if-exists (Round 5 P0 #5) so
     * the dump restores onto a populated live database instead of
     * failing on the first CREATE TABLE ("relation already exists").
     * Stop `php artisan serve` / the queue worker before restoring,
     * and run `php artisan migrate --force` afterwards.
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
     * neither a success nor a failure — it is a cancellation, and it
     * must be audit-logged as one (Review P1-11: the old code returned
     * SUCCESS from the cancel path, so handle() logged 'backup.restored'
     * for a restore that never happened). Exit code 2 = cancelled.
     */
    public const CANCELLED = 2;

    public function handle(): int
    {
        // IT fix (Role Testing): restore success AND failure are audit-logged,
        // same wrapper pattern as BackupDatabase — every return path of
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

    protected function runRestore(): int
    {
        $dir = storage_path('app/backups');
        $driver = config('database.default');

        $file = (string) ($this->argument('file') ?? '');
        if ($file === '') {
            $files = glob($dir . DIRECTORY_SEPARATOR . 'backup-*') ?: [];
            if ($files === []) {
                $this->error('No backups found in storage/app/backups — run `php artisan backup:database` first.');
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

        if ($driver === 'sqlite') {
            return $this->restoreSqlite($path);
        }

        if ($driver === 'pgsql') {
            return $this->restorePostgres($path);
        }

        $this->error("Unsupported database driver for restore: {$driver} (supported: sqlite, pgsql).");

        return self::FAILURE;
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
            $this->error('Backup file failed verification — nothing was changed: ' . $error);

            return self::FAILURE;
        }

        // 2. Safety copy of the current database (never restore blind).
        // Round 5 P1 #14: FIRST checkpoint the WAL — un-checkpointed
        // punches live in the -wal file, and a copy of the bare .sqlite
        // file alone would miss them. PRAGMA wal_checkpoint(TRUNCATE)
        // flushes the WAL into the main file (best effort: if it fails
        // we still copy the -wal/-shm files alongside, so the safety
        // copy stays complete either way).
        try {
            $livePdo = new \PDO('sqlite:' . $live);
            $livePdo->exec('PRAGMA wal_checkpoint(TRUNCATE)');
        } catch (\Throwable $e) {
            $this->warn('WAL checkpoint did not run (' . $e->getMessage() . ') — copying -wal/-shm files with the safety copy instead.');
        }
        $stamp = now()->format('Y-m-d-His');
        // Round 6 (Panel Round 5, IT FAIL): the safety copy used to
        // live next to the live database (database/database.sqlite.
        // pre-restore-<stamp>), where no retention glob ever saw it —
        // copies accumulated forever. It now lives in
        // storage/app/backups/, where BackupDatabase prunes it (keeps
        // the last 3). The copy is still a plain SQLite file and can
        // be restored with: php artisan backup:restore
        // database.sqlite.pre-restore-<stamp> --force
        $safetyDir = storage_path('app/backups');
        if (! is_dir($safetyDir)) {
            mkdir($safetyDir, 0755, true);
        }
        $safety = $safetyDir . DIRECTORY_SEPARATOR . 'database.sqlite.pre-restore-' . $stamp;
        if (is_file($live) && ! copy($live, $safety)) {
            $this->error('Could not make a pre-restore safety copy of the live database — aborting.');

            return self::FAILURE;
        }
        foreach (['-wal', '-shm'] as $suffix) {
            if (is_file($live . $suffix)) {
                @copy($live . $suffix, $safety . $suffix);
            }
        }

        // 3. Confirm (unless --force), then replace. The -wal/-shm files
        // belong to the OLD database file and must go, or the restored
        // file would be read with stale WAL data.
        if (! $this->option('force') && ! $this->confirm("Restore {$path} over the live database? The current database is saved as " . basename($safety) . '.')) {
            $this->info('Restore cancelled — live database untouched.');

            return self::CANCELLED;
        }

        @unlink($live . '-wal');
        @unlink($live . '-shm');
        if (! copy($path, $live)) {
            $this->error('Restore copy failed — the safety copy is at: ' . $safety);

            return self::FAILURE;
        }

        // 4. Verify the restored file, then report.
        if ($error = $this->verifySqliteFile($live)) {
            $this->error('Restored database failed verification: ' . $error . ' — the pre-restore copy is at: ' . $safety);

            return self::FAILURE;
        }

        $this->info('Database restored from: ' . basename($path));
        $this->info('Pre-restore safety copy: ' . $safety);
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
        // live database — an empty or truncated .sql must never be
        // restored over live data.
        if (filesize($path) === 0) {
            $this->error('Backup file is empty (0 bytes) — nothing was restored.');

            return self::FAILURE;
        }
        // Item 14: verify CONTENT, not only filesize — a truncated
        // dump that still has bytes would otherwise overwrite live
        // data with a partial restore.
        if ($error = $this->verifyPgDumpFile($path)) {
            $this->error('Backup file failed content verification — nothing was restored: '.$error);

            return self::FAILURE;
        }

        // Round 4 P0 #12: pre-restore SAFETY BACKUP of the live
        // database (pg_dump, same as backup:database). If the restore
        // fails halfway, the live data can be brought back from this
        // file — without it, a failed restore could mean data loss.
        $stamp = now()->format('Y-m-d-His');
        $safetyDir = storage_path('app/backups');
        if (! is_dir($safetyDir)) {
            mkdir($safetyDir, 0755, true);
        }
        $safety = $safetyDir . DIRECTORY_SEPARATOR . "pre-restore-{$stamp}.sql";
        $this->info('Taking a pre-restore safety backup of the live database...');
        if ($this->pgDump($conn, $safety) !== 0) {
            $this->error('Pre-restore safety backup (pg_dump) failed — aborting, live database untouched.');

            return self::FAILURE;
        }
        $this->info('Pre-restore safety backup: ' . basename($safety));

        // Password only via the PGPASSWORD environment variable for the
        // child process — never on the command line, never hard-coded,
        // never logged.
        $env = array_merge($_SERVER, ['PGPASSWORD' => (string) ($conn['password'] ?? '')]);
        // --single-transaction: the whole restore runs in ONE
        // transaction — if it fails halfway, NOTHING is applied and
        // the database is not left half-restored.
        $cmd = sprintf(
            'psql --single-transaction -h %s -p %s -U %s -d %s -v ON_ERROR_STOP=1 -f %s',
            escapeshellarg((string) ($conn['host'] ?? '127.0.0.1')),
            escapeshellarg((string) ($conn['port'] ?? '5432')),
            escapeshellarg((string) ($conn['username'] ?? '')),
            escapeshellarg((string) ($conn['database'] ?? '')),
            escapeshellarg($path)
        );
        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = proc_open($cmd, $descriptors, $pipes, null, $env);
        if (! is_resource($proc)) {
            $this->error('Could not start psql.');

            return self::FAILURE;
        }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        if ($code !== 0) {
            $this->error('psql restore failed: ' . trim((string) $stderr . ' ' . $stdout));

            return self::FAILURE;
        }

        $this->info('Database restored from: ' . basename($path));
        $this->info('Pre-restore safety backup: ' . basename($safety) . ' (restore it with: php artisan backup:restore ' . basename($safety) . ' --force)');
        $this->info('Now run: php artisan migrate --force  (then check the dashboard counts).');

        return self::SUCCESS;
    }

    /**
     * Run pg_dump for the given connection into $path. Returns the
     * pg_dump exit code (0 = ok). Password via PGPASSWORD env only.
     */
    protected function pgDump(array $conn, string $path): int
    {
        $env = array_merge($_SERVER, ['PGPASSWORD' => (string) ($conn['password'] ?? '')]);
        // Round 5 P0 #5: --clean --if-exists — a safety dump must
        // itself be restorable onto a populated database.
        $cmd = sprintf(
            'pg_dump --clean --if-exists --no-owner --no-privileges -h %s -p %s -U %s -d %s -f %s',
            escapeshellarg((string) ($conn['host'] ?? '127.0.0.1')),
            escapeshellarg((string) ($conn['port'] ?? '5432')),
            escapeshellarg((string) ($conn['username'] ?? '')),
            escapeshellarg((string) ($conn['database'] ?? '')),
            escapeshellarg($path)
        );
        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = proc_open($cmd, $descriptors, $pipes, null, $env);
        if (! is_resource($proc)) {
            return 1;
        }
        fclose($pipes[0]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        if ($code !== 0 || ! is_file($path) || filesize($path) === 0) {
            $this->error('pg_dump failed: ' . trim((string) $stderr));
            @unlink($path);

            return $code === 0 ? 1 : $code;
        }
        // Item 14: the pre-restore safety dump is only useful if it
        // is complete — verify its content too (same footer check as
        // BackupDatabase), not just exit code + filesize.
        if ($error = $this->verifyPgDumpFile($path)) {
            $this->error('Pre-restore safety pg_dump failed content verification: '.$error);
            @unlink($path);

            return 1;
        }

        return 0;
    }

    /**
     * Verify a pg_dump plain-format (.sql) file by CONTENT — same
     * rule as BackupDatabase::verifyPgDumpFile(): the dump-complete
     * footer must be present and at least one CREATE TABLE must
     * exist. Returns an error string, or null when complete.
     */
    protected function verifyPgDumpFile(string $path): ?string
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
            return 'missing the pg_dump footer ("PostgreSQL database dump complete") — the dump looks truncated.';
        }
        $head = @file_get_contents($path, false, null, 0, 65536);
        if ($head === false || ! str_contains($head, 'CREATE TABLE')) {
            return 'no CREATE TABLE found in the dump — not a complete database dump.';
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
        } catch (\Throwable $e) {
            return 'verification failed: ' . $e->getMessage();
        }

        return null;
    }
}
