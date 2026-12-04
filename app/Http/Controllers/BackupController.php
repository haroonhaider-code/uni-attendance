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

        try {
            $exitCode = Artisan::call('backup:restore', ['file' => $name, '--force' => true]);
        } catch (\Throwable $e) {
            AuditLog::record('backup.restore_failed', null, null, [
                'trigger' => 'restore from backups page',
                'file' => $name,
                'error' => $e->getMessage(),
            ]);

            return redirect()->route('backups.index')
                ->withErrors(['backup' => 'Restore FAILED: ' . $e->getMessage()]);
        }

        if ($exitCode !== 0) {
            AuditLog::record('backup.restore_failed', null, null, [
                'trigger' => 'restore from backups page',
                'file' => $name,
                'exit_code' => $exitCode,
                'output' => trim(Artisan::output()),
            ]);

            return redirect()->route('backups.index')
                ->withErrors(['backup' => 'Restore FAILED (exit code ' . $exitCode . '). The live database was not changed — check the logs.']);
        }

        AuditLog::record('backup.restored', null, null, [
            'trigger' => 'restore from backups page',
            'file' => $name,
            'output' => trim(Artisan::output()),
        ]);

        return redirect()->route('backups.index')
            ->with('success', 'Database restored from ' . $name . '. Run `php artisan migrate --force` if prompted, then check the dashboard counts.');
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
            ->with('success', 'Backup completed — the new backup is listed below.');
    }
}
