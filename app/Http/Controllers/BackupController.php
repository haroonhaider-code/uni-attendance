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

        try {
            $exitCode = Artisan::call('backup:database');
        } catch (\Throwable $e) {
            AuditLog::record('backup.failed', null, null, [
                'trigger' => 'manual run from backups page',
                'error' => $e->getMessage(),
            ]);

            return redirect()->route('backups.index')
                ->withErrors(['backup' => 'Backup FAILED: ' . $e->getMessage()]);
        }

        if ($exitCode !== 0) {
            AuditLog::record('backup.failed', null, null, [
                'trigger' => 'manual run from backups page',
                'exit_code' => $exitCode,
                'output' => trim(Artisan::output()),
            ]);

            return redirect()->route('backups.index')
                ->withErrors(['backup' => 'Backup FAILED (exit code ' . $exitCode . '). Check the logs and try again — no backup was kept.']);
        }

        AuditLog::record('backup.completed', null, null, [
            'trigger' => 'manual run from backups page',
            'output' => trim(Artisan::output()),
        ]);

        return redirect()->route('backups.index')
            ->with('success', 'Backup completed — the new backup is listed below.');
    }
}
