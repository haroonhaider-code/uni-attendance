<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Profile photos (Haroon, 2026-12-04): sirf aam profile picture, koi fingerprint/biometric
 * photo NAHI. Biometric templates device par hi rehte hain aur yahan kabhi store nahi hote;
 * yeh sirf woh tasveer hai jo naam ke saath dikhti hai (nav, dashboards, employee lists).
 *
 * Local 'public' disk par profile-photos/ mein store hoti hai (php artisan storage:link se
 * /storage/... par milti hai). Sirf image files (jpg/png/webp, zyada se zyada 2 MB) qubool
 * hoti hain; har stored file ka naam unique hota hai taake aik upload doosre ki photo kabhi
 * overwrite na kare, aur replace/remove par purani file delete ho jati hai.
 *
 * (store() extension hamesha file ke asal MIME type se leta hai — neeche dekhen.)
 */
class ProfilePhotoService
{
    public const DIRECTORY = 'profile-photos';

    /** Photo upload ke validation rules: nullable, image, mimes jpg/jpeg/png/webp, max 2 MB, dimensions zyada se zyada 2000x2000. */
    public static function rules(): array
    {
        return ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=2000,max_height=2000'];
    }

    /**
     * Upload hui photo store karke uska relative path wapas karta hai (masalan
     * profile-photos/employee-12-abc123.jpg). Koi file upload na hui ho to null milta hai.
     * Extension hamesha file ke asal (verified) MIME type se li jati hai, user ke bheje hue naam se kabhi nahi.
     */
    public static function store(?UploadedFile $file, string $ownerType, int $ownerId): ?string
    {
        if ($file === null) {
            return null;
        }

        // SECURITY: client ke bheje hue filename ki extension par KABHI bharosa nahi karna —
        // aik file jiska naam x.php ho aur andar JPEG bytes hon, MIME validation se guzar kar
        // public webroot mein .php ban kar store ho gayi thi (stored-upload RCE). Is liye
        // extension SIRF verified MIME type (content se pehchana hua) se li jati hai, fixed
        // whitelist se map karke.
        // FAIL CLOSED: verified MIME whitelist mein na ho to exception phenko, client ki
        // extension ya 'jpg' par wapas nahi jao — jis file ka content maloom image nahi, woh
        // kabhi store nahi honi chahiye.
        // (Whitelist: image/jpeg -> jpg, image/png -> png, image/webp -> webp.)
        $mimeToExt = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $mime = $file->getMimeType();
        if (! isset($mimeToExt[$mime])) {
            throw new \InvalidArgumentException('Unsupported image type: '.($mime ?? 'unknown').' — only JPG, PNG and WebP photos are accepted.');
        }
        $ext = $mimeToExt[$mime];

        $name = $ownerType.'-'.$ownerId.'-'.Str::random(12).'.'.$ext;

        return $file->storeAs(self::DIRECTORY, $name, 'public');
    }

    /** Stored photo file delete karta hai; na milne wali files aur profile-photos/ se bahar ke paths ko khamoshi se nazar-andaaz karta hai. */
    public static function delete(?string $path): void
    {
        if ($path === null || ! str_starts_with($path, self::DIRECTORY.'/')) {
            return;
        }

        Storage::disk('public')->delete($path);
    }

    /** Stored photo path ka public URL batata hai, ya null jab koi path na ho. */
    public static function url(?string $path): ?string
    {
        // Prefix guard (delete() jaisa hi) — DB mein ghalat value bhi kabhi
        // /storage/../../ jaisa traversal URL nahi bana sakti.
        if ($path === null || $path === '' || ! str_starts_with($path, self::DIRECTORY.'/')) {
            return null;
        }

        return Storage::disk('public')->url($path);
    }
}
