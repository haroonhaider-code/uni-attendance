<?php

namespace App\Console\Commands;

use App\Services\BulkPhotoService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Clean up abandoned CSV import files (L-3, 2026-12-07) and stale
 * staged bulk photos (tech review, 2026-12-08).
 *
 * WHAT THIS IS FOR: the employee CSV import stores the uploaded
 * file under storage/app/private/imports/ while the admin reviews
 * it. An import that is never confirmed leaves the file there
 * forever. This command deletes import files older than a day,
 * so the folder does not grow without bound. It also deletes
 * staged bulk photos (storage/app/private/staged-photos/) older
 * than STAGED_PHOTOS_RETENTION_DAYS - a staged photo only waits
 * for its employee record to be created, and 30 days is long
 * past any real wait, so an older file is abandoned, not pending.
 *
 * WHAT THIS IS NOT FOR: this is NOT an import itself and does
 * NOT touch any confirmed import - a file younger than a day is
 * still being reviewed and is left alone. It does NOT delete
 * attached photos (public disk) or anything outside the imports
 * and staged-photos folders, and does NOT touch backups or any
 * other storage folder.
 *
 *   php artisan imports:cleanup-abandoned
 */
class CleanupAbandonedImports extends Command
{
    protected $signature = 'imports:cleanup-abandoned';

    protected $description = 'Delete abandoned employee CSV import files older than a day and staged bulk photos older than 30 days.';

    /**
     * Staged photo kitne din rehti hai (tech review, 2026-12-08).
     * Imports sirf ek din rehte hain (review usi din hota hai),
     * lekin staged photo employee banne ka intezar karti hai -
     * employee kabhi hafton baad banta hai, is liye 30 din ka
     * waqt hai. 30 din se purani staged file abandoned hai, pending
     * nahi - employee itne din mein ban jata, ya photo dobara
     * upload ho jati.
     */
    public const STAGED_PHOTOS_RETENTION_DAYS = 30;

    public function handle(): int
    {
        $disk = Storage::disk('local');
        $cutoff = now()->subDay()->timestamp;
        $deleted = 0;

        foreach ($disk->files('imports') as $file) {
            if ($disk->lastModified($file) < $cutoff) {
                $disk->delete($file);
                $deleted++;
            }
        }

        $stagedCutoff = now()->subDays(self::STAGED_PHOTOS_RETENTION_DAYS)->timestamp;
        $deletedStaged = 0;

        foreach ($disk->files(BulkPhotoService::STAGED_DIRECTORY) as $file) {
            if ($disk->lastModified($file) < $stagedCutoff) {
                $disk->delete($file);
                $deletedStaged++;
            }
        }

        Log::info('Cleaned up abandoned import files', ['count' => $deleted, 'staged_photos' => $deletedStaged]);
        $this->info("Deleted {$deleted} abandoned import file(s) older than a day and {$deletedStaged} staged photo(s) older than ".self::STAGED_PHOTOS_RETENTION_DAYS.' days.');

        return self::SUCCESS;
    }
}
