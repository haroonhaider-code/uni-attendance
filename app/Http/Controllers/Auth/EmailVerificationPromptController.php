<?php
// Email verify karne ka prompt dikhata hai — verified ho to seedha dashboard bhejta hai.
namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Email verify karne ka prompt dikhata hai — verified ho to seedha dashboard bhejta hai.
 */
class EmailVerificationPromptController extends Controller
{
    /**
     * Email verified ho to dashboard, warna verify-email page dikhata hai.
     */
    public function __invoke(Request $request): RedirectResponse|View
    {
        return $request->user()->hasVerifiedEmail()
                    ? redirect()->intended(route('dashboard', absolute: false))
                    : view('auth.verify-email');
    }
}
