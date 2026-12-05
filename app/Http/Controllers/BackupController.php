<?php
// Backup dekhne, download karne, chalane aur restore karne ka controller — sirf Admin/IT.
namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
/**
 * Backup dekhne, download karne, chalane aur restore karne ka controller — sirf Admin/IT.
 * Delete ka koi route nahi; purane backup sirf retention (aakhri 7) se hat te hain.
 */
class BackupController extends Controller
{
    /**
     * Backup ki list dikhata hai — pehle IT app se backup dekh hi nahi sakta tha,
     * backup:database sirf console se chalta tha aur raat ka schedule tha. IT dashboard
     * yahin link karta hai.
     *
     * Sirf list + download; delete ka route nahi hai. Retention (aakhri 7 rakhna)
     * BackupDatabase::handle ke paas hai, taake ghalti se click par akela backup
     * kabhi na mite. Download audit hota hai — poora DB dump server se
     * bahar jaye to uska nishan rehna chahiye.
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

    /**
     * Backup file download karwata hai — sirf backups/ ke andar ki file, path traversal nahi chalega; download audit hota hai.
     */
    public function download(string $file)
    {
        Gate::authorize('manage-backups');

        // Path traversal rokna: sirf saada file naam, backups/ ke andar — koi ../ nahi chalega.
        $name = basename($file);
        if ($name !== $file || ! Storage::disk('local')->exists('backups/' . $name)) {
            abort(404);
        }

        AuditLog::record('backup.downloaded', null, null, ['file' => $name]);

        return Storage::disk('local')->download('backups/' . $name);
    }

    /**
     * UI se restore karta hai (Admin/IT): muntakhib file par backup:restore --force
     * chalata hai. Command pehle backup verify karta hai aur live database ki
     * pre-restore safety copy banata hai, taake kharab file ya ghalat click se
     * data chup chaap na mite — lekin yeh phir bhi LIVE database ko OVERWRITE
     * karta hai, is liye view pehle confirm karwata hai aur nateeja audit hota hai.
     * Restore ke baad app restart karni hoti hai, warna purani database file hi chalti rahegi.
     */
    public function restore(string $file)
    {
        Gate::authorize('manage-backups');

        $name = basename($file);
        if ($name !== $file || ! Storage::disk('local')->exists('backups/' . $name)) {
            abort(404);
        }

        // Restore ka audit sirf RestoreDatabase::handle() karta hai (backup.restored /
        // backup.restore_failed / backup.restore_cancelled, har exit code ke liye) —
        // wahi dedup jo run() mein pehle se hai (P2-23). Pehle yeh controller WOHI event
        // dobara log karta tha, to aik UI restore par do aik jaisi audit entries ban jati thin.
        // Is liye yeh controller aam raste par KUCH log nahi karta; sirf tab jab
        // Artisan::call / Artisan::queue khud THROW kare (command chala hi nahi,
        // to uska wrapper kuch log nahi kar saka) — tab yeh aik hi entry banti hai.
        // Is tarah har restore koshish ki sirf aik audit entry rehti hai.
        // Agar command chal jaye to uska apna audit hi kafi hai.
        // Restore pehle web request ke ANDAR hi chalta tha — SQLite file tab badli jati thi
        // jab request (aur har khula connection) usay pakre hue tha, aur bara/slow restore
        // beech mein web timeout kha jata tha. Ab restore queue par chalta hai, bilkul
        // run() ki tarah: Artisan::queue() jab worker ho; sirf tab request mein chalta hai
        // jab queue driver 'sync' ho (us waqt restart ki warning saaf likhi jati hai,
        // kyun ke khule sessions abhi bhi purani database file ki taraf dekh rahe hote hain).
        // Queue par restore ka matlab: worker chalna lazmi hai, warna job ruki rehti hai.
        // Restore ke baad app restart karni hoti hai, warna purani file hi istemal hoti rahegi.
        // Sync driver par restore foran chalta hai aur message mein yeh saaf bataya jata hai.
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
     * UI se backup:database ABHI chalata hai (Admin fix, role testing 2026-12-03 —
     * backup sirf CLI se chalta tha, na nav link tha na run-now button). Wahi command
     * jo raat 02:00 schedule chalata hai, wahi retention (aakhri 7). Nateeja har
     * haal mein audit hota hai — nakam backup ka nishan rehna chahiye, jaise
     * raat wale nakam backup ka rehta hai.
     * Backup banne ke baad nayi file list mein nazar aati hai.
     */
    public function run()
    {
        Gate::authorize('manage-backups');

        // Backup run ka audit sirf BackupDatabase::handle() karta hai — backup.completed /
        // backup.failed har exit code ke liye. Pehle yeh controller WOHI event dobara
        // log karta tha, to aik manual run par do aik jaisi audit entries ban jati thin.
        // Is liye yeh controller aam raste par KUCH log nahi karta; sirf tab jab
        // Artisan::call khud THROW kare (command chala hi nahi, to uska wrapper
        // kuch log nahi kar saka) — tab yeh aik hi entry banti hai.
        // Slow pg_dump web request ke andar kabhi nahi chalna chahiye (HTTP timeout,
        // aur koi progress nazar nahi aata). Is liye backup queue par bheja jata hai
        // (Artisan::queue) — command chalne par khud backup.completed / backup.failed
        // audit karta hai, to controller aam raste par phir bhi kuch log nahi karta.
        // Saaf warning: agar koi queue worker nahi chal raha, job queue mein ruki rehti hai —
        // backups list check karein. Jab queue driver 'sync' ho to koi worker hota hi nahi,
        // is liye backup request mein hi chalta hai aur message mein yeh saaf bataya jata hai.
        // Queue worker chalane ke liye `php artisan queue:work` istemal hota hai (dekhein DEPLOY.md).
        // Manual backup aur raat 02:00 wala schedule aik hi command chalate hain.
        // Dono ka retention aik jaisa hai — aakhri 7 backup rakhe jate hain.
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
