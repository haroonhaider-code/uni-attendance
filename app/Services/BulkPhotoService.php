<?php

namespace App\Services;

use App\Models\Employee;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Bulk photo upload by employee ID (Haroon, 2026-12-07).
 *
 * Haroon bulk mein photos upload karta hai, har file ka naam
 * employee ID hota hai (7044.jpg). Yeh service file ko us ID se
 * match karti hai:
 * - employee maujood hai to photo foran attach ho jati hai;
 * - employee abhi nahi hai to photo staged rehti hai (local disk
 *   par, public nahi) aur employee banne par khud attach ho jati
 *   hai, dobara save ki zaroorat nahi;
 * - photo na mile to skip, employee save ya CSV import kabhi
 *   fail nahi hoti.
 *
 * Ek employee ki hamesha EK hi photo hoti hai, dobara upload
 * purani photo ko replace karta hai, doosri photo kabhi nahi
 * banti. Re-upload karna harmless replace hai.
 *
 * Yeh service photo ka CONTENT check karti hai (MIME se extension
 * nikalti hai), file ke naam ki extension par kabhi bharosa nahi
 * karti, warna .php wali file bhi photo ban jati. Staged photos
 * local disk par rehti hain, public disk par nahi, is liye bina
 * login koi un tak nahi pahunch sakta.
 */
class BulkPhotoService
{
    /** Staged photos ka folder, local disk, public nahi. */
    public const STAGED_DIRECTORY = 'staged-photos';

    /** Ek upload mein zyada se zyada kitni files. */
    public const MAX_FILES = 200;

    /** Staged file ki extensions, verified MIME se milti hain. */
    public const EXTENSIONS = ['jpg', 'png', 'webp'];

    /** MIME se extension, whitelist, is ke bahar kuch bhi nahi. */
    public const MIME_TO_EXT = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /**
     * File naam se employee ID nikalo, sirf safe naam chalte hain.
     * Path traversal (../) aur ajeeb characters yahan hi rukte hain.
     */
    public static function sanitizeEmployeeId(string $raw): ?string
    {
        $stem = trim((string) pathinfo($raw, PATHINFO_FILENAME));

        if ($stem === '' || ! preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,49}$/', $stem)) {
            return null;
        }

        return $stem;
    }

    /** Kisi employee ID ki staged file dhoondo, local disk par. */
    public static function stagedPath(string $employeeId): ?string
    {
        foreach (self::EXTENSIONS as $ext) {
            $path = self::STAGED_DIRECTORY.'/'.$employeeId.'.'.$ext;
            if (Storage::disk('local')->exists($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Ek uploaded file ko stage karo, employee maujood ho to foran
     * attach karo. Har file ka apna result hota hai (attached /
     * staged / invalid + reason), taake poori upload ek galat file
     * par fail na ho.
     */
    public static function stage(UploadedFile $file, ?\App\Models\User $actor = null): array
    {
        $filename = $file->getClientOriginalName();
        $employeeId = self::sanitizeEmployeeId($filename);
        if ($employeeId === null) {
            return ['employee_id' => null, 'file' => $filename, 'status' => 'invalid', 'reason' => 'Bad file name.'];
        }

        $ext = self::MIME_TO_EXT[$file->getMimeType() ?? ''] ?? null;
        if ($ext === null) {
            return ['employee_id' => $employeeId, 'file' => $filename, 'status' => 'invalid', 'reason' => 'Not an image file.'];
        }

        if ($file->getSize() > 2048 * 1024) {
            return ['employee_id' => $employeeId, 'file' => $filename, 'status' => 'invalid', 'reason' => 'Larger than 2 MB.'];
        }

        $size = @getimagesize($file->getRealPath());
        if ($size === false) {
            return ['employee_id' => $employeeId, 'file' => $filename, 'status' => 'invalid', 'reason' => 'Not an image file.'];
        }
        if ($size[0] > 2000 || $size[1] > 2000) {
            return ['employee_id' => $employeeId, 'file' => $filename, 'status' => 'invalid', 'reason' => 'Photo is larger than 2000x2000.'];
        }

        // Team 2 (2026-12-15): admin/super_admin employee ki photo
        // bulk upload se sirf super_admin badal sakta hai. Form par
        // canEditEmployee() HR ko rokta hai, bulk photo wohi rok
        // bypass kar deti thi. File store honay se PEHLE roko,
        // warna staged file baad mein khud attach ho jati.
        $existing = Employee::where('employee_id', $employeeId)->first();
        if ($existing !== null && $actor !== null && ! $actor->isSuperAdmin()
            && (in_array($existing->role, ['admin', 'super_admin'], true)
                || in_array($existing->user?->role, ['admin', 'super_admin'], true))) {
            return ['employee_id' => $employeeId, 'file' => $filename, 'status' => 'invalid', 'reason' => 'Only a super_admin can change an admin photo.'];
        }

        // Is ID ki purani staged file ho to hatao, latest upload jeet-ta hai.
        // Pehle NAYI file save karo, phir purani hatao - store fail ho to
        // purani staged file zinda rehti hai, warna employee ki photo
        // bilkul khatam ho jati (purani gayi, nayi aayi nahi).
        $file->storeAs(self::STAGED_DIRECTORY, $employeeId.'.'.$ext, 'local');

        foreach (self::EXTENSIONS as $oldExt) {
            $old = self::STAGED_DIRECTORY.'/'.$employeeId.'.'.$oldExt;
            if ($oldExt !== $ext && Storage::disk('local')->exists($old)) {
                Storage::disk('local')->delete($old);
            }
        }

        $employee = Employee::where('employee_id', $employeeId)->first();
        if ($employee !== null) {
            $result = self::attachStaged($employee);
            if ($result['attached']) {
                if ($result['replaced'] !== null) {
                    ProfilePhotoService::delete($result['replaced']);
                }

                return ['employee_id' => $employeeId, 'name' => $employee->name, 'status' => 'attached', 'reason' => null];
            }

            // Attach fail ho gaya, file staged rehti hai, baad mein lage gi.
            return ['employee_id' => $employeeId, 'name' => $employee->name, 'status' => 'staged', 'reason' => null];
        }

        return ['employee_id' => $employeeId, 'name' => null, 'status' => 'staged', 'reason' => null];
    }

    /**
     * Staged photo ko employee se attach karo, na mile to skip.
     *
     * Returns ['attached' => bool, 'replaced' => ?string], replaced
     * purani photo ka path hai (caller delete karta hai, yahan nahi,
     * taake transaction rollback par purani file zinda rahe). Kabhi
     * throw nahi karta, photo na lage to employee save ya import
     * phir bhi chalta hai - lekin fail hona CHUP nahi rehta, warning
     * log hoti hai (tech review, 2026-12-08: pehle silent fail tha,
     * photo gayab ho jati thi aur kisi ko pata nahi chalta tha).
     *
     * Staged file sirf tab delete hoti hai jab private save AUR
     * employee save dono kamyab ho jayein - pehle delete karna
     * ghalat tha: save fail ho to staged file bhi gayi aur photo
     * bhi nahi lagi. Fail ho to staged file rehti hai, agle save
     * ya import par dobara try hoti hai.
     */
    public static function attachStaged(Employee $employee): array
    {
        $targetWritten = false;
        $target = null;

        try {
            $path = self::stagedPath((string) $employee->employee_id);
            if ($path === null) {
                return ['attached' => false, 'replaced' => null];
            }

            $ext = pathinfo($path, PATHINFO_EXTENSION);
            $name = 'employee-'.(int) $employee->id.'-'.Str::random(12).'.'.$ext;
            $target = ProfilePhotoService::DIRECTORY.'/'.$name;

            // Q8 (security audit 2026-12-08): photo private disk
            // par likho, public par nahi.
            Storage::disk('local')->writeStream($target, Storage::disk('local')->readStream($path));
            $targetWritten = true;

            $old = $employee->photo_path;
            $employee->photo_path = $target;
            $employee->save();

            // Linked login ki photo bhi sync karo, dono kabhi alag nahi.
            $user = $employee->user;
            if ($user !== null && $user->photo_path !== $target) {
                $user->photo_path = $target;
                $user->save();
            }

            // Dono save kamyab ho gaye - ab staged file hatao.
            Storage::disk('local')->delete($path);

            return ['attached' => true, 'replaced' => ($old !== null && $old !== $target) ? $old : null];
        } catch (\Throwable $e) {
            // Skip kabhi fail nahi hoti, photo na lage to employee
            // save ya import phir bhi chalta hai - lekin fail hona
            // chup nahi rehta: warning log karo, taake gayab photo
            // ka pata chale. Aadhi likhi private file ho to hatao,
            // warna bekaar orphan file reh jati hai; staged file
            // rehti hai, agle save par dobara try hogi.
            Log::warning('Staged photo attach failed', [
                'employee_id' => (string) $employee->employee_id,
                'error' => $e->getMessage(),
            ]);

            if ($targetWritten && $target !== null) {
                try {
                    Storage::disk('local')->delete($target);
                } catch (\Throwable) {
                    // Orphan cleanup best-effort hai, is ki fail
                    // hona attach ko fail nahi karti.
                }
            }

            return ['attached' => false, 'replaced' => null];
        }
    }

    /** Kisi employee ki staged photo hatao (direct photo jeet-ti hai). */
    public static function discardStaged(string $employeeId): void
    {
        $path = self::stagedPath($employeeId);
        if ($path !== null) {
            Storage::disk('local')->delete($path);
        }
    }

    /**
     * Staged photo ka code badlo (employee ID change par, Haroon,
     * 2026-12-07): purane code wali staged file naye code par le
     * jao, taake agle save par attach ho jaye. Naya code ghalat
     * naam ho to kuch nahi karo (fail closed, file wahin rehti
     * hai). Naye code ki staged file pehle se ho to wahi jeet-ti
     * hai, purani hata di jati hai.
     */
    public static function renameStaged(string $oldEmployeeId, string $newEmployeeId): void
    {
        $path = self::stagedPath($oldEmployeeId);
        if ($path === null) {
            return;
        }
        $safeNew = self::sanitizeEmployeeId($newEmployeeId);
        if ($safeNew === null) {
            return;
        }
        $ext = pathinfo($path, PATHINFO_EXTENSION);
        $target = self::STAGED_DIRECTORY.'/'.$safeNew.'.'.$ext;
        if ($target === $path) {
            return;
        }
        if (Storage::disk('local')->exists($target)) {
            Storage::disk('local')->delete($path);

            return;
        }
        Storage::disk('local')->move($path, $target);
    }
}
