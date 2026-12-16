<?php

namespace App\Support;

/**
 * Design files ki taazgi check (Haroon, 2026-12-16).
 *
 * Masla yeh tha: git pull ke baad nayi Blade files aa gayin
 * lekin laptop par purani compiled CSS/JS thi, kyun ke
 * public/build git mein NAHI jata. Nayi Tailwind classes
 * purani CSS mein thi hi nahi, is liye poori website tooti
 * hui lagi aur kisi ko wajah nazar NAHI aayi.
 *
 * Yeh check sirf itna batata hai ke build manifest views,
 * CSS aur JS files se purana hai ya nahi. Yeh khud build
 * NAHI chalata aur page NAHI rokta; sirf admin ko banner
 * dikhata hai ke npm run build chalao. Dev server (public/hot)
 * chal raha ho to assets hamesha taaza hain, check band.
 * Manifest hi na ho to woh alag masla hai jo pehle se 503
 * page dikhata hai, yahan dobara NAHI chillana.
 */
class AssetFreshness
{
    private ?bool $stale = null;

    public function __construct(
        private ?string $manifestPath = null,
        private ?string $hotPath = null,
        private ?array $sourcePaths = null,
    ) {
    }

    public function isStale(): bool
    {
        if ($this->stale !== null) {
            return $this->stale;
        }

        $hot = $this->hotPath ?? public_path('hot');
        if (is_file($hot)) {
            return $this->stale = false;
        }

        $manifest = $this->manifestPath ?? public_path('build/manifest.json');
        if (! is_file($manifest)) {
            return $this->stale = false;
        }

        $builtAt = (int) filemtime($manifest);
        $sources = $this->sourcePaths ?? [
            resource_path('views'),
            resource_path('css'),
            resource_path('js'),
            base_path('tailwind.config.js'),
        ];

        foreach ($sources as $source) {
            if ($this->newestMtime($source) > $builtAt) {
                return $this->stale = true;
            }
        }

        return $this->stale = false;
    }

    private function newestMtime(string $path): int
    {
        if (is_file($path)) {
            return (int) filemtime($path);
        }

        if (! is_dir($path)) {
            return 0;
        }

        $newest = 0;
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($files as $file) {
            if ($file->isFile()) {
                $newest = max($newest, (int) $file->getMTime());
            }
        }

        return $newest;
    }
}
