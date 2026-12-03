<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class BackupDatabase extends Command
{
    protected $signature = 'backup:database';

    protected $description = 'Back up the attendance database to storage/app/backups (keeps the last 7 backups).';

    public function handle(): int
    {
        $dir = storage_path('app/backups');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $stamp = now()->format('Y-m-d-His');
        $driver = config('database.default');
        $path = null;

        if ($driver === 'sqlite') {
            $source = config('database.connections.sqlite.database');
            if (! $source || ! is_file($source)) {
                $this->error('SQLite database file not found: ' . ($source ?: '(not configured)'));

                return self::FAILURE;
            }
            // VACUUM INTO takes a consistent snapshot even while the
            // app is running (Panel Round 2, P2 #1: a raw copy() of a
            // live SQLite/WAL file can be corrupt). Falls back to a
            // plain copy only if VACUUM INTO is unavailable — and the
            // integrity check below still runs on the result.
            $path = $dir . DIRECTORY_SEPARATOR . "backup-{$stamp}.sqlite";
            $ok = false;
            try {
                DB::connection('sqlite')->statement('VACUUM INTO ?', [$path]);
                $ok = is_file($path) && filesize($path) > 0;
            } catch (\Throwable $e) {
                $ok = false;
            }
            if (! $ok) {
                if (! @copy($source, $path) || ! is_file($path) || filesize($path) === 0) {
                    $this->error('SQLite backup failed (VACUUM INTO and copy both failed).');
                    @unlink($path);

                    return self::FAILURE;
                }
                $this->warn('VACUUM INTO unavailable — backup was taken with a plain file copy. Verify it with a restore test.');
            }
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
            } catch (\Throwable $e) {
                $this->error('Backup integrity check could not run: '.$e->getMessage());
                @unlink($path);

                return self::FAILURE;
            }
        } elseif ($driver === 'pgsql') {
            $conn = config('database.connections.pgsql');
            $path = $dir . DIRECTORY_SEPARATOR . "backup-{$stamp}.sql";
            // Password only via the PGPASSWORD environment variable for the
            // child process — never on the command line, never hard-coded,
            // never logged. It comes from config (DB_PASSWORD in .env).
            $env = array_merge($_SERVER, ['PGPASSWORD' => (string) ($conn['password'] ?? '')]);
            $cmd = sprintf(
                'pg_dump --no-owner --no-privileges -h %s -p %s -U %s -d %s -f %s',
                escapeshellarg((string) ($conn['host'] ?? '127.0.0.1')),
                escapeshellarg((string) ($conn['port'] ?? '5432')),
                escapeshellarg((string) ($conn['username'] ?? '')),
                escapeshellarg((string) ($conn['database'] ?? '')),
                escapeshellarg($path)
            );
            $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
            $proc = proc_open($cmd, $descriptors, $pipes, null, $env);
            if (! is_resource($proc)) {
                $this->error('Could not start pg_dump.');

                return self::FAILURE;
            }
            fclose($pipes[0]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $code = proc_close($proc);
            if ($code !== 0 || ! is_file($path)) {
                $this->error('pg_dump failed: ' . trim((string) $stderr));

                return self::FAILURE;
            }
        } else {
            $this->error("Unsupported database driver for backup: {$driver} (supported: sqlite, pgsql).");

            return self::FAILURE;
        }

        // Retention: keep only the last 7 backup files, delete older ones.
        $files = glob($dir . DIRECTORY_SEPARATOR . 'backup-*') ?: [];
        sort($files);
        while (count($files) > 7) {
            $oldest = array_shift($files);
            @unlink($oldest);
        }

        $this->info('Database backup saved: ' . basename((string) $path));

        return self::SUCCESS;
    }
}
