{{-- Haroon (voice call 2026-12-04): the password form must NOT sit
     open on the Profile page. Only a "Change Password" button shows -
     the user clicks it and the form opens. Collapsed by default; it
     opens on load only when the nav "Change Password" link brought
     the user here (#password hash) or when a password error just
     came back, so the error is visible. Alpine is already loaded
     (Breeze navigation / modals use it).
     Master Report 8 (Team 3) no-JS fallback: the form used to be
     hidden behind x-show + a hardcoded display:none - when Alpine
     never loads (no npm build after a pull) the button does nothing
     and the password can NEVER be changed. Now (1) the server
     renders it OPEN when ?section=password (the nav link passes it)
     or on password errors, so the plain link below works with no JS
     at all; (2) the hiding is a :class binding, not a hardcoded
     display:none - with no Alpine the class never applies and the
     form stays visible. --}}
<section id="password" class="scroll-mt-20" x-data="{ open: {{ $errors->updatePassword->any() || request('section') === 'password' ? 'true' : 'false' }} || window.location.hash === '#password' }" x-init="window.addEventListener('hashchange', () => { if (window.location.hash === '#password') open = true })">
    <header>
        <h2 class="text-lg font-medium text-slate-900">
            {{ __('Change Password') }}
        </h2>

        <p class="mt-1 text-sm text-slate-600">
            {{ __('Change the password you use to log in.') }}
        </p>
    </header>

    <div class="mt-4">
        <x-primary-button type="button" x-on:click="open = ! open">
            <span x-text="open ? '{{ __('Hide password form') }}' : '{{ __('Change Password') }}'">{{ __('Change Password') }}</span>
        </x-primary-button>
        <p class="mt-2 text-xs text-slate-600">
            <a href="{{ route('profile.edit', ['section' => 'password']) }}" class="inline-flex min-h-11 items-center px-1 -mx-1 font-medium text-sky-700 underline rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600">{{ __('Open the password form') }}</a>
        </p>
    </div>

    <div :class="{ 'hidden': ! open }" class="mt-6 border-t border-slate-100 pt-2">
        <p class="mt-4 text-sm text-slate-600">
            {{ __('Your new password must be at least 12 characters and include both letters and numbers.') }}
        </p>

        <form method="post" action="{{ route('password.update') }}" class="mt-6 space-y-6">
            @csrf
            @method('put')

            {{-- "*" wale fields lazmi hain. "Long, random password" wali line hata di gayi hai (H3) - checklist hi asal rule batata hai: 12+ letters + numbers, no uppercase/special. --}}
            <p class="text-xs text-slate-600">{{ __('* Required') }}</p>
            <div>
                <x-input-label for="update_password_current_password" :value="__('Current Password *')" />
                <x-text-input id="update_password_current_password" name="current_password" required type="password" class="mt-1 block w-full" autocomplete="current-password" :aria-invalid="$errors->updatePassword->has('current_password') ? 'true' : 'false'" :aria-describedby="$errors->updatePassword->has('current_password') ? 'update_password_current_password-error' : null" />
                <x-input-error id="update_password_current_password-error" :messages="$errors->updatePassword->get('current_password')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="update_password_password" :value="__('New Password *')" />
                <x-text-input id="update_password_password" name="password" required type="password" class="mt-1 block w-full" autocomplete="new-password" :aria-invalid="$errors->updatePassword->has('password') ? 'true' : 'false'" :aria-describedby="$errors->updatePassword->has('password') ? 'update_password_password-error' : null" />
                <x-password-checklist input="update_password_password" />
                <x-input-error id="update_password_password-error" :messages="$errors->updatePassword->get('password')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="update_password_password_confirmation" :value="__('Confirm Password *')" />
                <x-text-input id="update_password_password_confirmation" name="password_confirmation" required type="password" class="mt-1 block w-full" autocomplete="new-password" :aria-invalid="$errors->updatePassword->has('password_confirmation') ? 'true' : 'false'" :aria-describedby="$errors->updatePassword->has('password_confirmation') ? 'update_password_password_confirmation-error' : null" />
                <x-input-error id="update_password_password_confirmation-error" :messages="$errors->updatePassword->get('password_confirmation')" class="mt-2" />
            </div>

            <div class="flex items-center gap-4">
                <x-primary-button>{{ __('Update Password') }}</x-primary-button>

                {{-- Round 5 (Panel Round 4, P5 #2): the inline "Saved." is
                     removed - the global flash in layouts/app.blade.php
                     already says "Password updated.", one message is enough. --}}
            </div>
        </form>
    </div>
</section>
