<?php

namespace Tests\Unit;

use App\Support\AssetFreshness;
use PHPUnit\Framework\TestCase;

/**
 * Stale design files check (Haroon, 2026-12-16): pull ke baad
 * build na chale to site tooti lagti hai. Yeh test pin karta
 * hai ke purana manifest pakra jaye, taaza manifest aur dev
 * server (hot file) par khamoshi rahe.
 */
class AssetFreshnessTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/asset-freshness-'.uniqid();
        mkdir($this->dir.'/views', 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/views/*') ?: [] as $f) {
            unlink($f);
        }
        foreach (glob($this->dir.'/*') ?: [] as $f) {
            is_dir($f) ? rmdir($f) : unlink($f);
        }
        rmdir($this->dir);
        parent::tearDown();
    }

    private function make(string $name, int $mtime): string
    {
        $path = $this->dir.'/'.$name;
        file_put_contents($path, 'x');
        touch($path, $mtime);

        return $path;
    }

    public function test_old_manifest_is_stale(): void
    {
        $manifest = $this->make('manifest.json', 1000);
        $this->make('views/page.blade.php', 2000);

        $check = new AssetFreshness($manifest, $this->dir.'/hot', [$this->dir.'/views']);

        $this->assertTrue($check->isStale());
    }

    public function test_fresh_manifest_is_not_stale(): void
    {
        $manifest = $this->make('manifest.json', 3000);
        $this->make('views/page.blade.php', 2000);

        $check = new AssetFreshness($manifest, $this->dir.'/hot', [$this->dir.'/views']);

        $this->assertFalse($check->isStale());
    }

    public function test_hot_file_means_dev_server_and_never_stale(): void
    {
        $manifest = $this->make('manifest.json', 1000);
        $hot = $this->make('hot', 1000);
        $this->make('views/page.blade.php', 2000);

        $check = new AssetFreshness($manifest, $hot, [$this->dir.'/views']);

        $this->assertFalse($check->isStale());
    }

    public function test_missing_manifest_is_not_this_banners_problem(): void
    {
        $check = new AssetFreshness($this->dir.'/nope.json', $this->dir.'/hot', [$this->dir.'/views']);

        $this->assertFalse($check->isStale());
    }
}
