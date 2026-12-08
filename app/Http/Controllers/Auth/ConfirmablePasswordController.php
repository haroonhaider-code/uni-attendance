<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ConfirmablePasswordController extends Controller
{
    /**
     * Show the confirm password view.
     */
    public function show(): View
    {
        return view('auth.confirm-password');
    }

    /**
     * Confirm the user's password.
     */
    public function store(Request $request): RedirectResponse
    {
        // Security audit Q3 (2026-12-09): lamba password bcrypt
        // tak pahunchnay se pehle hi rok do. Bcrypt sirf pehlay
        // 72 bytes dekhta hai, is liye 72 se lamba password kabhi
        // hash ya check nahi hona chahiye. Yeh validation hai,
        // password ki value kahin save ya log nahi hoti.
        $request->validate(['password' => ['required', 'string', 'max:72']]);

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
