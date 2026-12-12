<x-guest-layout>
    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}">
        @csrf

        <p class="text-xs text-slate-600">{{ __('* Required') }}</p>

        <!-- Email Address -->
        <div class="mt-2">
            <x-input-label for="email" :value="__('Email *')" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" :aria-invalid="$errors->has('email') ? 'true' : 'false'" :aria-describedby="$errors->has('email') ? 'email-error' : null" />
            <x-input-error id="email-error" :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Password -->
        <div class="mt-4">
            <x-input-label for="password" :value="__('Password *')" />

            <x-text-input id="password" class="block mt-1 w-full"
                            type="password"
                            name="password"
                            required autocomplete="current-password" :aria-invalid="$errors->has('password') ? 'true' : 'false'" :aria-describedby="$errors->has('password') ? 'password-error' : null" />

            <x-input-error id="password-error" :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Remember Me -->
        <div class="block mt-4">
            <label for="remember_me" class="inline-flex items-center min-h-11 cursor-pointer py-2">
                <input id="remember_me" type="checkbox" class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600" name="remember">
                <span class="ms-2 text-sm text-slate-600">{{ __('Remember me') }}</span>
            </label>
        </div>

        <div class="flex flex-col-reverse gap-3 mt-4 sm:flex-row sm:items-center sm:justify-end">
            @if (Route::has('password.request'))
                <a class="inline-flex min-h-11 items-center px-1 -mx-1 underline text-sm text-center text-slate-600 hover:text-slate-900 rounded-lg focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-sky-600 sm:text-start" href="{{ route('password.request') }}">
                    {{ __('Forgot your password?') }}
                </a>
            @endif

            <x-primary-button class="w-full justify-center sm:w-auto sm:ms-3">
                {{ __('Log in') }}
            </x-primary-button>
        </div>
    </form>

    {{-- Registration band hai (register routes commented out) - account khud nahi banta, sirf admin banata hai. Is liye yahan "Register" link nahi, yeh line hai. --}}
    <p class="mt-4 text-center text-sm text-slate-600 sm:text-start">{{ __('No account? Ask an admin to create one.') }}</p>
</x-guest-layout>
