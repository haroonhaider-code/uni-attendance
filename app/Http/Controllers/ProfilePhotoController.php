<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\User;
use App\Models\UserPermission;
use Illuminate\Support\Facades\Storage;

/**
 * Profile photos - authenticated route (Haroon, 2026-12-06 - G2).
 *
 * Pehle photo ka URL public hota tha: /storage/profile-photos/...
 * - jiske paas link ho, woh bina login photo dekh sakta tha, aur
 * leak hone ke baad hamesha ke liye. Ab photo sirf is route se
 * milti hai, login ke saath + authorization ke saath:
 *
 * - photo jiski hai, woh khud dekh sakta hai (apni dashboard photo);
 * - Admin / HR kisi ki bhi photo dekh sakte hain;
 * - Department Head sirf apne department ke logon ki photo;
 * - super_admin se per-user grant wala kisi ki bhi photo
 *   (UserPermission grant = saare departments).
 *
 * Files storage/app/private/profile-photos mein rehti hain
 * (private disk - public webroot se nahi khulti). Deploy par
 * public/storage symlink ka sawal hi nahi (config mein links
 * khaali hai, DEPLOY.md dekho). Photo delete on deactivation
 * leaver hook mein hai (E2) - deactivated bande ki photo file
 * bhi delete hoti hai.
 *
 * Yeh sirf VIEW hai - photo upload/delete yahan NAHI hota (woh
 * ProfileController / EmployeeController mein hai).
 */
class ProfilePhotoController extends Controller
{
    public function show(string $path)
    {
        // R17: strict allowlist - sirf profile-photos/ ke andar ki
        // plain file. Crafted naam (backslash, NUL, dot-dot) yahin
        // 404 hota hai, Storage call tak pahunchta hi nahi, is liye
        // 500 bhi nahi aata. Yeh sirf naam ki shakal check karta
        // hai - photo kiski hai aur viewer dekh sakta hai ya nahi,
        // woh neeche alag se check hota hai.
        $full = ltrim($path, '/');
        if (! preg_match('#^profile-photos/[A-Za-z0-9._-]+$#', $full) || str_contains($full, '..')) {
            abort(404);
        }
        // Q8 (security audit 2026-12-08): photo private disk par
        // hai, public disk par nahi.
        if (! Storage::disk('local')->exists($full)) {
            abort(404);
        }

        $viewer = auth()->user();
        if (! $viewer) {
            abort(403);
        }

        // Photo kiski hai - employee ya login, dono mein photo_path hai.
        $ownerEmployee = Employee::where('photo_path', $full)->first();
        $ownerUser = $ownerEmployee?->user ?? User::where('photo_path', $full)->first();
        $ownerEmployee ??= $ownerUser?->employee;

        if (! $ownerEmployee && ! $ownerUser) {
            abort(404);
        }

        if (! $this->mayView($viewer, $ownerEmployee, $ownerUser)) {
            abort(403);
        }

        return Storage::disk('local')->response($full);
    }

    protected function mayView(User $viewer, ?Employee $ownerEmployee, ?User $ownerUser): bool
    {
        // Apni photo - hamesha.
        if ($ownerUser && (int) $ownerUser->id === (int) $viewer->id) {
            return true;
        }
        if ($ownerEmployee && $viewer->employee_id && (int) $viewer->employee_id === (int) $ownerEmployee->id) {
            return true;
        }
        // Admin / HR - kisi ki bhi.
        if ($viewer->isAdmin() || $viewer->isHr()) {
            return true;
        }
        // Head - sirf apne department ke logon ki.
        if ($ownerEmployee && in_array((int) $ownerEmployee->department_id, $viewer->headDepartmentIds(), true)) {
            return true;
        }
        // super_admin se per-user grant - saare departments.
        if (UserPermission::isGranted((int) $viewer->id, 'view-department-employees')) {
            return true;
        }

        return false;
    }
}
