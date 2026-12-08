<?php

namespace App\Http\Controllers;

use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Services\BackupEncryption;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class BackupController extends Controller
{
    /**
     * NEW (Team 4, role dashboards): IT had NO way to see backups from
     * the app at all - backup:database was console-only + a nightly
     * scheduler. The IT dashboard links here.
     *
     * Read-only list + download. NO delete route (retention - keep last
     * 7 - is owned by BackupDatabase::handle, so a misclick can never
     * wipe the only backup). Downloads are audit-logged: a full DB dump
     * leaving the server must leave a trail.
     */
    public function index()
    {
        Gate::authorize('manage-backups');

        // R19 (red-team 2026-12-09): IT list dekh sakta hai lekin
        // download nahi - use poora backup naam bhi nahi dikhana.
        // Sirf download karne wale (admin) ko asal naam milta hai;
        // baaqi ko masked naam + size + date. Naam mein timestamp
        // aur random part hota hai, jo enumerate nahi hona chahiye.
        $canDownload = Gate::allows('manage-backup-files');

        // Security fix (Haroon, 2026-12-06 - D4): UI pehle 'local'
        // disk ka backups/ folder padhti thi (storage/app/private/
        // backups) jabke command storage/app/backups mein likhta
        // hai - list hamesha khaali thi. Ab 'backups' disk par
        // seedha wohi folder padha jata hai jahan command likhta hai.
        $files = Storage::disk('backups')->files();
        $backups = [];
        foreach (array_reverse($files) as $file) {
            $name = basename($file);
            $backups[] = [
                'name' => $name,
                'display_name' => $canDownload ? $name : self::maskedBackupName($name),
                'size' => Storage::disk('backups')->size($file),
                'modified' => Carbon::createFromTimestamp(Storage::disk('backups')->lastModified($file)),
            ];
        }

        // R12 (red-team 2026-12-09): "Backup queued" jhoot tha -
        // page ab queue ki asal halat aur aakhri backup ka nateeja
        // dikhata hai, taake admin ko pata chale backup bana ya nahi.
        return view('backups.index', [
            'backups' => $backups,
            'canDownload' => $canDownload,
            'backupKeySet' => BackupEncryption::enabled(),
            'queueStatus' => $this->queueStatus(),
            'lastBackup' => AuditLog::whereIn('action', ['backup.completed', 'backup.failed'])
                ->latest('id')->first(),
        ]);
    }

    /**
     * R19: backup naam mask karo - sirf 'backup-' prefix aur
     * extension dikhao, beech ka timestamp/random part chhupao.
     * Yeh sirf display ke liye hai - download/restore mein asal
     * naam hi use hota hai (aur woh sirf admin kar sakta hai).
     */
    protected static function maskedBackupName(string $name): string
    {
        if (! str_starts_with($name, 'backup-')) {
            return 'backup-........';
        }
        $ext = str_contains($name, '.') ? '.'.substr($name, (int) strrpos($name, '.') + 1) : '';

        return 'backup-........'.$ext;
    }

    /**
     * R17: strict allowlist - sirf plain file naam, koi slash,
     * backslash, NUL ya dot-dot nahi. Jo is se na guzre woh 404
     * hai, kabhi 500 nahi - Storage call se pehle check hota hai.
     * Yeh sirf naam ki shakal check karta hai, file ka wajood
     * alag se check hota hai (exists) - dono zaroori hain.
     */
    protected function validBackupFileName(string $file): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9._-]+$/', $file)
            && ! str_contains($file, '..');
    }

    /**
     * R12: queue ki asal halat - kitne backup jobs wait kar rahe
     * hain, aur kitne 10 minute se zyada se wait kar rahe hain
     * (worker band hone ki nishani). Sync driver par koi queue
     * nahi hoti - backup foran chalta hai. Jobs table na ho ya
     * query fail ho to khaali halat wapas - page kabhi is wajah
     * se 500 nahi hota, status sirf 'unknown' dikhata hai.
     */
    protected function queueStatus(): array
    {
        $driver = (string) config('queue.default');
        $status = ['driver' => $driver, 'pending' => 0, 'stale' => 0, 'known' => $driver === 'sync'];

        if ($driver === 'sync') {
            return $status;
        }

        try {
            if (! Schema::hasTable('jobs')) {
                return $status;
            }
            $pending = DB::table('jobs')
                ->where('payload', 'like', '%backup:database%')
                ->whereNull('reserved_at')
                ->get(['available_at']);
            $status['known'] = true;
            $status['pending'] = $pending->count();
            $status['stale'] = $pending->filter(
                fn ($job) => (int) $job->available_at < now()->subMinutes(10)->timestamp
            )->count();
        } catch (\Throwable) {
            // Status na milna page ko nahi torna chahiye.
        }

        return $status;
    }

    public function download(string $file)
    {
        // Security fix (Haroon, 2026-12-06 - D3): poora database
        // dump sirf Admin/super_admin download kar sakta hai - IT
        // list dekh sakta hai (manage-backups), dump nahi.
        Gate::authorize('manage-backup-files');

        // R17: pehle naam ki shakal check - crafted naam (slash,
        // backslash, NUL) yahin 404 hota hai, Storage call tak
        // pahunchta hi nahi, is liye 500 bhi nahi aata.
        if (! $this->validBackupFileName($file) || ! Storage::disk('backups')->exists($file)) {
            abort(404);
        }

        $name = $file;

        AuditLog::record('backup.downloaded', null, null, ['file' => $name]);

        return Storage::disk('backups')->download($name);
    }

    /**
     * Restore confirm page (GET) - flow fix (2026-12-08).
     *
     * Yeh page restore ki tasdeeq ke liye hai, restore khud NAHI
     * karta - asal darkhwast restore() mein banti hai. Password
     * confirm is GET par lagta hai, taake confirm ke baad intended()
     * GET-redirect isi page par aaye (POST par 405 nahi). Form
     * yahin se POST karta hai, aur POST par middleware dobara
     * chalta hai - seedha POST karne wala bhi confirm ke baghair
     * aage nahi ja sakta.
     */
    public function confirmRestore(string $file)
    {
        // Sirf Admin/super_admin - wahi gate jo restore() mein
        // hai (IT list dekh sakta hai, restore ki darkhwast nahi).
        Gate::authorize('manage-backup-files');

        // R17: pehle naam ki shakal check (download wala comment dekho).
        if (! $this->validBackupFileName($file) || ! Storage::disk('backups')->exists($file)) {
            abort(404);
        }

        $name = $file;

        return view('backups.confirm-restore', ['file' => $name]);
    }

    /**
     * Restore from the UI (Role Test Admin/IT): runs backup:restore
     * --force on the selected file. The command itself verifies the
     * backup first and takes a pre-restore safety copy of the live
     * database, so a bad file or a misclick cannot silently destroy
     * data - but this still OVERWRITES the live database, so the view
     * asks for confirmation first and the result is audit-logged.
     */
    public function restore(string $file)
    {
        // Security fix (Haroon, 2026-12-06 - D3): restore ki
        // darkhwast bhi sirf Admin/super_admin bhej sakta hai -
        // IT nahi. Darkhwast ke baad bhi kuch restore nahi hota
        // jab tak doosra admin approve na kare (maker-checker).
        Gate::authorize('manage-backup-files');

        // R17: pehle naam ki shakal check (download wala comment dekho).
        if (! $this->validBackupFileName($file) || ! Storage::disk('backups')->exists($file)) {
            abort(404);
        }

        $name = $file;

        // Maker-checker (Haroon, 2026-12-06, Phase 3): restoring
        // OVERWRITES the live database, so it needs a SECOND
        // admin's approval. This only FILES the request - nothing
        // is restored here. The second admin approves it in the
        // queue, and the restore runs then (ApprovalExecutor,
        // same Artisan call as below used to do). The
        // password.confirm middleware already ran before this
        // controller (the requester confirmed their password).
        ApprovalRequest::request(
            'backup.restore',
            auth()->user(),
            'Restore database from backup file '.$name,
            ['file' => $name],
            null,
            null
        );

        return redirect()->route('approvals.index')
            ->with('success', 'Restore sent for a second admin.');
    }

    /**
     * Run backup:database NOW from the UI (Admin fix, role testing
     * 2026-12-03 - backups were CLI-only with no nav link and no
     * run-now button). Same command the 02:00 schedule runs, same
     * retention (last 7). The result is audit-logged either way - a
     * failed on-demand backup must leave a trail, same as a failed
     * nightly one.
     */
    public function run()
    {
        Gate::authorize('manage-backups');

        // R12 (red-team 2026-12-09): key ke baghair queue karna
        // jhoota waada tha - job queue mein baithi rehti, aur
        // backup:database key ke baghair likhta hi nahi. Is liye
        // queue karne se PEHLE key check: unset ho to foran loud
        // refuse, koi job queue nahi hoti, koi "queued" message
        // nahi. Yeh sirf UI ki pehli parat hai - command khud bhi
        // key ke baghair refuse karta hai (D1), dono zaroori hain.
        if (! BackupEncryption::enabled()) {
            AuditLog::record('backup.failed', null, null, [
                'trigger' => 'manual run from backups page',
                'error' => 'BACKUP_ENCRYPTION_KEY is not set',
                'note' => 'Refused before queueing - a queued backup would have failed, so nothing was queued.',
            ]);

            return redirect()->route('backups.index')
                ->withErrors(['backup' => 'Backup REFUSED: BACKUP_ENCRYPTION_KEY is not set. Set the key first (see DEPLOY.md section 4), then run again. No backup was queued.']);
        }

        // P2-23: BackupDatabase::handle() is the SOLE audit logger for a
        // backup run - it logs backup.completed / backup.failed for
        // every exit code. This controller used to log the SAME event
        // again, so one manual run left two identical audit entries.
        // The controller logs NOTHING on the normal paths below; it
        // only logs when Artisan::call itself THROWS (the command never
        // ran, so its wrapper could not log anything).
        // Item 20: a slow pg_dump must NOT run synchronously inside
        // the web request (HTTP timeout, no progress). The backup is
        // DISPATCHED to the queue instead (Artisan::queue) - the
        // command itself audit-logs backup.completed / backup.failed
        // when it runs, so this controller still logs nothing on the
        // normal path. Honest warning included: if no queue worker is
        // running, the job just sits queued - check the backups list.
        // When the queue driver is 'sync' there is no worker to hand
        // off to, so it runs synchronously and says so.
        // Security audit Q12 (2026-12-08): sync path rakha gaya hai,
        // refuse NAHI kiya - laptop par koi queue worker nahi chalta,
        // is liye sync hi manual backup ka rasta hai. Yeh path ab
        // bounded hai: backup:database ke andar pg_dump Symfony
        // Process se 600 second timeout ke saath chalta hai, is liye
        // web request hamesha ke liye latakti NAHI. Server par
        // QUEUE_CONNECTION=database hai aur worker chalta hai, is
        // liye wahan yeh branch aati hi NAHI.
        if (config('queue.default') === 'sync') {
            try {
                $exitCode = Artisan::call('backup:database');
            } catch (\Throwable $e) {
                AuditLog::record('backup.failed', null, null, [
                    'trigger' => 'manual run from backups page',
                    'error' => $e->getMessage(),
                    'note' => 'Artisan call threw before the command could run/log - this is the only audit entry for this attempt.',
                ]);

                return redirect()->route('backups.index')
                    ->withErrors(['backup' => 'Backup FAILED: ' . $e->getMessage()]);
            }

            if ($exitCode !== 0) {
                return redirect()->route('backups.index')
                    ->withErrors(['backup' => 'Backup FAILED (exit code ' . $exitCode . '). Check the logs and try again - no backup was kept.']);
            }

            return redirect()->route('backups.index')
                ->with('success', 'Backup completed. The new backup is listed below.');
        }

        try {
            Artisan::queue('backup:database');
        } catch (\Throwable $e) {
            AuditLog::record('backup.failed', null, null, [
                'trigger' => 'manual run from backups page',
                'error' => $e->getMessage(),
                'note' => 'Queue dispatch threw before the command could run/log - this is the only audit entry for this attempt.',
            ]);

            return redirect()->route('backups.index')
                ->withErrors(['backup' => 'Backup could not be queued: ' . $e->getMessage()]);
        }

        return redirect()->route('backups.index')
            ->with('success', 'Backup queued - check the queue status on this page. If it stays waiting, the queue worker is down and no backup exists yet.');
    }
}
