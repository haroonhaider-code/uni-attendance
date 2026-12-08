<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Profile photos (Haroon, 2026-12-04): a plain profile picture -
 * NOT a fingerprint/biometric photo. Biometric templates stay on
 * the device and are never stored here; this is only the picture
 * shown next to a person's name (nav, dashboards, employee lists).
 *
 * Stored on the local (private) disk under profile-photos/
 * (storage/app/private/profile-photos/). Served ONLY through
 * the authenticated route (profile-photos.show) - kabhi public
 * /storage URL se nahi, aur `php artisan storage:link` se bhi
 * nahi (config mein `links` khaali hai, taake ghalti se bhi
 * photo public na ho). Only image files (jpg/png/webp, max
 * 2 MB) are accepted; every stored file gets a unique name so
 * one upload can never overwrite another person's photo, and
 * the old file is deleted on replace/remove.
 */
class ProfilePhotoService
{
    public const DIRECTORY = 'profile-photos';

    /** Validation rules for a photo upload field. */
    public static function rules(): array
    {
        return ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=2000,max_height=2000'];
    }

    /**
     * Store an uploaded photo and return its relative path
     * (e.g. profile-photos/employee-12-abc123.jpg). Returns null
     * when no file was uploaded.
     */
    public static function store(?UploadedFile $file, string $ownerType, int $ownerId): ?string
    {
        if ($file === null) {
            return null;
        }

        // Round 6 P1 (stored-upload RCE): NEVER trust the client-supplied
        // filename extension - a file named x.php with JPEG bytes passed the
        // MIME validation and was stored as .php in the public webroot.
        // The extension is derived ONLY from the verified MIME type
        // (content-sniffed), mapped through a fixed whitelist.
        // Master Report 8 P1-26: FAIL CLOSED - when the verified MIME
        // is not in the whitelist, throw instead of falling back to
        // the guessed client extension (or to 'jpg'): a file whose
        // content is not a known image must never be stored at all.
        $mimeToExt = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $mime = $file->getMimeType();
        if (! isset($mimeToExt[$mime])) {
            throw new \InvalidArgumentException('Unsupported image type: '.($mime ?? 'unknown').' - only JPG, PNG and WebP photos are accepted.');
        }
        $ext = $mimeToExt[$mime];

        $name = $ownerType.'-'.$ownerId.'-'.Str::random(12).'.'.$ext;

        // Q8 (security audit 2026-12-08): photo private disk par -
        // public disk par likhna band, warna storage:link se photo
        // phir public ho jati.
        return $file->storeAs(self::DIRECTORY, $name, 'local');
    }

    /** Delete a stored photo file. Silently ignores missing files and paths outside profile-photos/. */
    public static function delete(?string $path): void
    {
        if ($path === null || ! str_starts_with($path, self::DIRECTORY.'/')) {
            return;
        }

        Storage::disk('local')->delete($path);
    }

    /**
     * URL for a stored photo path, or null when there is none.
     *
     * Security fix (Haroon, 2026-12-06 - G2): yeh ab public
     * /storage URL nahi deta - authenticated route
     * (profile-photos.show) deta hai. Bina login photo nahi
     * khulti, aur route par authorization bhi lagti hai (apni
     * photo, ya Admin/HR/Head apne department ki).
     */
    public static function url(?string $path): ?string
    {
        // Round 6 P2: prefix guard (same as delete()) - a bad DB value
        // can never turn into a /storage/../../ traversal URL.
        if ($path === null || $path === '' || ! str_starts_with($path, self::DIRECTORY.'/')) {
            return null;
        }

        return route('profile-photos.show', ['path' => $path]);
    }
}
