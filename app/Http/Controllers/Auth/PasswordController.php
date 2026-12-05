<?php
// Apna password badalne ka controller — sirf apna, kisi aur ka nahi.
namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

/**
 * Apna password badalne ka controller — sirf apna, kisi aur ka nahi.
 */
class PasswordController extends Controller
{
    /**
     * Password badalta hai — pehle purana password check, phir naya (min 12, harf + number).
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('updatePassword', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', Password::min(12)->letters()->numbers(), 'confirmed'],
        ]);

        $request->user()->update([
            'password' => Hash::make($validated['password']),
        ]);

        // Password badalna audit hota hai — sirf user id, password ki value kabhi log nahi hoti.
        // Naya password hash karke save hota hai, asli lafz kabhi database mein nahi rehta.
        AuditLog::record('password.changed', $request->user(), null, ['user_id' => $request->user()->id]);

        return back()->with('status', 'password-updated');
    }
}
