{{-- Haroon (voice call 2026-12-04): the password form must NOT sit
     open on the Profile page. Only a "Change Password" button shows —
     the user clicks it and the form opens. Collapsed by default; it
     opens on load only when the nav "Change Password" link brought
     the user here (#password hash) or when a password error just
     came back, so the error is visible. Alpine is already loaded
     (Breeze navigation / modals use it). --}}
<section id="password" class="scroll-mt-20" x-data="{ open: {{ $errors->updatePassword->any() ? 'true' : 'false' }} || window.location.hash === '#password' }" x-init="window.addEventListener('hashchange', () => { if (window.location.hash === '#password') open = true })">
    <header>
        <h2 class="text-lg font-medium text-slate-900">
            {{ __('Change Password') }}
        </h2>

        <p class="mt-1 text-sm text-slate-600">
            {{ __('Change the password you use to log in.') }}
        </p>
    </header>

    <div class="mt-4">
        <x-primary-button type="button" @click="open = ! open">
            <span x-text="open ? '{{ __('Hide password form') }}' : '{{ __('Change Password') }}'">{{ __('Change Password') }}</span>
        </x-primary-button>
    </div>

    <div x-show="open" style="display: none;">
        <p class="mt-4 text-sm text-slate-600">
            {{ __('Ensure your account is using a long, random password to stay secure.') }}
        </p>

        <p class="mt-1 text-sm text-slate-600">
            {{ __('Your new password must be at least 12 characters and include both letters and numbers.') }}
        </p>

        <form method="post" action="{{ route('password.update') }}" class="mt-6 space-y-6">
            @csrf
            @method('put')

            <div>
                <x-input-label for="update_password_current_password" :value="__('Current Password')" />
                <x-text-input id="update_password_current_password" name="current_password" type="password" class="mt-1 block w-full" autocomplete="current-password" />
                <x-input-error :messages="$errors->updatePassword->get('current_password')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="update_password_password" :value="__('New Password')" />
                <x-text-input id="update_password_password" name="password" type="password" class="mt-1 block w-full" autocomplete="new-password" />
                <x-input-error :messages="$errors->updatePassword->get('password')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="update_password_password_confirmation" :value="__('Confirm Password')" />
                <x-text-input id="update_password_password_confirmation" name="password_confirmation" type="password" class="mt-1 block w-full" autocomplete="new-password" />
                <x-input-error :messages="$errors->updatePassword->get('password_confirmation')" class="mt-2" />
            </div>

            <div class="flex items-center gap-4">
                <x-primary-button>{{ __('Update Password') }}</x-primary-button>

                {{-- Round 5 (Panel Round 4, P5 #2): the inline "Saved." is
                     removed — the global flash in layouts/app.blade.php
                     already says "Password updated.", one message is enough. --}}
            </div>
        </form>
    </div>
</section>
