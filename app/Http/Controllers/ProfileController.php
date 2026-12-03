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
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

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
                ['password' => 'Aap akhri admin hain, account delete nahi kar sakte.'],
                'userDeletion'
            );
        }

        // Panel Round 3 — last super_admin guard: akhri super_admin apna
        // account delete nahi kar sakta, warna system mein koi super_admin
        // nahi bachta (role changes / admin delete sirf super_admin karta
        // hai). Pehle kisi aur ko super_admin banayein, phir delete karein.
        if ($user->isSuperAdmin() && User::countSuperAdmins() <= 1) {
            return back()->withErrors(
                ['password' => 'Aap akhri super_admin hain, account delete nahi kar sakte — pehle kisi aur ko super_admin banayein.'],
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
}
