<?php

namespace App\Http\Controllers;

use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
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

        // Security fix (Haroon, 2026-12-06 - D4): UI pehle 'local'
        // disk ka backups/ folder padhti thi (storage/app/private/
        // backups) jabke command storage/app/backups mein likhta
        // hai - list hamesha khaali thi. Ab 'backups' disk par
        // seedha wohi folder padha jata hai jahan command likhta hai.
        $files = Storage::disk('backups')->files();
        $backups = [];
        foreach (array_reverse($files) as $file) {
            $backups[] = [
                'name' => basename($file),
                'size' => Storage::disk('backups')->size($file),
                'modified' => Carbon::createFromTimestamp(Storage::disk('backups')->lastModified($file)),
            ];
        }

        return view('backups.index', ['backups' => $backups]);
    }

    public function download(string $file)
    {
        // Security fix (Haroon, 2026-12-06 - D3): poora database
        // dump sirf Admin/super_admin download kar sakta hai - IT
        // list dekh sakta hai (manage-backups), dump nahi.
        Gate::authorize('manage-backup-files');

        // No path traversal: only a plain file name inside the
        // backups disk (storage/app/backups - D4, 2026-12-06).
        $name = basename($file);
        if ($name !== $file || ! Storage::disk('backups')->exists($name)) {
            abort(404);
        }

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

        $name = basename($file);
        if ($name !== $file || ! Storage::disk('backups')->exists($name)) {
            abort(404);
        }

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

        $name = basename($file);
        if ($name !== $file || ! Storage::disk('backups')->exists($name)) {
            abort(404);
        }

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
            ->with('success', 'Backup queued - it runs on the queue worker.');
    }
}
