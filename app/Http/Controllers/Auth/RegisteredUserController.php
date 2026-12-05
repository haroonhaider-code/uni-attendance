<?php
// Aam (public) registration BAND hai — naye login sirf Admin banata hai (UserController se).
namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
/**
 * Aam (public) registration BAND hai — naye login sirf Admin banata hai (UserController se).
 * Neeche wala code sirf hifazat ke liye pada hai; store() pehli line par hi 404 deta hai.
 */
class RegisteredUserController extends Controller
{
    /**
     * Register page dikhata hai — route band hone ki wajah se yeh aam tor par khulta hi nahi.
     */
    public function create(): View
    {
        return view('auth.register');
    }

    /**
     * Registration request sambhalta hai — lekin public registration band hai, is liye hamesha 404.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        // Public registration BAND hai (routes/auth.php mein routes band hain).
        // Doosri hifazat: agar route ghalti se khul bhi jaye, yahan account ban hi nahi sakta.
        // Naye account sirf Admin banata hai — UserController::store() se.
        abort(404);

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
        ]);

        event(new Registered($user));

        Auth::login($user);

        return redirect(route('dashboard', absolute: false));
    }
}
