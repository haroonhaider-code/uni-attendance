<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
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
            $path = $dir . DIRECTORY_SEPARATOR . "backup-{$stamp}.sqlite";

            // Panel Round 3: NEVER blind hot-copy a live SQLite file.
            // A running app may hold un-checkpointed WAL data, so a plain
            // copy() can be corrupt. Preferred path: the sqlite3 CLI
            // `.backup` command, which checkpoints the WAL and copies
            // safely while the app is running. Fallback (no sqlite3 CLI):
            // copy + PRAGMA integrity_check + size check on the copy,
            // with a loud warning when a WAL file is present.
            $sqlite3 = trim((string) shell_exec('command -v sqlite3 2>/dev/null'));
            if ($sqlite3 !== '') {
                // `.backup <file>` is one sqlite3 dot-command argument:
                // the filename after `.backup` may contain spaces, so the
                // whole dot-command is passed as a single shell argument.
                $cmd = escapeshellarg($sqlite3) . ' ' . escapeshellarg($source)
                    . ' ' . escapeshellarg('.backup ' . $path);
                $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
                $proc = proc_open($cmd, $descriptors, $pipes, null, $_SERVER);
                if (! is_resource($proc)) {
                    $this->error('Could not start sqlite3 for .backup.');

                    return self::FAILURE;
                }
                fclose($pipes[0]);
                $stderr = stream_get_contents($pipes[2]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                $code = proc_close($proc);
                if ($code !== 0 || ! is_file($path)) {
                    $this->error('sqlite3 .backup failed: ' . trim((string) $stderr));

                    return self::FAILURE;
                }
            } else {
                if (! copy($source, $path)) {
                    $this->error('SQLite backup copy failed.');

                    return self::FAILURE;
                }
                // Size check: a straight copy must be byte-identical in size.
                if (filesize($path) !== filesize($source)) {
                    @unlink($path);
                    $this->error('SQLite backup size mismatch (source changed during copy?) — backup deleted, try again.');

                    return self::FAILURE;
                }
                $wal = $source . '-wal';
                if (is_file($wal) && filesize($wal) > 0) {
                    $this->warn('WARNING: a WAL file (' . basename($wal) . ') exists and the sqlite3 CLI is not installed — this backup was copied without a WAL checkpoint and may miss recent writes. Install the sqlite3 CLI so backup:database can use the safe `.backup` path.');
                }
            }

            // Integrity check on the BACKUP copy (never on the live file).
            if ($error = $this->verifySqliteFile($path)) {
                @unlink($path);
                $this->error('SQLite backup failed verification and was deleted: ' . $error);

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
            if (filesize($path) === 0) {
                @unlink($path);
                $this->error('pg_dump produced an empty file — backup deleted.');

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

    /**
     * Verify a SQLite file with PRAGMA integrity_check. Returns an error
     * string, or null when the file is healthy. Runs against the backup
     * copy only — never against the live database file.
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
                return 'backup file is suspiciously small (' . filesize($path) . ' bytes).';
            }
        } catch (\Throwable $e) {
            return 'verification failed: ' . $e->getMessage();
        }

        return null;
    }
}
