<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Services\BackupEncryption;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Database restore command — backup:restore (backup:database ki file se).
 * Pehle backup verify karta hai, phir live database ki safety copy banata
 * hai, phir us ko replace karta hai. Restore se pehle serve/worker band
 * karna aur baad mein migrate chalana operator ka kaam hai.
 */
class RestoreDatabase extends Command
{
    /**
     * Restore — backup:database se banayi gayi backup se attendance database
     * wapas laata hai (Panel Round 3 — backup sirf tab backup hai jab restore test ho chuka ho; tareeqa DEPLOY.md §4 mein hai).
     *
     * SQLite (laptop): pehle backup file verify karta hai, phir WAL checkpoint
     * karke CURRENT database ki safety copy banata hai (us ki -wal/-shm files
     * ke saath), phir us ko replace karta hai. PostgreSQL (server): pehle .sql
     * verify karta hai, phir live database ka taaza pg_dump safety backup leta
     * hai, phir psql se --single-transaction ke saath restore karta hai
     * (all-or-nothing) — --force zaroori hai. Dono pg_dump calls --clean
     * --if-exists (Round 5 P0 #5) istemal karti hain, taa ke dump bhari hui
     * live database par restore ho sake aur pehle CREATE TABLE par "relation already exists" keh kar fail na ho.
     * Restore se pehle `php artisan serve` / queue worker band karo, aur baad mein `php artisan migrate --force` chalao.
     *
     * Encrypted backups (2026-12-05): a backup taken with
     * BACKUP_ENCRYPTION_KEY set is stored as backup-<stamp>.sqlite.enc
     * / .sql.enc (AES-256-CBC, BackupEncryption). This command detects
     * the encrypted header, decrypts to a temporary file, verifies +
     * restores from that, and deletes the temporary file — the
     * operator restores an encrypted backup exactly like a plaintext
     * one, by name. Old plaintext backups keep restoring unchanged.
     * Decryption needs the SAME BACKUP_ENCRYPTION_KEY in .env; a
     * missing/wrong key fails BEFORE anything is touched.
     *
     * SECURITY: restore POORA database replace karta hai — audit log bhi, kyun
     * ke audit log usi database ke andar hai. Purani backup restore karne se
     * audit log bhi peeche chala jata hai; is liye safety copy itni zaroori hai.
     *
     * Round 6 scope note (updated Master Report 8 P1-16, fixed Master Report
     * 10 P1-4): restore sirf DATABASE nahi, BACKUP_SECONDARY_PATH set ho to
     * profile photos (storage/app/public/profile-photos/) aur
     * storage/app/email-settings.json + storage/app/device-settings.json bhi
     * wapas laata hai, jo backup:database ne secondary location par copy kiye
     * the (profile-photos/, email-settings.json, device-settings.json — dekhein
     * DEPLOY.md §4). Is fix se pehle restore in ko wapas copy nahi karta tha
     * aur operator ko batata bhi nahi tha, is liye fresh disk par restore se
     * har photo aur planned SMTP/device settings chup chaap khatam ho jati thin.
     * Success message ab batata hai ke secondary copy se kya restore hua / kya
     * nahi. BACKUP_SECONDARY_PATH unset ho to koi secondary copy nahi hoti —
     * message yeh kehta hai, aur operator woh teen paths apni off-server copy se haath se wapas laata hai.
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
     * Jo restore operator ne confirmation prompt par CANCEL kiya woh
     * na success hai na failure — woh cancellation hai, aur audit log
     * mein usi tarah likhna hai (Review P1-11: purana code cancel path
     * se SUCCESS return karta tha, is liye handle() ne 'backup.restored'
     * log kiya, jab ke restore hua hi nahi tha). Exit code 2 = cancelled.
     */
    public const CANCELLED = 2;

    /**
     * Restore chalata hai aur natija audit-log karta hai: SUCCESS par
     * 'backup.restored', cancel par 'backup.restore_cancelled', failure par
     * 'backup.restore_failed'. runRestore() ko call karta hai. Return karta
     * hai runRestore() ka exit code (SUCCESS, FAILURE ya CANCELLED = 2).
     */
    public function handle(): int
    {
        // IT fix (Role Testing): restore ki success AUR failure dono audit-log
        // hoti hain, BackupDatabase wala hi wrapper pattern — runRestore() ka
        // har return path cover hota hai. Best-effort: audit fail ho jaye to bhi
        // asal restore ka natija nahi chhupata.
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
     * Backup file dhoondta hai aur driver ke hisaab se restore karta hai:
     * sqlite ke liye restoreSqlite(), pgsql ke liye restorePostgres().
     * handle() se call hota hai. File na mile ya driver support na kare
     * to FAILURE return karta hai.
     */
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

        // Encrypted backup (2026-12-05): detect the encrypted header
        // and decrypt to a temporary file FIRST — every verify +
        // restore step below then works on the plaintext temp file,
        // exactly like a plaintext backup. The temp file is deleted
        // in the finally below, whatever the outcome. Decryption
        // failure (missing/wrong BACKUP_ENCRYPTION_KEY, corrupt
        // file) fails here, BEFORE the live database is touched.
        $decryptedTemp = null;
        if (BackupEncryption::isEncrypted($path)) {
            try {
                $decryptedTemp = $this->decryptToTemp($path, (string) $driver);
                $this->info('Encrypted backup detected — decrypted for verification (temporary file, deleted after the restore).');
            } catch (\Throwable $e) {
                $this->error('Encrypted backup could not be decrypted: '.$e->getMessage().' — check BACKUP_ENCRYPTION_KEY in .env. Nothing was changed.');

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
     * storage/app/backups (same extension the driver expects —
     * .sqlite / .sql — so the verify + restore steps below accept
     * it). Returns the temp path. Throws when decryption fails.
     */
    protected function decryptToTemp(string $path, string $driver): string
    {
        $ext = $driver === 'pgsql' ? 'sql' : 'sqlite';
        $temp = storage_path('app/backups').DIRECTORY_SEPARATOR.'decrypt-'.Str::random(12).'.'.$ext;
        BackupEncryption::decryptFile($path, $temp);

        return $temp;
    }

    /**
     * Encrypt a file in place when BACKUP_ENCRYPTION_KEY is set
     * (pre-restore safety dumps). Returns the '.enc' path, or the
     * original path when the key is unset / encryption failed —
     * the safety copy is kept either way, and the failure is
     * warned about, never silent.
     */
    protected function maybeEncryptFile(string $path): string
    {
        if (! BackupEncryption::enabled()) {
            $this->warn('BACKUP_ENCRYPTION_KEY is not set — the pre-restore safety copy is stored UNENCRYPTED. Set it in .env to encrypt safety copies too (see DEPLOY.md §4).');

            return $path;
        }
        try {
            $encrypted = BackupEncryption::encryptFile($path);
            @unlink($path);

            return $encrypted;
        } catch (\Throwable $e) {
            $this->warn('Pre-restore safety copy encryption FAILED ('.$e->getMessage().') — keeping the plaintext safety copy.');
            @unlink($path.'.enc');

            return $path;
        }
    }

    /**
     * SQLite restore: backup file verify karta hai, operator se confirm
     * karta hai, WAL checkpoint karke current database ki safety copy
     * banata hai, phir file replace karta hai aur restored file ko dobara
     * verify karta hai. runRestore() se call hota hai. Return karta hai
     * SUCCESS, FAILURE ya CANCELLED (operator ne mana kar diya ho).
     */
    protected function restoreSqlite(string $path): int
    {
        $live = config('database.connections.sqlite.database');
        if (! $live) {
            $this->error('SQLite database is not configured.');

            return self::FAILURE;
        }

        // 1. Pehle backup verify karo — live database ko chhune se PEHLE.
        if ($error = $this->verifySqliteFile($path)) {
            $this->error('Backup file failed verification — nothing was changed: ' . $error);

            return self::FAILURE;
        }

        // 2. Pehle CONFIRM karo (Round 5 fix, Technical P2-3): purani tartib
        // mein safety copy poochne se PEHLE ban jati thi — cancel kiya hua
        // restore bhi pre-restore copy chhor jata tha (aur WAL checkpoint bhi
        // chal chuka hota tha), is liye "cancel" ka koi side-effect nahi hona
        // chahiye tha magar tha. Safety-copy ka filename yahan banaya jata hai
        // taa ke prompt us ka naam le sake, lekin operator ke haan kehne se pehle kuch copy nahi hota.
        $stamp = now()->format('Y-m-d-His-u').'-'.Str::random(6);
        // Round 6 (Panel Round 5, IT FAIL): safety copy pehle live database
        // ke paas rehti thi (database/database.sqlite.pre-restore-<stamp>),
        // jahan retention ki koi glob us ko dekhti hi nahi thi — copies
        // hamesha ke liye jama hoti rehti thin. Ab woh storage/app/backups/
        // mein rehti hai, jahan BackupDatabase us ko prune karta hai (aakhri
        // 3 rakhta hai). Copy ab bhi saada SQLite file hai aur is se restore
        // ho sakti hai: php artisan backup:restore
        // database.sqlite.pre-restore-<stamp> --force
        $safetyDir = storage_path('app/backups');
        if (! is_dir($safetyDir)) {
            mkdir($safetyDir, 0755, true);
        }
        $safety = $safetyDir . DIRECTORY_SEPARATOR . 'database.sqlite.pre-restore-' . $stamp;
        if (! $this->option('force') && ! $this->confirm("Restore {$path} over the live database? The current database will be saved as " . basename($safety) . '.')) {
            $this->info('Restore cancelled — live database untouched, no safety copy taken.');

            return self::CANCELLED;
        }

        // 3. Current database ki safety copy (kabhi andha restore nahi).
        // Round 5 P1 #14: PEHLE WAL checkpoint karo — jo punches abhi
        // -wal file mein hain woh sirf .sqlite file ki copy mein nahi
        // aayen ge. PRAGMA wal_checkpoint(TRUNCATE) WAL ko main file mein
        // flush kar deta hai (best effort: agar fail ho jaye to bhi -wal/-shm
        // files saath copy ho jati hain, is liye
        // safety copy phir bhi poori rehti hai).
        try {
            $livePdo = new \PDO('sqlite:' . $live);
            $livePdo->exec('PRAGMA wal_checkpoint(TRUNCATE)');
        } catch (\Throwable $e) {
            $this->warn('WAL checkpoint did not run (' . $e->getMessage() . ') — copying -wal/-shm files with the safety copy instead.');
        }
        if (is_file($live) && ! copy($live, $safety)) {
            $this->error('Could not make a pre-restore safety copy of the live database — aborting.');

            return self::FAILURE;
        }
        foreach (['-wal', '-shm'] as $suffix) {
            if (is_file($live . $suffix)) {
                @copy($live . $suffix, $safety . $suffix);
            }
        }

        // 4. Replace. -wal/-shm files PURANI database file ki hain aur
        // khatam karni hain, warna restored file purani WAL data ke
        // saath parhi jayegi.
        @unlink($live . '-wal');
        @unlink($live . '-shm');
        if (! copy($path, $live)) {
            $this->error('Restore copy failed — the safety copy is at: ' . $safety);

            return self::FAILURE;
        }

        // 5. Restored file ko verify karo, phir report karo.
        if ($error = $this->verifySqliteFile($live)) {
            $this->error('Restored database failed verification: ' . $error . ' — the pre-restore copy is at: ' . $safety);

            return self::FAILURE;
        }

        $this->info('Database restored from: ' . basename($path));
        $this->info('Pre-restore safety copy: ' . $safety);
        $this->reportSecondaryRestore($this->restoreSecondaryExtras());
        $this->info('Now run: php artisan migrate --force  (then check the dashboard counts).');

        return self::SUCCESS;
    }

    /**
     * PostgreSQL restore: --force ke baghair mana karta hai, .sql file ko
     * content se verify karta hai (aur `\connect` wali ghalat database ko
     * rokta hai), live database ka pg_dump safety backup leta hai, phir
     * psql --single-transaction se restore karta hai. runRestore() se call
     * hota hai. Return karta hai SUCCESS ya FAILURE.
     */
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

        // Round 4 P0 #12: backup file ko live database ko chhune se PEHLE
        // verify karo — khaali ya adhoori .sql kabhi live data par restore
        // nahi honi chahiye.
        if (filesize($path) === 0) {
            $this->error('Backup file is empty (0 bytes) — nothing was restored.');

            return self::FAILURE;
        }
        // Item 14: sirf filesize nahi, CONTENT verify karo — adhoora dump
        // jis mein bytes hon woh warna live data ko aadhe restore se
        // overwrite kar dega.
        if ($error = $this->verifyPgDumpFile($path)) {
            $this->error('Backup file failed content verification — nothing was restored: '.$error);

            return self::FAILURE;
        }
        // Round 5 fix (Technical P2-3): dump mein `\connect <dbname>`
        // line ho sakti hai (pg_dump --create, ya haath se bana dump).
        // psql us ko maan kar US database
        // mein restore kar dega — ghalat
        // database — jab ke yeh command configured wale par success
        // batayegi. Jab dump kisi aur database ka naam le to mana karo.
        if ($error = $this->checkDumpConnectDatabase($path, (string) ($conn['database'] ?? ''))) {
            $this->error('Backup file failed verification — nothing was restored: '.$error);

            return self::FAILURE;
        }

        // Round 4 P0 #12: live database ka PRE-RESTORE SAFETY BACKUP
        // (pg_dump, backup:database jaisa hi). Agar restore beech mein
        // fail ho jaye to live data is file se wapas aa sakta hai —
        // is ke baghair fail hua restore data loss ban sakta hai.
        $stamp = now()->format('Y-m-d-His-u').'-'.Str::random(6);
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
        // Encryption at rest (2026-12-05): the safety dump is a
        // backup file too — encrypt it like a nightly backup when
        // BACKUP_ENCRYPTION_KEY is set. backup:restore decrypts
        // it by name exactly like any other encrypted backup, so
        // the "restore it with" message below stays correct.
        $safety = $this->maybeEncryptFile($safety);
        $this->info('Pre-restore safety backup: ' . basename($safety));

        // Password sirf child process ke liye PGPASSWORD environment
        // variable se — kabhi command line par nahi, kabhi hard-code
        // nahi, kabhi log nahi.
        $env = array_merge($_SERVER, ['PGPASSWORD' => (string) ($conn['password'] ?? '')]);
        // --single-transaction: poora restore EK transaction mein chalta
        // hai — agar beech mein fail ho jaye to KUCH apply nahi hota aur
        // database aadha-restored nahi rehta.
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
        $this->reportSecondaryRestore($this->restoreSecondaryExtras());
        $this->info('Now run: php artisan migrate --force  (then check the dashboard counts).');

        return self::SUCCESS;
    }

    /**
     * Master Report 10 P1-4: backup
     * extras ko secondary location se WAPAS
     * copy karta hai (BackupDatabase::copySecondaryExtras() ka ulta).
     * Profile photos wapas storage/app/public/profile-photos/ mein jati
     * hain (jo files hain woh secondary copy se overwrite ho jati hain —
     * secondary copy hi backed-up state
     * hai, database file ki tarah), aur
     * dono settings JSONs wapas storage/app/ mein jati hain. Report deta
     * hai ke kya restore hua aur kya nahi, taa ke operator ko andaza na
     * lagana pare: ['restored' => [...], 'missing' => [...], 'note' =>
     * ?string]. Secondary copy ka na milna restore ki failure NAHI hai —
     * database restore ho chuka hota hai — lekin us ko zor se bataya
     * jata hai, kabhi chup chaap nahi. Jab BACKUP_SECONDARY_PATH unset
     * ho to koi secondary copy hoti hi nahi; note yeh kehta hai.
     */
    protected function restoreSecondaryExtras(): array
    {
        $report = ['restored' => [], 'missing' => [], 'note' => null];
        $secondary = config('app.backup_secondary_path');
        if (! $secondary) {
            $report['note'] = 'No secondary backup location is configured (BACKUP_SECONDARY_PATH is unset) — profile photos and settings were NOT restored from a secondary copy. Restore storage/app/public/profile-photos/, storage/app/email-settings.json and storage/app/device-settings.json by hand from your off-server copy if you have one.';

            return $report;
        }

        $secondaryDir = rtrim((string) $secondary, DIRECTORY_SEPARATOR);

        $photosDir = $secondaryDir.DIRECTORY_SEPARATOR.'profile-photos';
        if (is_dir($photosDir)) {
            $targetDir = storage_path('app/public/profile-photos');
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
                    $report['missing'][] = $name.' (secondary copy exists at '.$source.' but could not be copied — check permissions)';
                }
            } else {
                $report['missing'][] = $name.' (no '.$name.' in '.$secondaryDir.')';
            }
        }

        return $report;
    }

    /** restoreSecondaryExtras() ki report print karta hai. */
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
     * Diye gaye connection ka pg_dump $path mein chalata hai. pg_dump ka
     * exit code return karta hai (0 = ok). Password sirf PGPASSWORD env se.
     */
    protected function pgDump(array $conn, string $path): int
    {
        $env = array_merge($_SERVER, ['PGPASSWORD' => (string) ($conn['password'] ?? '')]);
        // Round 5 P0 #5: --clean --if-exists — safety dump khud bhi bhari
        // hui database par restore honi chahiye.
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
        // Item 14: pre-restore safety dump sirf tab kaam aata hai jab woh
        // poora ho — us ka content bhi verify karo (BackupDatabase jaisa hi
        // footer check), sirf exit code + filesize nahi.
        if ($error = $this->verifyPgDumpFile($path)) {
            $this->error('Pre-restore safety pg_dump failed content verification: '.$error);
            @unlink($path);

            return 1;
        }

        return 0;
    }

    /**
     * Verify a pg_dump plain-format (.sql) file by CONTENT.
     * Delegates to BackupDatabase::verifyPgDumpFile() — the SAME rule
     * backup:database uses — so restore can never drift from backup
     * again: the dump-complete footer must be present AND a CREATE
     * TABLE / COPY entry must exist for EVERY app table in the
     * shared 18-table list (BackupDatabase::appTableNames()), streamed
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
     * Round 5 fix (Technical P2-3): pg_dump file `\connect <dbname>`
     * line se shuru ho sakti hai (pg_dump --create, ya kisi aur database
     * se liya gaya dump). psql us ko maan kar US database mein restore
     * karta hai, command line wale mein nahi. Error string return karta
     * hai jab dump $expectedDatabase se alag database ka naam le, ya
     * null jab koi \connect line na ho / woh match karti ho.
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
            return 'dump connects to database "'.$dumpDb.'" (\\connect) but this connection uses "'.$expectedDatabase.'" — restoring would write into the wrong database. Restore it against "'.$dumpDb.'" instead, or re-dump without --create.';
        }

        return null;
    }

    /**
     * SQLite file ko PRAGMA integrity_check se verify karta hai. Error
     * string return karta hai, ya null jab file sehatmand ho.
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
            // Round 5 fix (Technical P2-3): integrity + size se sirf yeh
            // pata chalta hai ke file theek SQLite file hai — KHAALI database
            // (koi table nahi) dono pass kar leta hai, aur us ko restore karna live data mita dega. Is liye app ki tables asal mein
            // file mein honi chahiye.
            // Fix (2026-12-05): the check used to hardcode only 6
            // tables here while BackupDatabase checks 18 — a backup
            // that lost devices, shifts, departments, overtime or
            // encashment data still passed as "complete". It now calls
            // BackupDatabase::missingAppTables(), the SAME shared
            // 18-table list backup:database uses, so the two commands
            // can never drift apart again. The PDO connection is
            // closed before that call re-opens the file.
            $pdo = null;
            $missing = BackupDatabase::missingAppTables($path);
            if ($missing !== []) {
                return 'file is missing app tables: '.implode(', ', $missing).' — not a complete attendance database.';
            }
        } catch (\Throwable $e) {
            return 'verification failed: ' . $e->getMessage();
        }

        return null;
    }
}
