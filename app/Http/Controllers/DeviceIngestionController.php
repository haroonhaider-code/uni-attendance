<?php

namespace App\Http\Controllers;

use App\Jobs\IngestDevicePunches;
use App\Models\AuditLog;
use App\Models\Device;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DeviceIngestionController extends Controller
{
    /**
     * Ingestion status page (STUB — Admin fix, role testing 2026-12-03).
     * Shows the device config, last_seen_at and the honest stub state:
     * no punch has ever been pulled from any device by this app.
     */
    public function status(Device $device)
    {
        Gate::authorize('manage-devices');

        return view('devices.ingestion-status', ['device' => $device]);
    }

    /**
     * Request an ingestion run (STUB).
     * Only queues IngestDevicePunches, whose handle() logs
     * "ingestion not yet live — on-site K40 Pro test pending" and writes
     * nothing. No punches are read, no rows are created, no fake data is
     * produced and last_seen_at is NOT touched. The request itself is
     * audit-logged so the stub use is visible.
     *
     * P2-25: the old code reported "Ingestion requested" as a success
     * the moment the job was dispatched — even if no queue worker will
     * ever run it. On the `database` queue (the default, config/
     * queue.php) a job sits in the `jobs` table until a worker
     * (`php artisan queue:work`) picks it up, so "requested" is NOT
     * "done". The message now says honestly that the job is QUEUED
     * and a worker must be running, and it reports how many jobs are
     * waiting — including a warning when jobs have been waiting so
     * long that no worker appears to be running at all. (On the
     * `sync` queue the stub runs immediately instead, and the message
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
                // has picked anything up — the queue is not being
                // worked. (available_at is a Unix timestamp.)
                $staleJobs = (int) DB::table('jobs')
                    ->where('available_at', '<', now()->subMinutes(10)->timestamp)
                    ->count();
            } catch (\Throwable $e) {
                // No jobs table (fresh install / different connection):
                // do not guess — say the queue state is unknown.
                $pendingJobs = null;
                $staleJobs = null;
            }
        }

        AuditLog::record('device.ingestion_requested', $device, null, [
            'status' => 'stub — ingestion not yet live',
            'queue_connection' => $queueConnection,
            'pending_jobs' => $pendingJobs,
            'stale_jobs_over_10_min' => $staleJobs,
            'worker_warning' => ($staleJobs ?? 0) > 0,
            'note' => 'Ingestion job queued (stub only). On-site K40 Pro test pending; no punches read, no data written.',
        ]);

        if ($queueConnection === 'sync') {
            $message = 'Ingestion job ran immediately (sync queue) — STUB ONLY: no punches were read. Ingestion is not yet live; the on-site K40 Pro test is still pending.';
        } elseif ($pendingJobs === null) {
            $message = 'Ingestion job queued (STUB ONLY: no punches were read) — the queue state could not be checked, so make sure a queue worker (php artisan queue:work) is running. Ingestion is not yet live; the on-site K40 Pro test is still pending.';
        } elseif (($staleJobs ?? 0) > 0) {
            $message = 'Ingestion job queued — STUB ONLY: no punches were read. WARNING: ' . $staleJobs . ' job(s) have been waiting over 10 minutes, so no queue worker appears to be running — start `php artisan queue:work` or this job will sit unprocessed (' . $pendingJobs . ' job(s) waiting). Ingestion is not yet live; the on-site K40 Pro test is still pending.';
        } else {
            $message = 'Ingestion job queued (' . $pendingJobs . ' job(s) waiting) — STUB ONLY: no punches were read. A queue worker (php artisan queue:work) must be running to process it. Ingestion is not yet live; the on-site K40 Pro test is still pending.';
        }

        return redirect()->route('devices.ingestion-status', $device)
            ->with('success', $message);
    }
}
