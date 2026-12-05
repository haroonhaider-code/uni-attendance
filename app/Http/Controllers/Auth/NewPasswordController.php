<?php
// Bhoola hua password reset karne ka controller — reset link se aaya token check karta hai.
namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
/**
 * Bhoola hua password reset karne ka controller.
 * Naya password kam se kam 12 harf ka, harf + number lazmi — taake kamzor password na bane.
 */
class NewPasswordController extends Controller
{
    /**
     * Password reset ka form dikhata hai (auth.reset-password view).
     */
    public function create(Request $request): View
    {
        return view('auth.reset-password', ['request' => $request]);
    }

    /**
     * Naya password lagata hai — token aur email check karke password badalta hai; kamyabi par login page.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', Rules\Password::min(12)->letters()->numbers()],
        ]);

        // Password reset ki koshish hoti hai; kamyab ho to naya password save hota hai.
        // Nakam ho to error wapas milta hai, password nahi badalta.
        // remember_token bhi naya banta hai, taake purane "remember me" token bekar ho jayen.
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user) use ($request) {
                $user->forceFill([
                    'password' => Hash::make($request->password),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            }
        );

        // Poora hua reset audit log mein likha jata hai — sirf email, password ya token kabhi nahi.
        // Nakam reset ko "poora hua" keh kar log nahi kiya jata; error waise hi wapas milta hai.
        // Yeh audit is liye hai taake pata chale kis ka password kab badla gaya.
        // Token log karna khatarnak hota — jo token parh le woh password badal sakta hai.
        if ($status == Password::PASSWORD_RESET) {
            AuditLog::record('auth.password_reset_completed', User::where('email', (string) $request->string('email'))->first(), null, [
                'email' => (string) $request->string('email'),
            ]);
        }

        // Kamyab reset par login page par bheja jata hai; nakami par wapas error ke saath.
        // Email wapas form mein bhari rehti hai taake user dobara na likhe.
        // Status message login page par dikhaya jata hai.
        return $status == Password::PASSWORD_RESET
                    ? redirect()->route('login')->with('status', __($status))
                    : back()->withInput($request->only('email'))
                        ->withErrors(['email' => __($status)]);
    }
}
