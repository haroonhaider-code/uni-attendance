<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Support\Carbon;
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
}
