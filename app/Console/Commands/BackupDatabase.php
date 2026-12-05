<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\AuditLog;
use App\Services\BackupEncryption;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Database backup command — backup:database (roz raat 02:00 scheduler
 * se, aur Backups page se haath se bhi). Database ki copy
 * storage/app/backups mein banata hai; backup:restore isi ki file
 * istemal karti hai.
 */
class BackupDatabase extends Command
{
    protected $signature = 'backup:database';

    protected $description = 'Back up the attendance database to storage/app/backups (keeps the last 7 backups, last 3 pre-restore safety files).';

    /**
     * Database backup — backup:database command (roz raat 02:00 scheduler
     * se chalti hai, aur Backups page se haath se bhi chal sakti hai).
     * Database ki copy storage/app/backups mein banata hai; restore ke liye backup:restore command isi ki file istemal karti hai.
     *
     * Round 6 scope note (updated Master Report 8 P1-16): yeh command backup file mein sirf DATABASE dalti hai. Profile photos aur
     * planned settings (email-settings.json, device-settings.json) us file mein NAHI hain — lekin BACKUP_SECONDARY_PATH set ho to woh
     * secondary location par database backup ke saath copy ho jati hain
     * (copySecondaryExtras()), taa ke fresh disk par restore un ko wapas
     * la sake. Unset ho to un ko haath se off-server copy karo (dekhein
     * DEPLOY.md §4), warna fresh disk par restore se har photo aur planned settings khatam ho jayengi.
     *
     * Encryption at rest (2026-12-05): when BACKUP_ENCRYPTION_KEY is
     * set, the finished backup file is encrypted (AES-256-CBC,
     * BackupEncryption) and stored as backup-<stamp>.sqlite.enc /
     * .sql.enc — the secondary copy gets the encrypted file too.
     * backup:restore detects + decrypts it. When the key is unset
     * the backup stays plaintext and the run warns loudly.
     */

    public function handle(): int
    {
        // Round 5 fix (Technical P2-4): do backups kabhi ek saath nahi
        // chalni chahiye — raat 02:00 wala schedule aur haath se UI run
        // (ya do haath se runs) warna wohi stamp file likhte aur ek
        // doosre ki output prune kar dete. Poore run ke liye 1 ghante ka
        // overlap lock rehta hai; agar woh pehle se laga ho to ZOR SE FAIL
        // karo (aur audit karo), chup chaap chalane ke bajaye. Agar lock
        // store khud kharab ho (masalan test database mein cache_locks
        // table nahi), to warn karo aur aage badho — missing lock ki wajah
        // se achhi backup ko reported failure nahi banana.
        $lock = null;
        try {
            $lock = Cache::lock('backup-database-running', 3600);
            if (! $lock->acquire()) {
                $this->error('Another backup is already running — refusing to start a second one. If no backup is actually running, the stale lock expires after 1 hour.');
                try {
                    AuditLog::record('backup.failed', null, null, ['driver' => config('database.default'), 'result' => 'failure', 'reason' => 'overlap lock held — another backup already running']);
                } catch (\Throwable $e) {
                    $this->warn('Backup audit log could not be written: '.$e->getMessage());
                }

                return self::FAILURE;
            }
        } catch (\Throwable $e) {
            $this->warn('Backup overlap lock unavailable ('.$e->getMessage().') — continuing without it.');
            $lock = null;
        }

        try {
            return $this->handleLocked();
        } finally {
            $lock?->release();
        }
    }

    /**
     * Backup chalata hai aur natija audit-log karta hai: runBackup() ka
     * exit code SUCCESS ho to 'backup.completed', warna 'backup.failed'.
     * handle() se call hota hai (overlap lock ke andar). Audit fail ho
     * jaye to bhi asal backup ka natija nahi badalta — sirf warning.
     * Return karta hai runBackup() ka exit code (SUCCESS ya FAILURE).
     */
    protected function handleLocked(): int
    {
        // IT fix (Role Testing): backup ki success AUR failure dono audit-log
        // hoti hain. runBackup() ka har return path is wrapper se cover hota
        // hai, is liye koi failure bina log ke nahi guzar sakti. Audit logging
        // best-effort hai (try/catch): kharab audit table kabhi achhi backup
        // ko reported failure nahi banani chahiye, aur na asal backup failure ko chhupana chahiye.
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

    /**
     * Asal backup ka kaam: driver (sqlite ya pgsql) ke hisaab se backup
     * file banata hai, us ko verify karta hai (integrity + size + tables),
     * secondary copy bhejta hai aur purani files prune karta hai.
     * handleLocked() se call hota hai. Return karta hai SUCCESS jab backup
     * file theek ban jaye, warna FAILURE (kharab file delete kar di jati hai).
     */
    protected function runBackup(): int
    {
        $dir = storage_path('app/backups');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        // Round 5 fix (Technical P2-1): stamp sirf second tak tha (Y-m-d-His) —
        // ek hi second mein shuru hui do backups (02:00 schedule + haath se UI
        // run, ya do jaldi haath se runs) WOHI filename likhti thin aur doosri
        // pehli ko chup chaap overwrite kar
        // deti thi. Microseconds + random suffix
        // se collision taqreeban namumkin hai; timestamp prefix phir bhi waqt ke
        // hisaab se sort hota hai, taa ke retention pruning chale.
        $stamp = now()->format('Y-m-d-His-u').'-'.Str::random(6);
        $driver = config('database.default');
        $path = null;

        if ($driver === 'sqlite') {
            $source = config('database.connections.sqlite.database');
            // Live-test fix (2026-12-04, LeaveBusinessLogicTest #4):
            // test suite IN-MEMORY SQLite database par chalti hai
            // (phpunit.xml: DB_DATABASE=:memory:) — disk par koi file nahi
            // hoti, is liye is_file($source) false hota tha aur har backup run
            // exit code 1 se fail hota tha. ':memory:' asal, kaam karne wala
            // database hai: us ki backup logical copy se banti hai (schema +
            // rows ek nayi file mein — neeche backupMemoryDatabase()) bajaye
            // VACUUM INTO / file copy ke. VACUUM INTO test ki khuli transaction
            // ke andar chal hi nahi sakta ("cannot VACUUM from within a
            // transaction"), aur copy karne ke liye koi file nahi hoti — logical
            // copy usi connection se parhti hai, is
            // liye transaction ke andar bhi chalti hai.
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
            // VACUUM INTO app chalte hue bhi consistent snapshot leta hai
            // (Panel Round 2, P2 #1: live SQLite/WAL file ki saada copy()
            // corrupt ho sakti hai). Saada copy sirf tab jab VACUUM INTO
            // available na ho — aur neeche integrity check phir bhi us
            // natije par chalta hai.
            $ok = false;
            try {
                DB::connection('sqlite')->statement('VACUUM INTO ?', [$path]);
                $ok = is_file($path) && filesize($path) > 0;
            } catch (\Throwable $e) {
                $ok = false;
            }
            if (! $ok) {
                // Round 4 P0 #11: saada-copy fallback SUCCESS report NAHI karna
                // chahiye jab WAL data miss ho sakta ho. Live SQLite database
                // jis ki -wal file ho us mein un-checkpointed pages WAL mein
                // hote hain — saada copy() integrity_check pass kar sakti hai
                // magar woh rows chup chaap miss kar sakti hai. Is liye: agar
                // -wal file ho aur sqlite3 CLI na ho (koi WAL-aware .backup
                // available nahi), to zor se FAIL karo bajaye succeed ke. Agar
                // CLI ho to us ka WAL-aware `.backup` istemal karo.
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
                    $this->error('SQLite backup FAILED: VACUUM INTO unavailable and a -wal file exists (' . basename($source) . '-wal) with sqlite3 CLI absent — a plain copy could miss WAL data. Install the sqlite3 CLI (or checkpoint the WAL first), then re-run. No backup was kept.');
                    @unlink($path);

                    return self::FAILURE;
                }
                if (! $ok) {
                    if (! @copy($source, $path) || ! is_file($path) || filesize($path) === 0) {
                        $this->error('SQLite backup failed (VACUUM INTO and copy both failed).');
                        @unlink($path);

                        return self::FAILURE;
                    }
                    $this->warn('VACUUM INTO unavailable — backup was taken with a plain file copy (no -wal file was present, so no WAL data could be missed). Verify it with a restore test.');
                }
            }
            } // end file-database branch (VACUUM INTO / copy fallback)
            // Backup file par khud integrity check (kabhi aisi file par
            // bharosa nahi karna jo kholi hi na gayi ho).
            try {
                $check = new \PDO('sqlite:'.$path);
                $result = $check->query('PRAGMA integrity_check')->fetchColumn();
                if ($result !== 'ok') {
                    $this->error('Backup integrity check failed: '.(string) $result);
                    @unlink($path);

                    return self::FAILURE;
                }
                // Size check: asal SQLite file kam se kam ek page (kuch KB)
                // ki hoti hai; shak ki had tak chhoti file poori backup
                // nahi hai, chahe integrity_check pass kar gayi ho.
                if (filesize($path) < 512) {
                    $this->error('Backup failed size check: file is only ' . filesize($path) . ' bytes — not a complete database.');
                    @unlink($path);

                    return self::FAILURE;
                }
                // Round 5 fix (Technical P2-1): integrity + size se sirf yeh
                // pata chalta hai ke file theek SQLite file hai — KHAALI
                // database (koi table nahi) dono pass kar leta hai. Verify karo
                // ke backup mein asal mein app ki tables hain; jo backup un
                // ko kho chuka ho woh zor se fail ho, bajaye is ke ke list mein
                // restorable dikhe. Sirf tab skip hota hai jab SOURCE khud
                // mein koi table nahi hai (waqai khaali database —
                // dekhein backupMemoryDatabase()).
                if ($this->sourceHasTables()) {
                    $missing = $this->missingAppTables($path);
                    if ($missing !== []) {
                        $this->error('Backup content check failed: the backup is missing app tables: '.implode(', ', $missing).' — not a complete database. No backup was kept.');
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
            // Password sirf child process ke liye PGPASSWORD environment
            // variable se — kabhi command line par nahi, kabhi hard-code
            // nahi, kabhi log nahi. Woh config se aata hai (.env mein DB_PASSWORD).
            $env = array_merge($_SERVER, ['PGPASSWORD' => (string) ($conn['password'] ?? '')]);
            // Round 5 P0 #5: --clean --if-exists taa ke yeh dump BHARI HUI
            // live database par restore ho sake — is ke baghair pehla CREATE
            // TABLE "relation already exists" keh kar fail hota hai aur
            // restore kabhi kamyab nahi hota (dekhein RestoreDatabase).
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
                $this->error('Could not start pg_dump.');

                return self::FAILURE;
            }
            fclose($pipes[0]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $code = proc_close($proc);
            if ($code !== 0 || ! is_file($path)) {
                // P1 Perf: fail hua pg_dump peeche AADHI .sql file chhor jata
                // hai — us ko delete karo, warna agla restore aisi truncated
                // dump utha sakta hai jo backup lagti hai.
                @unlink($path);
                $this->error('pg_dump failed: ' . trim((string) $stderr) . ' (partial backup file removed)');

                return self::FAILURE;
            }
            // Round 5 (Panel Round 4, P2 note): SQLite path file size check
            // karta tha, pgsql path nahi karta tha — khaali/truncated .sql
            // backup nahi hai.
            if (filesize($path) === 0) {
                $this->error('pg_dump produced an empty file — not a valid backup.');
                @unlink($path);

                return self::FAILURE;
            }
            // Item 14: sirf exit code + filesize nahi, CONTENT verify karo —
            // adhoora magar khaali-nahi dump pehle pass ho jata tha. Asal
            // pg_dump plain-format file ke end par dump-complete footer hota
            // hai aur us mein kam se kam ek table definition hoti hai.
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
        // set (BackupEncryption — dedicated key, NOT APP_KEY). The
        // encrypt step runs AFTER all verification above, so a bad
        // backup is never encrypted and kept — verification always
        // sees the plaintext. The secondary copy below then copies
        // the ENCRYPTED file, and pruning globs ('backup-*') match
        // the '.enc' name the same way. When the key is unset the
        // backup stays plaintext and the run warns loudly instead
        // of failing — a backup must never be lost over a missing
        // key (see DEPLOY.md §4 for the key setup). Encrypted
        // backups restore with `php artisan backup:restore` exactly
        // like plaintext ones (RestoreDatabase detects + decrypts).
        if ($path) {
            $encrypted = $this->maybeEncryptBackup($path);
            if ($encrypted !== null) {
                $path = $encrypted;
            }
        }

        // Fix (Panel P1, off-site copy): when BACKUP_SECONDARY_PATH is set
        // in .env, copy the finished backup there too (a second disk, a
        // mounted backup share, a USB path — whatever the university
        // provides; no cloud service is invented here). Optional: when
        // unset, backups stay local-only as before. A failed copy is
        // reported but does not fail the local backup.
        // Fix (Panel P1, off-site copy): BACKUP_SECONDARY_PATH .env mein
        // set ho to finished backup wahan bhi copy karo (doosri disk, mounted
        // backup share, USB path — university jo de; yahan koi cloud service
        // nahi banayi gayi). Optional: unset ho to backups pehle ki tarah
        // sirf local rehte hain. Copy fail ho to report karo, lekin local
        // backup fail nahi hoti.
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
                $this->warn('Off-site copy FAILED (local backup is still valid): could not copy to ' . $secondaryPath . ' — check BACKUP_SECONDARY_PATH.');
            }
            // Master Report 8 P1-16: sirf database file poori backup nahi
            // hai — profile photos aur planned settings JSONs database ke
            // bahar rehte hain. Secondary path set ho to un ko bhi wahan
            // copy karo, database backup ke paas, warna fresh disk par restore
            // se har photo aur planned SMTP/device
            // settings khatam ho jayengi.
            $this->copySecondaryExtras($secondaryDir);
        }

        // Master Report 10: SECONDARY copy ki retention LOCAL jaisi hi hai —
        // is fix se pehle secondary database copies hamesha jama hoti rehti
        // thin (sirf local directory kabhi prune hoti thi), is liye backup
        // share bhar jata tha. Secondary location mein profile photos /
        // settings JSONs CURRENT set hain,
        // versions nahi — un ko yahan kabhi
        // prune nahi kiya jata (un ko prune karna photo ki akeli copy
        // delete kar dega). DEPLOY.md §4 mein wohi numbers hain.
        $secondaryDir = config('app.backup_secondary_path');
        if ($secondaryDir && is_dir((string) $secondaryDir)) {
            $secondaryDir = rtrim((string) $secondaryDir, DIRECTORY_SEPARATOR);
            $this->pruneOldFiles(glob($secondaryDir.DIRECTORY_SEPARATOR.'backup-*') ?: [], 7);
            $this->pruneOldFiles(glob($secondaryDir.DIRECTORY_SEPARATOR.'pre-restore-*') ?: [], 3);
            $this->pruneOldFiles(glob($secondaryDir.DIRECTORY_SEPARATOR.'database.sqlite.pre-restore-*') ?: [], 3);
        }

        // Retention (Round 6, Panel Round 5 IT FAIL): backup-* aur pre-restore-*
        // ab ALAG ALAG gine jate hain. Pehle 7 ka combined count tha, jis mein
        // pre-restore safety files asal nightly backup ki jagah kha leti thin —
        // restore wale hafte mein asal backups nikal sakti thin. Aakhri 7 nightly
        // backups, aakhri 3 pre-restore safety dumps, aur aakhri 3 SQLite
        // pre-restore safety copies rakho
        // (RestoreDatabase woh isi directory mein
        // likhta hai, Round 6 se). DEPLOY.md mein wohi numbers hain.
        $this->pruneOldFiles(glob($dir . DIRECTORY_SEPARATOR . 'backup-*') ?: [], 7);
        $this->pruneOldFiles(glob($dir . DIRECTORY_SEPARATOR . 'pre-restore-*') ?: [], 3);
        $this->pruneOldFiles(glob($dir . DIRECTORY_SEPARATOR . 'database.sqlite.pre-restore-*') ?: [], 3);
        // P2-24: LEGACY sweep — Round 6 se pehle SQLite safety copy live
        // database ke paas rehti thi (database/database.sqlite.pre-restore-<stamp>),
        // jahan retention ki koi glob us ko dekhti hi nahi thi. Nayi copies
        // storage/app/backups mein jati hain (upar sweep hui), lekin database/
        // mein us move se pehle ki koi copy reh gayi ho to woh phir bhi hamesha
        // jama hoti rehti. Us directory ko bhi sweep karo (aakhri 3 rakho,
        // nayi location jaisi hi); -wal/-shm sidecars un ke saath jate hain.
        $this->pruneOldFiles(glob(database_path('database.sqlite.pre-restore-*')) ?: [], 3);

        $this->info('Database backup saved: ' . basename((string) $path));

        return self::SUCCESS;
    }

    /**
     * Round 5 fix (Technical P2-1): kya LIVE source database mein koi
     * user tables hain? Waqai khaali database (migrations se pehle fresh
     * :memory:) mein verify karne ke liye kuch nahi hota — us ki backup
     * sirf integrity + size se check hoti hai. Asal database mein tables
     * hain, aur phir backup mein app ki tables honi chahiye (missingAppTables()).
     */
    protected function sourceHasTables(): bool
    {
        try {
            return (int) DB::connection('sqlite')->getPdo()->query(
                "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"
            )->fetchColumn() > 0;
        } catch (\Throwable $e) {
            // Agar source ko gina hi nahi ja sakta to us verify par backup
            // ko mat roko jo chal hi nahi sakti — integrity + size upar
            // chal chuke hain.
            return false;
        }
    }

    /**
     * Round 8 fix (Panel): app tables ki woh AKELI shared list jo backup
     * mein ZAROOR honi chahiye — missingAppTables() (SQLite) aur
     * missingPgDumpTables() (PostgreSQL) dono isi ko istemal karte hain,
     * taa ke dono drivers phir kabhi alag na ho jayen. Jo backup table
     * kho chuka ho woh koi backup na hone se bura hai — woh us waqt tak
     * restorable dikhta hai jab tak us ki zaroorat na pare.
     * Public static so RestoreDatabase verifies
     * against this SAME list (never a second hardcoded copy).
     */
    public static function appTableNames(): array
    {
        // Master Report 8 P2: check pehle sirf 6 tables cover karta tha —
        // jo backup devices, shifts, departments, overtime ya encashment
        // data kho chuka ho woh phir bhi "complete" pass ho jata tha. Ab
        // har app table list mein hai, is liye khoi hui table backup ko fail kar deti hai.
        return ['migrations', 'users', 'employees', 'departments', 'shifts', 'devices', 'leaves', 'leave_balances', 'leave_encashments', 'leave_encashment_settings', 'attendance_punches', 'holidays', 'punch_correction_requests', 'shift_change_requests', 'overtime_approvals', 'auto_checkout_settings', 'audit_logs', 'notifications'];
    }

    /**
     * Round 5 fix (Technical P2-1): app ki woh tables jo backup mein
     * ZAROOR honi chahiye. Backup file mein jo naam missing hain woh
     * return karta hai (khaali array = poori). Jo backup integrity_check
     * pass kar le magar table kho de woh koi backup na hone se buri hai —
     * woh us waqt tak restorable dikhti hai jab tak us ki zaroorat na pare.
     * Public static so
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
     * IN-MEMORY SQLite database ki logical backup (disk par copy karne
     * ke liye koi file nahi, aur VACUUM INTO transaction ke andar mana
     * hai): schema (tables, indexes, triggers, views) copy karo aur phir
     * har row, ek ek table, doosri PDO connection se nayi SQLite file
     * mein dalo. Reads live connection se hote hain, is liye yeh tab bhi
     * chalti hai jab test suite apni transaction kholi hui rakhe. True
     * return karta hai jab khaali-nahi file ban jaye; driver branch ke
     * baad wali shared integrity + size checks natije par phir bhi chalti hain.
     */
    protected function backupMemoryDatabase(string $path): bool
    {
        try {
            $source = DB::connection('sqlite')->getPdo();
            $dest = new \PDO('sqlite:'.$path);
            $dest->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
            $dest->exec('PRAGMA foreign_keys = OFF');
            // Schema, pass 1: pehle tables, phir indexes (index us ki table
            // banne se pehle nahi ban sakta).
            // Round 5 fix (Technical P2-1): triggers aur views pehle yahin
            // bante the, rows dalne se PEHLE — neeche row copy ke doran kisi
            // table par trigger FIRE ho jata tha (aur view aisi table ko
            // dekh sakta tha jis ki rows abhi aayi hi nahi thin). Triggers/views
            // pass 3 mein bante hain, rows ke BAAD, taa ke copy khud kabhi
            // trigger na chalaye.
            $objects = $source->query(
                "SELECT type, name, sql FROM sqlite_master WHERE sql IS NOT NULL AND name NOT LIKE 'sqlite_%' ".
                "AND type IN ('table', 'index') ".
                "ORDER BY CASE type WHEN 'table' THEN 0 WHEN 'index' THEN 1 ELSE 2 END"
            )->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($objects as $obj) {
                $dest->exec($obj['sql']);
            }
            // Rows, ek ek table.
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
            // Schema, pass 3: pehle views, phir triggers (trigger body
            // view se SELECT kar sakta hai, is liye views pehle honi chahiye).
            $objects = $source->query(
                "SELECT type, name, sql FROM sqlite_master WHERE sql IS NOT NULL AND name NOT LIKE 'sqlite_%' ".
                "AND type IN ('view', 'trigger') ".
                "ORDER BY CASE type WHEN 'view' THEN 0 WHEN 'trigger' THEN 1 ELSE 2 END"
            )->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($objects as $obj) {
                $dest->exec($obj['sql']);
            }
            // Round 5 fix (Technical P2-1): KHAALI source database (koi
            // table nahi — migrations se pehle fresh :memory:) pehle 0-byte
            // file banata tha, is liye backupMemoryDatabase() false return
            // karta tha aur poori backup exit 1 se fail ho jati thi, jab ke
            // backup karne ke liye kuch tha hi nahi. Ek throwaway table ka
            // CREATE + DROP SQLite ko file header likhne par majboor karta
            // hai, jis se valid >0-byte (khaali magar
            // khulne wali) database file banti hai.
            if ($tables === []) {
                $dest->exec('CREATE TABLE __backup_empty_marker__ (id INTEGER)');
                $dest->exec('DROP TABLE __backup_empty_marker__');
            }
            // Autoincrement counters, taa ke restore ke baad ids wahin se
            // aage badhen jahan live database ne chhora tha.
            $hasSeq = (bool) $source->query(
                "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'sqlite_sequence'"
            )->fetchColumn();
            if ($hasSeq) {
                foreach ($source->query('SELECT * FROM sqlite_sequence')->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                    $dest->prepare('INSERT OR REPLACE INTO sqlite_sequence (name, seq) VALUES (?, ?)')
                        ->execute([$row['name'], $row['seq']]);
                }
            }
            $dest = null;

            return is_file($path) && filesize($path) > 0;
        } catch (\Throwable $e) {
            $this->error('In-memory SQLite backup failed: '.$e->getMessage());
            // Round 5 fix (Technical P2-2): unlink karne se PEHLE destination
            // PDO band karo — khula handle kuch systems par file lock rakhta
            // hai, is liye fail hui (aadhi) file unlink se bach jati thi aur
            // baad mein backup ke tor par uthayi ja sakti thi.
            $dest = null;
            @unlink($path);

            return false;
        }
    }

    /**
     * pg_dump plain-format (.sql) file ko CONTENT se verify karta hai: us
     * ke end par pg_dump footer hona chahiye aur HAR app table ki CREATE
     * TABLE / COPY entry honi chahiye (SQLite check wali hi list —
     * appTableNames()). Adhoora dump khaali-nahi size aur zero exit code
     * rakh sakta hai, aur footer bhi rakh sakta hai, jab ke aakhri tables
     * kho jayen — purana check (footer + pehle 64 KB mein ek CREATE TABLE)
     * aise dump ko complete maan leta tha. Error string return karta hai,
     * ya null jab file poori lagti hai.
     * Public static so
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
            return 'missing the pg_dump footer ("PostgreSQL database dump complete") — the dump looks truncated.';
        }
        $missing = self::missingPgDumpTables($path);
        if ($missing === null) {
            return 'file could not be read.';
        }
        if ($missing !== []) {
            return 'pg_dump is missing table(s): '.implode(', ', $missing).' — the dump is incomplete (a truncated dump can keep the footer and a non-zero size while losing tables).';
        }

        return null;
    }

    /**
     * Round 8 fix (Panel): missingAppTables() ka PostgreSQL twin — woh app
     * tables return karta hai jin ki pg_dump file mein koi CREATE TABLE /
     * COPY entry nahi hai (khaali array = poori, null = na parhi ja sake).
     * File line by line stream hoti hai, kabhi poori memory mein nahi aati,
     * is liye bari production dump bhi safe verify hoti hai. pg_dump plain
     * format `CREATE TABLE public.<table> (` likhta hai (aur khaali table ke
     * liye bhi `COPY public.<table> ...` line), is liye dono mein se koi bhi
     * line saabit karti hai ke table dump hua tha.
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
     * Master Report 8 P1-16: woh non-database files jo restore ko chahiye,
     * secondary (off-server) location par copy karo, database backup ke paas:
     * har profile photo, planned email settings aur device settings. Koi extra
     * copy fail ho jaye to report karo, lekin local backup kabhi fail nahi hoti
     * (database off-site copy wala hi rule). Photos ek ek file copy hoti hain
     * (sirf profile-photos/ directory, kabhi poora public disk nahi); dono JSON
     * files sirf tab copy hoti hain jab woh hon. BACKUP_SECONDARY_PATH unset
     * ho to yahan kuch nahi chalta — operator
     * storage/app/public/profile-photos/
     * aur dono JSON files haath se off-server
     * copy karta hai (dekhein DEPLOY.md §4).
     */
    protected function copySecondaryExtras(string $secondaryDir): void
    {
        $photosDir = storage_path('app/public/profile-photos');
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
            $this->info('Off-site copy: no profile photos directory yet — nothing to copy.');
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
     * encrypt NEVER deletes the good plaintext backup — the
     * backup is kept and the failure is warned about loudly.
     */
    protected function maybeEncryptBackup(string $path): ?string
    {
        if (! BackupEncryption::enabled()) {
            $this->warn('BACKUP_ENCRYPTION_KEY is not set — this backup is stored UNENCRYPTED. Set it in .env to encrypt backups at rest (see DEPLOY.md §4).');

            return null;
        }
        try {
            $encrypted = BackupEncryption::encryptFile($path);
            @unlink($path);
            $this->info('Backup encrypted at rest (AES-256-CBC): '.basename($encrypted));

            return $encrypted;
        } catch (\Throwable $e) {
            $this->warn('Backup encryption FAILED ('.$e->getMessage().') — keeping the plaintext backup (local backup is still valid). Fix BACKUP_ENCRYPTION_KEY and re-run to get an encrypted copy.');
            @unlink($path.'.enc');

            return null;
        }
    }

    /**
     * Ek set ki sab se nayi $keep files ke ilawa sab delete karta hai
     * (filenames waqt ke hisaab se sort hote hain: backup-YYYY-MM-DD-HHMMSS-
     * microseconds-random, pre-restore stamps). Prune ki hui SQLite safety
     * copy ka purana -wal/-shm sidecar bhi saath delete karta hai.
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
