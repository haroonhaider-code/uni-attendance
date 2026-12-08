<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
