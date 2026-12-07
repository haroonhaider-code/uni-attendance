<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\ProfilePhotoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        $user = $request->user();
        // Master Report 7 (Team 3 P1-13): the delete-account form must
        // warn the last super_admin BEFORE they submit - the server
        // guard in destroy() already refuses it, but the form gave no
        // hint why. Reuses the existing otherSuperAdminExists() helper.
        $isLastSuperAdmin = $user->isSuperAdmin() && ! $this->otherSuperAdminExists($user);

        return view('profile.edit', [
            'user' => $user,
            'isLastSuperAdmin' => $isLastSuperAdmin,
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $old = $user->only(['name', 'email']);

        $user->fill($request->validated());

        // Round 8 fix (Panel + Role): NOBODY may change their OWN
        // login identity via the profile form - not even Admin / HR /
        // IT / a Department Manager. A DM could change their own
        // login name/email here while EmployeeController forces
        // name/email/shift back on an /employees/{id} self-edit, so
        // PATCH /profile was the bypass around the employee-record
        // self-edit lock. Identity changes go through the employee
        // edit path (Admin/HR/IT, or a DM for somebody else in their
        // own department) - never through one's own profile form.
        // It runs AFTER fill() on purpose: fill() would overwrite
        // values set before it. Only name/email are forced back -
        // the email_notifications preference is still the user's own
        // to change here.
        $user->name = $old['name'];
        $user->email = $old['email'];

        // Master Report 10: the old isDirty('email') check below was
        // dead - name/email are forced back to the stored values
        // just above, so email can never be dirty here and
        // email_verified_at was never (correctly) cleared. Removed;
        // identity changes go through the employee edit path.
        $user->save();

        // Round 4 P1 #18: profile updates are audited (name/email only
        // - never the password hash).
        AuditLog::record('profile.updated', $user, $old, $user->only(['name', 'email']));

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Upload your own profile photo (My Record check, 2026-12-04):
     * the route existed (POST /profile/photo) but this method did
     * NOT - submitting the photo form 500'd. JPG/PNG/WebP, max 2 MB.
     * Plain picture only, never a fingerprint/biometric image. The
     * linked employee record is kept in sync (same file), so the
     * photo shows everywhere - nav, dashboards, employee lists.
     */
    public function updatePhoto(Request $request): RedirectResponse
    {
        $request->validate(['photo' => array_merge(['required'], ProfilePhotoService::rules())]);

        $user = $request->user();
        // Round 6 P2: delete BOTH old paths (user + linked employee,
        // deduplicated) - when the two had drifted, the employee-side
        // file was orphaned on every replace.
        $oldUserPath = $user->photo_path;
        $oldEmployeePath = $user->employee?->photo_path;

        $path = ProfilePhotoService::store($request->file('photo'), 'user', (int) $user->id);

        // Round 6 P2: the two saves land in ONE transaction, so a
        // failure between them can never leave users.photo_path and
        // employees.photo_path diverged again.
        DB::transaction(function () use ($user, $path) {
            $user->photo_path = $path;
            $user->save();

            if ($user->employee) {
                $user->employee->photo_path = $path;
                $user->employee->save();
            }
        });

        foreach (array_unique(array_filter([$oldUserPath, $oldEmployeePath])) as $stale) {
            if ($stale !== $path) {
                ProfilePhotoService::delete($stale);
            }
        }

        AuditLog::record('profile.photo_updated', $user, ['photo_path' => $oldUserPath], ['photo_path' => $path]);

        return Redirect::route('profile.edit')->with('status', 'profile-photo-updated');
    }

    /**
     * Remove your own profile photo (same missing-method 500 as
     * updatePhoto - DELETE /profile/photo had no method either).
     * Back to initials. Linked employee record cleared too.
     */
    public function removePhoto(Request $request): RedirectResponse
    {
        $user = $request->user();
        $oldPath = $user->photo_path;
        // Round 6 P2: the employee-side file too - same drift orphan as
        // updatePhoto (see above).
        $oldEmployeePath = $user->employee?->photo_path;

        DB::transaction(function () use ($user) {
            $user->photo_path = null;
            $user->save();

            if ($user->employee) {
                $user->employee->photo_path = null;
                $user->employee->save();
            }
        });

        foreach (array_unique(array_filter([$oldPath, $oldEmployeePath])) as $stale) {
            ProfilePhotoService::delete($stale);
        }

        AuditLog::record('profile.photo_removed', $user, ['photo_path' => $oldPath], ['photo_path' => null]);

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

        // Round 7 (Role Testing Round 3, R-2 - SAFE DEFAULT, Haroon can
        // veto): a login linked to an employee record may NOT delete
        // itself. Deleting the login leaves the employee record
        // orphaned - attendance, leaves and balances with no login and
        // no admin approval. Admin deactivation of the employee is the
        // supported path instead. Users with NO linked employee record
        // may still delete their own login exactly as before. The
        // refused attempt is audit-logged.
        if ($user->employee) {
            AuditLog::record('profile.delete_refused', $user, $user->only(['id', 'name', 'email']), null);

            return back()->withErrors(
                ['password' => 'Your login is linked to an employee record - you cannot delete it yourself. Ask an admin to deactivate the employee instead.'],
                'userDeletion'
            );
        }

        // Registration band hai aur seeder koi User nahi banata: agar ye
        // akhri user hai to delete rok do, warna dobara login ka koi
        // rasta nahi bachta (permanent lockout).
        if (User::count() <= 1) {
            return back()->withErrors(
                ['password' => 'You are the last user - you cannot delete your account.'],
                'userDeletion'
            );
        }

        // FIX (Team 1): the old check only blocked the LAST USER. If
        // other (non-admin) users exist, the ONLY admin could still
        // delete their own account and leave the system with no admin
        // at all. Block that too. (users.role exists - see User model
        // effectiveRole(); the old comment claiming otherwise was wrong.
        // A linked Employee with an admin role counts as an admin as
        // well, because effectiveRole() takes the higher of the two.)
        if ($user->isAdmin() && ! $this->otherAdminExists($user)) {
            return back()->withErrors(
                ['password' => 'You are the last admin - make someone else an admin first, then delete your account.'],
                'userDeletion'
            );
        }

        // Round 5 P0 #4: a super_admin needs their OWN guard. The
        // otherAdminExists() check above passes when ANY plain admin
        // exists - so the last super_admin could delete themselves and
        // leave ZERO super_admins, after which nobody can create or
        // promote an admin (EmployeeController needs isSuperAdmin()).
        // A super_admin may only delete their profile when another
        // super_admin still exists.
        if ($user->isSuperAdmin() && ! $this->otherSuperAdminExists($user)) {
            return back()->withErrors(
                ['password' => 'You are the last super_admin - make someone else a super_admin first, then delete your account.'],
                'userDeletion'
            );
        }

        AuditLog::record('profile.deleted', $user, $user->only(['id', 'name', 'email']), null);

        // My Record check (2026-12-04): deleting the login must not
        // orphan its photo file in storage.
        ProfilePhotoService::delete($user->photo_path);

        // Round 5 fix (Team 1 F-13 / Team 4 F-8): the old demote-orphan
        // block below this point is REMOVED - it was unreachable dead
        // code. A linked employee returns early above with
        // profile.delete_refused, so $user->employee is always null when
        // reached here and the demote could never run. No demote is
        // needed on this path at all: linked accounts are refused
        // deletion outright (admin deactivation is the supported path),
        // so no orphan privileged role can be left behind by a
        // self-delete. (UserController::destroy() and EmployeeController
        // demote any non-'employee' linked role on the admin paths.)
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
     * super_admin (users.role OR linked Employee.role - effective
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
