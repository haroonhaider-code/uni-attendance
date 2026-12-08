<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class NewPasswordController extends Controller
{
    /**
     * Display the password reset view.
     */
    public function create(Request $request): View
    {
        return view('auth.reset-password', ['request' => $request]);
    }

    /**
     * Handle an incoming new password request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'max:72', 'confirmed', Rules\Password::min(12)->letters()->numbers()],
        ]);

        // Here we will attempt to reset the user's password. If it is successful we
        // will update the password on an actual user model and persist it to the
        // database. Otherwise we will parse the error and return the response.
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user) use ($request) {
                $user->forceFill([
                    'password' => Hash::make($request->password),
                    'remember_token' => Str::random(60),
                ])->save();

                // Q6 fix (security audit, 2026-12-08): email-link
                // reset ke baad user ki SAARE sessions khatam karo -
                // remember_token rotate karna kafi NAHI tha, chori
                // shuda session tab bhi zinda rehta tha. Reset wali
                // request guest ki hoti hai, is liye current session
                // bachane ka sawal hi nahi: target har jagah logout
                // hota hai, yahi intended effect hai.
                DB::table('sessions')->where('user_id', $user->id)->delete();

                // Must-change-password (audit Q3, 2026-12-05): emailed
                // reset link se user ne password KHUD chuna hai - Admin
                // ka diya hua password ab nahi raha, is liye flag
                // clear karo (explicit assignment; flag fillable nahi hai).
                $user->must_change_password = false;
                $user->save();

                event(new PasswordReset($user));
            }
        );

        // Round 6 (Panel Round 5 backlog - password-reset audit):
        // a completed reset is audit-logged (email only, never the
        // password or token). A failed reset is NOT logged as a
        // completion - the token/email error is returned as before.
        if ($status == Password::PASSWORD_RESET) {
            AuditLog::record('auth.password_reset_completed', User::where('email', (string) $request->string('email'))->first(), null, [
                'email' => (string) $request->string('email'),
            ]);
        }

        // If the password was successfully reset, we will redirect the user back to
        // the application's home authenticated view. If there is an error we can
        // redirect them back to where they came from with their error message.
        return $status == Password::PASSWORD_RESET
                    ? redirect()->route('login')->with('status', __($status))
                    : back()->withInput($request->only('email'))
                        ->withErrors(['email' => __($status)]);
    }
}
