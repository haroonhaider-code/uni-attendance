<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\AuditLog;
use App\Models\User;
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
        $old = $user->only(['name', 'email']);

        $user->fill($request->validated());

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        // Round 4 P1 #18: profile updates are audited (name/email only
        // — never the password hash).
        AuditLog::record('profile.updated', $user, $old, $user->only(['name', 'email']));

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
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

        // Registration band hai aur seeder koi User nahi banata: agar ye
        // akhri user hai to delete rok do, warna dobara login ka koi
        // rasta nahi bachta (permanent lockout).
        if (User::count() <= 1) {
            return back()->withErrors(
                ['password' => 'Aap akhri user hain, account delete nahi kar sakte.'],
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
                ['password' => 'Aap akhri admin hain — pehle kisi aur ko admin banayein, phir apna account delete karein.'],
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
                ['password' => 'Aap akhri super_admin hain — pehle kisi aur ko super_admin banayein, phir apna account delete karein.'],
                'userDeletion'
            );
        }

        AuditLog::record('profile.deleted', $user, $user->only(['id', 'name', 'email']), null);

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
