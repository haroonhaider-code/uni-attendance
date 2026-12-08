<?php

namespace Tests\Feature;

use App\Console\Commands\CleanupAbandonedImports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Abandoned import cleanup (L-3, 2026-12-07) + staged photo
 * expiry (tech review, 2026-12-08): imports:cleanup-abandoned
 * deletes import files older than a day, and staged bulk photos
 * older than STAGED_PHOTOS_RETENTION_DAYS (30). Fresh files stay
 * - a file younger than the limit may still be under review, or
 * its employee may still be created.
 *
 * Old mtime faking: Storage::fake('local') is a real local disk
 * under storage/framework/testing/disks, so touch() on its path
 * sets the file age the command reads with lastModified().
 */
class CleanupAbandonedImportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    protected function ageFile(string $path, int $days): void
    {
        touch(Storage::disk('local')->path($path), Carbon::now()->subDays($days)->timestamp);
    }

    public function test_deletes_old_import_files_and_keeps_fresh_ones(): void
    {
        Storage::disk('local')->put('imports/old.csv', 'a,b');
        Storage::disk('local')->put('imports/fresh.csv', 'a,b');
        $this->ageFile('imports/old.csv', 2);

        $this->artisan('imports:cleanup-abandoned')->assertExitCode(0);

        Storage::disk('local')->assertMissing('imports/old.csv');
        Storage::disk('local')->assertExists('imports/fresh.csv');
    }

    public function test_deletes_staged_photos_older_than_30_days(): void
    {
        Storage::disk('local')->put('staged-photos/7002.jpg', 'fake-jpeg');
        Storage::disk('local')->put('staged-photos/7003.jpg', 'fake-jpeg');
        $this->ageFile('staged-photos/7002.jpg', 31);

        $this->artisan('imports:cleanup-abandoned')->assertExitCode(0);

        Storage::disk('local')->assertMissing('staged-photos/7002.jpg');
        Storage::disk('local')->assertExists('staged-photos/7003.jpg');
    }

    public function test_keeps_staged_photo_younger_than_30_days(): void
    {
        Storage::disk('local')->put('staged-photos/7004.jpg', 'fake-jpeg');
        $this->ageFile('staged-photos/7004.jpg', 29);

        $this->artisan('imports:cleanup-abandoned')->assertExitCode(0);

        Storage::disk('local')->assertExists('staged-photos/7004.jpg');
    }

    public function test_retention_is_30_days(): void
    {
        $this->assertSame(30, CleanupAbandonedImports::STAGED_PHOTOS_RETENTION_DAYS);
    }
}
