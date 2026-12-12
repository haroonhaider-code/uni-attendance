{{--
    Two-factor challenge page (Haroon, 2026-12-06 - A1, TOTP).

    Login ke baad dikhta hai - sirf un users ko jinhon ne 2FA confirm
    kiya hai (EnsureTwoFactorAuthenticated middleware yahan bhejta
    hai). Code galat ho to wapas yahin aata hai; "This is not me" se
    logout hota hai - challenge se bachne ka rasta nahi, bina code ke
    aage nahi ja sakta.

    Yeh page enrolment NAHI hai (QR/secret yahan nahi) aur password
    reset NAHI karta - sirf code verify karta hai.
--}}
<x-guest-layout>
    <div class="mb-4 text-sm text-slate-600">
        Two-factor authentication is enabled on your account. Enter the 6-digit code from your authenticator app - or one of your recovery codes if you lost your phone.
    </div>

    @if ($errors->any())
        <div class="mb-4 text-sm font-medium text-red-700 bg-red-50 border border-red-200 rounded-lg px-4 py-3" role="alert">
            <ul class="list-disc list-inside">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('two-factor-challenge.verify') }}">
        @csrf

        <div>
            <x-input-label for="code" :value="__('Authentication code *')" />
            <x-text-input id="code" class="block mt-1 w-full" type="text" name="code" required autofocus inputmode="numeric" autocomplete="one-time-code" maxlength="20" placeholder="123456 or XXXX-XXXXX" :aria-invalid="$errors->has('code') ? 'true' : 'false'" :aria-describedby="$errors->has('code') ? 'code-error' : null" />
            <x-input-error id="code-error" :messages="$errors->get('code')" class="mt-1 w-full" />
        </div>

        <div class="flex items-center justify-end mt-4">
            <x-primary-button>
                {{ __('Verify and continue') }}
            </x-primary-button>
        </div>
    </form>

    <form method="POST" action="{{ route('logout') }}" class="mt-6 text-center">
        @csrf
        <button type="submit" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline hover:text-slate-900 rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600">This is not me - log out</button>
    </form>
</x-guest-layout>
