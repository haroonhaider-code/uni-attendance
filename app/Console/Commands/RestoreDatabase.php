<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class RestoreDatabase extends Command
{
    /**
     * Restore the attendance database from a backup created by
     * backup:database (Panel Round 3 — a backup is only a backup when
     * the restore has been tested; see DEPLOY.md §4 for the procedure).
     *
     * SQLite (laptop): verifies the backup file first, makes a safety
     * copy of the CURRENT database, then replaces it. PostgreSQL
     * (server): restores via psql and is destructive — --force is
     * required. Stop `php artisan serve` / the queue worker before
     * restoring, and run `php artisan migrate --force` afterwards.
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

    public function handle(): int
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
        $stamp = now()->format('Y-m-d-His');
        $safety = dirname($live) . DIRECTORY_SEPARATOR . 'database.sqlite.pre-restore-' . $stamp;
        if (is_file($live) && ! copy($live, $safety)) {
            $this->error('Could not make a pre-restore safety copy of the live database — aborting.');

            return self::FAILURE;
        }

        // 3. Confirm (unless --force), then replace. The -wal/-shm files
        // belong to the OLD database file and must go, or the restored
        // file would be read with stale WAL data.
        if (! $this->option('force') && ! $this->confirm("Restore {$path} over the live database? The current database is saved as " . basename($safety) . '.')) {
            $this->info('Restore cancelled — live database untouched.');

            return self::SUCCESS;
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

        // Password only via the PGPASSWORD environment variable for the
        // child process — never on the command line, never hard-coded,
        // never logged.
        $env = array_merge($_SERVER, ['PGPASSWORD' => (string) ($conn['password'] ?? '')]);
        $cmd = sprintf(
            'psql -h %s -p %s -U %s -d %s -v ON_ERROR_STOP=1 -f %s',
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
        $this->info('Now run: php artisan migrate --force  (then check the dashboard counts).');

        return self::SUCCESS;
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
