<?php
// "Password bhool gaya" — reset link mangwane ka controller.
namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
/**
 * "Password bhool gaya" — reset link mangwane ka controller.
 * Jawab hamesha aik jaisa milta hai, chahe email maujood ho ya na ho — taake koi yeh na jaan sake ke account hai ya nahi.
 */
class PasswordResetLinkController extends Controller
{
    /**
     * Reset link mangwane ka form dikhata hai (auth.forgot-password view).
     */
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Reset link bhejta hai — email par link jata hai, jawab hamesha aik jaisa rehta hai.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        // Reset link bheja jata hai; jawab hamesha aik jaisa rehta hai.
        // Aik jaisa jawab is liye: agar unknown email par alag message milta,
        // to koi yeh jaan sakta ke kis email ka account hai (user enumeration).
        // Is liye kabhi nahi bataya jata ke email mili ya nahi.
        // Link sirf us email par jata hai jo account se juri ho.
        // Token kabhi jawab ya log mein nahi aata.

        // Reset ki darkhwast audit log mein likhi jati hai — sirf email, token kabhi nahi.
        // Audit maujood aur ghair-maujood dono email par hota hai, aur jawab phir bhi aik jaisa rehta hai,
        // taake audit se bhi account ka pata na chale.
        // Pehle audit mein 'sent' (bheja gaya ya nahi) bhi likha jata tha —
        // woh flag asal mein yahi bata deta tha ke account hai ya nahi,
        // aur audit log parhne wala koi bhi yeh dekh sakta tha.
        // Is liye woh flag hata diya gaya: ab sirf yeh likha jata hai ke reset mangwa gaya,
        // nateeja kabhi nahi.
        // Yeh audit is liye hai taake ghalat istemal ka pata chal sake.
        // Token sirf email ke andar jata hai, kahin aur nahi.
        Password::sendResetLink($request->only('email'));

        AuditLog::record('auth.password_reset_requested', User::where('email', (string) $request->string('email'))->first(), null, [
            'email' => (string) $request->string('email'),
        ]);

        return back()->with('status', 'If an account exists for this email address, a password reset link has been sent.');
    }
}
