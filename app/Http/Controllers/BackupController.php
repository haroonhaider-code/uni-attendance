<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class BackupController extends Controller
{
    /**
     * NEW (Team 4, role dashboards): IT had NO way to see backups from
     * the app at all — backup:database was console-only + a nightly
     * scheduler. The IT dashboard links here.
     *
     * Read-only list + download. NO delete route (retention — keep last
     * 7 — is owned by BackupDatabase::handle, so a misclick can never
     * wipe the only backup). Downloads are audit-logged: a full DB dump
     * leaving the server must leave a trail.
     */
    public function index()
    {
        Gate::authorize('manage-backups');

        $files = Storage::disk('local')->files('backups');
        $backups = [];
        foreach (array_reverse($files) as $file) {
            $backups[] = [
                'name' => basename($file),
                'size' => Storage::disk('local')->size($file),
                'modified' => Carbon::createFromTimestamp(Storage::disk('local')->lastModified($file)),
            ];
        }

        return view('backups.index', ['backups' => $backups]);
    }

    public function download(string $file)
    {
        Gate::authorize('manage-backups');

        // No path traversal: only a plain file name inside backups/.
        $name = basename($file);
        if ($name !== $file || ! Storage::disk('local')->exists('backups/' . $name)) {
            abort(404);
        }

        AuditLog::record('backup.downloaded', null, null, ['file' => $name]);

        return Storage::disk('local')->download('backups/' . $name);
    }

    /**
     * Restore from the UI (Role Test Admin/IT): runs backup:restore
     * --force on the selected file. The command itself verifies the
     * backup first and takes a pre-restore safety copy of the live
     * database, so a bad file or a misclick cannot silently destroy
     * data — but this still OVERWRITES the live database, so the view
     * asks for confirmation first and the result is audit-logged.
     */
    public function restore(string $file)
    {
        Gate::authorize('manage-backups');

        $name = basename($file);
        if ($name !== $file || ! Storage::disk('local')->exists('backups/' . $name)) {
            abort(404);
        }

        // Item 8: RestoreDatabase::handle() is the SOLE audit logger
        // for a restore (backup.restored / backup.restore_failed /
        // backup.restore_cancelled for every exit code) — the same
        // dedup already done for run() (P2-23). This controller used
        // to log the SAME event again, so one UI restore left two
        // identical audit entries. It logs NOTHING on the normal
        // paths below; only when Artisan::call / Artisan::queue itself
        // THROWS (the command never ran, so its wrapper could not log
        // anything).
        // Round 5 fix (Team 3 P1-1 / Technical P2-3): a restore ran
        // SYNCHRONOUSLY inside the web request — the SQLite file was
        // being replaced while the request (and every other open
        // connection) still held it, and a slow/large restore hit the
        // web timeout mid-swap. A restore now runs on the queue exactly
        // like run() already does: Artisan::queue() when a worker
        // exists, synchronous only when the queue driver is 'sync'
        // (with an explicit restart warning, because open sessions
        // still point at the old database file).
        if (config('queue.default') === 'sync') {
            try {
                $exitCode = Artisan::call('backup:restore', ['file' => $name, '--force' => true]);
            } catch (\Throwable $e) {
                AuditLog::record('backup.restore_failed', null, null, [
                    'trigger' => 'restore from backups page',
                    'file' => $name,
                    'error' => $e->getMessage(),
                    'note' => 'Artisan call threw before the command could run/log — this is the only audit entry for this attempt.',
                ]);

                return redirect()->route('backups.index')
                    ->withErrors(['backup' => 'Restore FAILED: ' . $e->getMessage()]);
            }

            if ($exitCode !== 0) {
                return redirect()->route('backups.index')
                    ->withErrors(['backup' => 'Restore FAILED (exit code ' . $exitCode . '). The live database was not changed — check the logs.']);
            }

            return redirect()->route('backups.index')
                ->with('success', 'Database restored from ' . $name . '. RESTART the app (php artisan serve / php-fpm) before using it — open sessions still point at the old database file. (Queue driver is "sync", so this restore ran in the request itself.) Run `php artisan migrate --force` if prompted, then check the dashboard counts.');
        }

        try {
            Artisan::queue('backup:restore', ['file' => $name, '--force' => true]);
        } catch (\Throwable $e) {
            AuditLog::record('backup.restore_failed', null, null, [
                'trigger' => 'restore from backups page',
                'file' => $name,
                'error' => $e->getMessage(),
                'note' => 'Queue dispatch threw before the command could run/log — this is the only audit entry for this attempt.',
            ]);

            return redirect()->route('backups.index')
                ->withErrors(['backup' => 'Restore could not be queued: ' . $e->getMessage()]);
        }

        return redirect()->route('backups.index')
            ->with('success', 'Restore of ' . $name . ' queued — it runs on the queue worker. Check the audit log for completion (backup.restored / backup.restore_failed), then RESTART the app (php artisan serve / php-fpm) before using it. If nothing appears in the audit log within a few minutes, the queue worker is not running — start it with `php artisan queue:work` (see DEPLOY.md).');
    }

    /**
     * Run backup:database NOW from the UI (Admin fix, role testing
     * 2026-12-03 — backups were CLI-only with no nav link and no
     * run-now button). Same command the 02:00 schedule runs, same
     * retention (last 7). The result is audit-logged either way — a
     * failed on-demand backup must leave a trail, same as a failed
     * nightly one.
     */
    public function run()
    {
        Gate::authorize('manage-backups');

        // P2-23: BackupDatabase::handle() is the SOLE audit logger for a
        // backup run — it logs backup.completed / backup.failed for
        // every exit code. This controller used to log the SAME event
        // again, so one manual run left two identical audit entries.
        // The controller logs NOTHING on the normal paths below; it
        // only logs when Artisan::call itself THROWS (the command never
        // ran, so its wrapper could not log anything).
        // Item 20: a slow pg_dump must NOT run synchronously inside
        // the web request (HTTP timeout, no progress). The backup is
        // DISPATCHED to the queue instead (Artisan::queue) — the
        // command itself audit-logs backup.completed / backup.failed
        // when it runs, so this controller still logs nothing on the
        // normal path. Honest warning included: if no queue worker is
        // running, the job just sits queued — check the backups list.
        // When the queue driver is 'sync' there is no worker to hand
        // off to, so it runs synchronously and says so.
        if (config('queue.default') === 'sync') {
            try {
                $exitCode = Artisan::call('backup:database');
            } catch (\Throwable $e) {
                AuditLog::record('backup.failed', null, null, [
                    'trigger' => 'manual run from backups page',
                    'error' => $e->getMessage(),
                    'note' => 'Artisan call threw before the command could run/log — this is the only audit entry for this attempt.',
                ]);

                return redirect()->route('backups.index')
                    ->withErrors(['backup' => 'Backup FAILED: ' . $e->getMessage()]);
            }

            if ($exitCode !== 0) {
                return redirect()->route('backups.index')
                    ->withErrors(['backup' => 'Backup FAILED (exit code ' . $exitCode . '). Check the logs and try again — no backup was kept.']);
            }

            return redirect()->route('backups.index')
                ->with('success', 'Backup completed — the new backup is listed below. (Queue driver is "sync", so this backup ran in the request itself.)');
        }

        try {
            Artisan::queue('backup:database');
        } catch (\Throwable $e) {
            AuditLog::record('backup.failed', null, null, [
                'trigger' => 'manual run from backups page',
                'error' => $e->getMessage(),
                'note' => 'Queue dispatch threw before the command could run/log — this is the only audit entry for this attempt.',
            ]);

            return redirect()->route('backups.index')
                ->withErrors(['backup' => 'Backup could not be queued: ' . $e->getMessage()]);
        }

        return redirect()->route('backups.index')
            ->with('success', 'Backup queued — it runs on the queue worker (a slow pg_dump no longer blocks this page). If no new backup appears in the list within a few minutes, the queue worker is not running — start it with `php artisan queue:work` (see DEPLOY.md).');
    }
}
