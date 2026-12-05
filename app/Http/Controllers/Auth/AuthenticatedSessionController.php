<?php
// Login / logout ka controller — login page dikhana, login karna aur logout yahin se hota hai.
namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
/**
 * Login / logout ka controller.
 * Har kamyab login/logout audit log mein likha jata hai (kaun, kab) — password kabhi nahi.
 */
class AuthenticatedSessionController extends Controller
{
    /**
     * Login page dikhata hai (auth.login view).
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Login request sambhalta hai — LoginRequest authenticate karta hai, phir session regenerate hoti hai.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        // Kamyab login audit hota hai — kaun aur kab; password kabhi log nahi hota.
        // Audit mein sirf email likhi jati hai, password nahi.
        // Failed logins + lockouts are audited
        // and notified to Admin/IT by LoginSecurityListener
        // (Failed / Lockout events — see AppServiceProvider::boot).
        AuditLog::record('auth.login', $request->user(), null, ['email' => $request->user()->email]);

        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Logout karta hai — session khatam karke home page par bhejta hai.
     */
    public function destroy(Request $request): RedirectResponse
    {
        // Logout audit logout se PEHLE likha jata hai, warna auth()->id() nahi milta.
        // Sirf tab jab koi user login ho — bina login ke kuch log nahi hota.
        if ($request->user()) {
            AuditLog::record('auth.logout', $request->user(), null, ['email' => $request->user()->email]);
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
