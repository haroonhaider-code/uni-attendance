<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\File;

/**
 * Q8 (security audit 2026-12-08): profile photos private disk
 * par le jao.
 *
 * Kya karta hai: purani jagah storage/app/public/profile-photos/
 * mein jo photo files hain, unhein nayi jagah
 * storage/app/private/profile-photos/ mein move karta hai.
 * Nayi jagah public webroot se nahi khulti, sirf authenticated
 * route (profile-photos.show) se milti hai.
 *
 * Kya NAHI karta: yeh koi table nahi badalti, aur photo_path
 * values nahi badalti - path sirf `profile-photos/xxx.jpg`
 * hota hai, disk badli hai, path wahi hai. Is liye move ke
 * baad purani photos bina kisi aur change ke dikhti rehti
 * hain.
 *
 * Idempotent hai: purani folder na ho ya khaali ho to kuch nahi
 * karta; jo file nayi jagah pehle se hai, woh overwrite nahi
 * hoti (purani file wahi rehti hai). Fresh install par purani
 * folder hoti hi nahi, to migration khaali guzar jati hai.
 */
return new class extends Migration
{
    public function up(): void
    {
        $oldDir = storage_path('app/public/profile-photos');
        $newDir = storage_path('app/private/profile-photos');

        if (! is_dir($oldDir)) {
            return;
        }

        if (! is_dir($newDir)) {
            File::makeDirectory($newDir, 0755, true);
        }

        foreach (File::files($oldDir) as $file) {
            $target = $newDir.DIRECTORY_SEPARATOR.$file->getFilename();
            if (! file_exists($target)) {
                File::move($file->getPathname(), $target);
            }
        }
    }

    public function down(): void
    {
        $oldDir = storage_path('app/public/profile-photos');
        $newDir = storage_path('app/private/profile-photos');

        if (! is_dir($newDir)) {
            return;
        }

        if (! is_dir($oldDir)) {
            File::makeDirectory($oldDir, 0755, true);
        }

        foreach (File::files($newDir) as $file) {
            $target = $oldDir.DIRECTORY_SEPARATOR.$file->getFilename();
            if (! file_exists($target)) {
                File::move($file->getPathname(), $target);
            }
        }
    }
};
