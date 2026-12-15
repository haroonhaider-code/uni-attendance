<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    /**
     * Update the user's password.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('updatePassword', [
            // Security audit Q3 (2026-12-09): max 72, bcrypt ki
            // limit hai. 72 se lamba password hash nahi hota,
            // validation error milta hai. Current password par bhi
            // wohi cap hai, check bhi 72 bytes se zyada nahi dekhta.
            'current_password' => ['required', 'string', 'max:72', 'current_password'],
            'password' => ['required', 'string', 'max:72', Password::min(12)->letters()->numbers(), 'confirmed'],
        ]);

        $user = $request->user();

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        // Q6 fix (security audit, 2026-12-08): password badalne ke
        // baad doosri jagah ke sessions marne chahiye, warna chori
        // shuda session password reset ke baad bhi zinda rehta hai.
        // logoutOtherDevices ko NAYA password do: purana password
        // naye hash se match NAHI karta, is liye purana dene par
        // yeh exception deta hai. Yeh current session bachata hai
        // aur doosre devices ke remember-me cookie bhi invalid
        // karta hai (password rehash hota hai). Is app mein
        // AuthenticateSession middleware NAHI hai, is liye
        // logoutOtherDevices AKELA sessions table ki rows nahi
        // marta - neeche wali DB delete hi asal kill hai, sirf
        // current session id ko chhor kar.
        Auth::logoutOtherDevices($validated['password']);
        // Team 2 (2026-12-15): version barhao taake doosri sessions
        // redis/file driver par bhi marein, sirf database par nahi.
        // Apni session mein naya number likh do, warna khud bhi
        // logout ho jao ge.
        $user->invalidateAllSessions($request->session()->getId());
        $request->session()->put('session_version', (int) $user->fresh()->session_version);

        // Must-change-password (audit Q3, 2026-12-05): user ne apna
        // password khud badal liya - flag clear karo. Flag fillable
        // nahi hai, is liye explicit assignment + save (update() se
        // mass-assignment nahi hoga).
        $user->must_change_password = false;
        $user->save();

        // Round 4 P1 #18: password changes are audited (no password
        // value is ever written to the audit log).
        AuditLog::record('password.changed', $user, null, ['user_id' => $user->id]);

        return back()->with('status', 'password-updated');
    }
}
