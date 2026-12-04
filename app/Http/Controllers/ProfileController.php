<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\ProfilePhotoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $old = $user->only(['name', 'email', 'email_notifications']);

        $user->fill($request->validated());

        // Email notifications preference (Haroon, 2026-12-04): stored
        // now, not acted on yet — sending is OFF. A checkbox sends
        // nothing when unchecked, so set it explicitly from the boolean.
        $user->email_notifications = $request->boolean('email_notifications');

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        // Round 4 P1 #18: profile updates are audited (name/email only
        // — never the password hash).
        AuditLog::record('profile.updated', $user, $old, $user->only(['name', 'email', 'email_notifications']));

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Upload the user's own profile photo (Haroon, 2026-12-04).
     * Image only (jpg/png/webp, max 2 MB). A plain profile picture
     * — never a fingerprint/biometric image. The old file is deleted
     * on replace, and the linked employee record gets the same photo
     * so dashboards and employee lists show it too.
     */
    public function updatePhoto(Request $request): RedirectResponse
    {
        $request->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']]);

        $user = $request->user();
        $path = ProfilePhotoService::store($request->file('photo'), 'user', $user->id);

        ProfilePhotoService::delete($user->photo_path);
        $user->photo_path = $path;
        $user->save();

        if ($user->employee) {
            ProfilePhotoService::delete($user->employee->photo_path);
            $user->employee->photo_path = $path;
            $user->employee->save();
        }

        AuditLog::record('profile.photo_updated', $user, null, ['user_id' => $user->id]);

        return Redirect::route('profile.edit')->with('status', 'profile-photo-updated');
    }

    /**
     * Remove the user's own profile photo (back to initials).
     * Deletes the file and clears the photo on both the login and
     * the linked employee record.
     */
    public function removePhoto(Request $request): RedirectResponse
    {
        $user = $request->user();

        ProfilePhotoService::delete($user->photo_path);
        $user->photo_path = null;
        $user->save();

        if ($user->employee) {
            ProfilePhotoService::delete($user->employee->photo_path);
            $user->employee->photo_path = null;
            $user->employee->save();
        }

        AuditLog::record('profile.photo_removed', $user, null, ['user_id' => $user->id]);

        return Redirect::route('profile.edit')->with('status', 'profile-photo-removed');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        // Round 7 (Role Testing Round 3, R-2 — SAFE DEFAULT, Haroon can
        // veto): a login linked to an employee record may NOT delete
        // itself. Deleting the login leaves the employee record
        // orphaned — attendance, leaves and balances with no login and
        // no admin approval. Admin deactivation of the employee is the
        // supported path instead. Users with NO linked employee record
        // may still delete their own login exactly as before. The
        // refused attempt is audit-logged.
        if ($user->employee) {
            AuditLog::record('profile.delete_refused', $user, $user->only(['id', 'name', 'email']), null);

            return back()->withErrors(
                ['password' => 'Your login is linked to an employee record — you cannot delete it yourself. Ask an admin to deactivate the employee instead.'],
                'userDeletion'
            );
        }

        // Registration band hai aur seeder koi User nahi banata: agar ye
        // akhri user hai to delete rok do, warna dobara login ka koi
        // rasta nahi bachta (permanent lockout).
        if (User::count() <= 1) {
            return back()->withErrors(
                ['password' => 'You are the last user — you cannot delete your account.'],
                'userDeletion'
            );
        }

        // FIX (Team 1): the old check only blocked the LAST USER. If
        // other (non-admin) users exist, the ONLY admin could still
        // delete their own account and leave the system with no admin
        // at all. Block that too. (users.role exists — see User model
        // effectiveRole(); the old comment claiming otherwise was wrong.
        // A linked Employee with an admin role counts as an admin as
        // well, because effectiveRole() takes the higher of the two.)
        if ($user->isAdmin() && ! $this->otherAdminExists($user)) {
            return back()->withErrors(
                ['password' => 'You are the last admin — make someone else an admin first, then delete your account.'],
                'userDeletion'
            );
        }

        // Round 5 P0 #4: a super_admin needs their OWN guard. The
        // otherAdminExists() check above passes when ANY plain admin
        // exists — so the last super_admin could delete themselves and
        // leave ZERO super_admins, after which nobody can create or
        // promote an admin (EmployeeController needs isSuperAdmin()).
        // A super_admin may only delete their profile when another
        // super_admin still exists.
        if ($user->isSuperAdmin() && ! $this->otherSuperAdminExists($user)) {
            return back()->withErrors(
                ['password' => 'You are the last super_admin — make someone else a super_admin first, then delete your account.'],
                'userDeletion'
            );
        }

        AuditLog::record('profile.deleted', $user, $user->only(['id', 'name', 'email']), null);

        // Profile photo: delete the stored file with the account.
        // The linked employee record survives (only the login is
        // deleted), so clear its photo path too — otherwise it would
        // point at a file that no longer exists.
        $deletedPhotoPath = $user->photo_path;
        ProfilePhotoService::delete($deletedPhotoPath);
        if ($user->employee && $user->employee->photo_path === $deletedPhotoPath) {
            $user->employee->photo_path = null;
            $user->employee->save();
        }

        // Round 3 (Technical P1): deleting your own login must not leave
        // the linked employee record with an admin/super_admin role — a
        // future login linked to that record would inherit admin rights
        // from the orphaned role. Demote the record to plain employee
        // first. (The last-admin / last-super_admin guards above already
        // refuse when this person is the last one.)
        $linkedEmployee = $user->employee;
        if ($linkedEmployee && in_array($linkedEmployee->role, ['admin', 'super_admin'], true)) {
            $linkedEmployee->role = 'employee';
            $linkedEmployee->save();
        }

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }

    /** True when some OTHER login can still administer the system. */
    protected function otherAdminExists(User $user): bool
    {
        return User::where('id', '!=', $user->id)
            ->where(function ($query) {
                $query->whereIn('role', ['admin', 'super_admin'])
                    ->orWhereHas('employee', function ($employeeQuery) {
                        $employeeQuery->whereIn('role', ['admin', 'super_admin']);
                    });
            })
            ->exists();
    }

    /**
     * Round 5 P0 #4: true when some OTHER login is still a
     * super_admin (users.role OR linked Employee.role — effective
     * role, same as otherAdminExists, but super_admin only).
     */
    protected function otherSuperAdminExists(User $user): bool
    {
        return User::where('id', '!=', $user->id)
            ->where(function ($query) {
                $query->where('role', 'super_admin')
                    ->orWhereHas('employee', function ($employeeQuery) {
                        $employeeQuery->where('role', 'super_admin');
                    });
            })
            ->exists();
    }
}
