<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Clean up abandoned CSV import files (L-3, 2026-12-07).
 *
 * WHAT THIS IS FOR: the employee CSV import stores the uploaded
 * file under storage/app/private/imports/ while the admin reviews
 * it. An import that is never confirmed leaves the file there
 * forever. This command deletes import files older than a day,
 * so the folder does not grow without bound.
 *
 * WHAT THIS IS NOT FOR: this is NOT an import itself and does
 * NOT touch any confirmed import - a file younger than a day is
 * still being reviewed and is left alone. It does NOT delete
 * anything outside the imports folder, and does NOT touch
 * backups, photos, or any other storage folder.
 *
 *   php artisan imports:cleanup-abandoned
 */
class CleanupAbandonedImports extends Command
{
    protected $signature = 'imports:cleanup-abandoned';

    protected $description = 'Delete abandoned employee CSV import files older than a day from storage/app/private/imports.';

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

        Log::info('Cleaned up abandoned import files', ['count' => $deleted]);
        $this->info("Deleted {$deleted} abandoned import file(s) older than a day.");

        return self::SUCCESS;
    }
}
