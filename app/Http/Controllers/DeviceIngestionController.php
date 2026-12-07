<?php

namespace App\Http\Controllers;

use App\Jobs\IngestDevicePunches;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\DeviceIngestionLog;
use App\Services\DeviceSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DeviceIngestionController extends Controller
{
    /**
     * Ingestion status page (ADMS live since 2026-12-06 for push
     * devices; SDK pull still a stub).
     *
     * Shows the device config, last_seen_at, the ADMS server address
     * the device must be pointed at, and the recent ingestion log -
     * what arrived from this device and what happened to each line.
     * last_seen_at changes only after a real device contact (an
     * ADMS push or heartbeat), never after a config test.
     */
    public function status(Device $device)
    {
        Gate::authorize('manage-devices');

        return view('devices.ingestion-status', [
            'device' => $device,
            'admsServerUrl' => DeviceSettings::admsServerUrl(),
            'punchWindowMinutes' => DeviceSettings::punchWindowMinutes(),
            'recentLogs' => DeviceIngestionLog::where('device_id', $device->id)
                ->latest()
                ->take(20)
                ->get(),
        ]);
    }

    /**
     * Request an ingestion run.
     *
     * For an ADMS-push device there is nothing to pull - punches
     * arrive on their own at POST /iclock/cdata, so the queued job
     * just records that and returns. For an SDK-pull device the job
     * is the pull attempt (still a stub: no SDK library is installed
     * in this environment, and the job logs that honestly instead of
     * faking a contact). Either way the request itself is
     * audit-logged so the use is visible.
     *
     * P2-25: the old code reported "Ingestion requested" as a success
     * the moment the job was dispatched - even if no queue worker will
     * ever run it. On the `database` queue (the default, config/
     * queue.php) a job sits in the `jobs` table until a worker
     * (`php artisan queue:work`) picks it up, so "requested" is NOT
     * "done". The message now says honestly that the job is QUEUED
     * and a worker must be running, and it reports how many jobs are
     * waiting - including a warning when jobs have been waiting so
     * long that no worker appears to be running at all. (On the
     * `sync` queue the job runs immediately instead, and the message
     * says so.)
     */
    public function ingest(Device $device)
    {
        Gate::authorize('manage-devices');

        $queueConnection = (string) config('queue.default', 'database');
        IngestDevicePunches::dispatch($device->id);

        $pendingJobs = null;
        $staleJobs = null;
        if ($queueConnection === 'database') {
            try {
                $pendingJobs = (int) DB::table('jobs')->count();
                // A job waiting more than 10 minutes means no worker
                // has picked anything up - the queue is not being
                // worked. (available_at is a Unix timestamp.)
                $staleJobs = (int) DB::table('jobs')
                    ->where('available_at', '<', now()->subMinutes(10)->timestamp)
                    ->count();
            } catch (\Throwable $e) {
                // No jobs table (fresh install / different connection):
                // do not guess - say the queue state is unknown.
                $pendingJobs = null;
                $staleJobs = null;
            }
        }

        // ADMS-push device ke liye button ka matlab: job queue hui,
        // lekin punch tabhi aayegi jab device khud push kare - yeh
        // button punch nahi mangwata. SDK device ke liye job hi pull
        // ki koshish hai (abhi stub: SDK library nahi hai).
        $pushNote = $device->connection_type === 'adms_push'
            ? 'This is an ADMS-push device: punches arrive when the device pushes them to /iclock/cdata - this button does not fetch punches.'
            : 'SDK pull is a stub in this environment (no ZKTeco SDK library installed) - the job will log that honestly and read no punches.';

        AuditLog::record('device.ingestion_requested', $device, null, [
            'status' => 'ingestion requested',
            'connection_type' => $device->connection_type,
            'queue_connection' => $queueConnection,
            'pending_jobs' => $pendingJobs,
            'stale_jobs_over_10_min' => $staleJobs,
            'worker_warning' => ($staleJobs ?? 0) > 0,
            'note' => $pushNote,
        ]);

        if ($queueConnection === 'sync') {
            $message = 'Ingestion job ran immediately (sync queue). ' . $pushNote;
        } elseif ($pendingJobs === null) {
            $message = 'Ingestion job queued - the queue state could not be checked, so make sure a queue worker (php artisan queue:work) is running. ' . $pushNote;
        } elseif (($staleJobs ?? 0) > 0) {
            $message = 'Ingestion job queued - WARNING: ' . $staleJobs . ' job(s) have been waiting over 10 minutes, so no queue worker appears to be running - start `php artisan queue:work` or this job will sit unprocessed (' . $pendingJobs . ' job(s) waiting). ' . $pushNote;
        } else {
            $message = 'Ingestion job queued (' . $pendingJobs . ' job(s) waiting). ' . $pushNote;
        }

        return redirect()->route('devices.ingestion-status', $device)
            ->with('success', $message);
    }
}
