<?php
// Hassas kaam se pehle password dobara confirm karwata hai — jaise password badalna.
namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Hassas kaam se pehle password dobara confirm karwata hai — jaise password badalna.
 */
class ConfirmablePasswordController extends Controller
{
    /**
     * Password confirm karne ka form dikhata hai (auth.confirm-password view).
     */
    public function show(): View
    {
        return view('auth.confirm-password');
    }

    /**
     * Password check karta hai; sahi ho to session mein 'auth.password_confirmed_at' likhta hai.
     */
    public function store(Request $request): RedirectResponse
    {
        if (! Auth::guard('web')->validate([
            'email' => $request->user()->email,
            'password' => $request->password,
        ])) {
            throw ValidationException::withMessages([
                'password' => __('auth.password'),
            ]);
        }

        $request->session()->put('auth.password_confirmed_at', time());

        return redirect()->intended(route('dashboard', absolute: false));
    }
}
