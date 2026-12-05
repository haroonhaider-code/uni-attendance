<?php
// STUB: ADMS ingestion abhi sirf log karta hai, koi punch accept nahi hoti.
namespace App\Http\Controllers;

use App\Jobs\IngestDevicePunches;
use App\Models\AuditLog;
use App\Models\Device;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
/**
 * STUB: ADMS ingestion abhi sirf log karta hai, koi punch accept nahi hoti.
 * Device ki ingestion status dikhane aur ingestion run mangwane ka controller.
 */
class DeviceIngestionController extends Controller
{
    /**
     * Ingestion status page dikhata hai (STUB — Admin fix, role testing 2026-12-03).
     * Device ki config, last_seen_at aur saaf stub haalat dikhata hai:
     * is app ne kisi device se kabhi koi punch nahi nikala.
     */
    public function status(Device $device)
    {
        Gate::authorize('manage-devices');

        return view('devices.ingestion-status', ['device' => $device]);
    }

    /**
     * Ingestion run mangwata hai (STUB).
     * Sirf IngestDevicePunches job queue karta hai, jiska handle() sirf
     * "ingestion not yet live — on-site K40 Pro test pending" log karta hai
     * aur kuch nahi likhta. Koi punch nahi parhi jati, koi row nahi banti,
     * koi fake data nahi banta aur last_seen_at ko haath nahi lagaya jata.
     * Yeh darkhwast khud audit hoti hai, taake stub ka istemal nazar aaye.
     * STUB ka matlab: yeh button dabaane se koi asli punch nahi aata.
     *
     * Purana code job dispatch hote hi "Ingestion requested" ko kamyabi keh kar
     * dikhata tha — chahe koi queue worker kabhi chalaye hi na. `database`
     * queue (default, config/queue.php) par job `jobs` table mein pari rehti hai
     * jab tak worker (`php artisan queue:work`) usay uthaye na, is liye
     * "requested" ka matlab "done" nahi hai. Message ab saaf kehta hai ke job
     * QUEUED hai aur worker chalna lazmi hai; yeh batata bhi hai ke kitni jobs
     * intezar mein hain — aur warning deta hai jab jobs itni der se ruki hon
     * ke lagta hai koi worker chal hi nahi raha. (`sync` queue par stub
     * foran chalta hai, aur message mein yeh saaf bataya jata hai.)
     * On-site K40 Pro test ke baad hi asli ingestion aayegi.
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
                // 10 minute se zyada ruki hui job ka matlab hai koi worker
                // kuch utha hi nahi raha — queue par kaam nahi ho raha. (available_at Unix timestamp hota hai.)
                // Yeh warning is liye hai taake pata chale worker band hai.
                $staleJobs = (int) DB::table('jobs')
                    ->where('available_at', '<', now()->subMinutes(10)->timestamp)
                    ->count();
            } catch (\Throwable $e) {
                // jobs table nahi hai (fresh install / alag connection):
                // andaza na lagayen — queue ki haalat unknown batayen.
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
