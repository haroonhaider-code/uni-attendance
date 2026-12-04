<section>
    {{-- Haroon (voice call 2026-12-04): a plain Employee is VIEW-ONLY —
         name/email are HR-record data. Only Admin / HR / IT / a
         Department Manager may edit their own login name/email here;
         a plain Employee sees them read-only and asks HR or their
         department head for a change. The server enforces the same
         rule (ProfileUpdateRequest + ProfileController). --}}
    @php($canEditIdentity = $user->isAdmin() || $user->isHr() || $user->isIt() || $user->isDepartmentManager())
    <header>
        <h2 class="text-lg font-medium text-slate-900">
            {{ __('Profile Information') }}
        </h2>

        <p class="mt-1 text-sm text-slate-600">
            {{ $canEditIdentity ? __("Update your account's profile information and email address.") : __('Your profile information, as held in your HR record. You can view it here — only HR or your department head can change it.') }}
        </p>
    </header>

    <form id="send-verification" method="post" action="{{ route('verification.send') }}">
        @csrf
    </form>

    <form method="post" action="{{ route('profile.update') }}" class="mt-6 space-y-6">
        @csrf
        @method('patch')

        <div>
            <x-input-label for="name" :value="__('Name')" />
            <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" :value="old('name', $user->name)" required autofocus autocomplete="name" :readonly="! $canEditIdentity" />
            <x-input-error class="mt-2" :messages="$errors->get('name')" />
        </div>

        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" :value="old('email', $user->email)" required autocomplete="username" :readonly="! $canEditIdentity" />
            <x-input-error class="mt-2" :messages="$errors->get('email')" />
            @if(! $canEditIdentity)
                <p class="mt-1 text-xs text-slate-500">{{ __('Your name and email are part of your HR record — ask HR or your department head to change them.') }}</p>
            @endif

            @if ($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail())
                <div>
                    <p class="text-sm mt-2 text-slate-800">
                        {{ __('Your email address is unverified.') }}

                        <button form="send-verification" class="underline text-sm text-slate-600 hover:text-slate-900 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-sky-500">
                            {{ __('Click here to re-send the verification email.') }}
                        </button>
                    </p>

                    @if (session('status') === 'verification-link-sent')
                        <p class="mt-2 font-medium text-sm text-emerald-700">
                            {{ __('A new verification link has been sent to your email address.') }}
                        </p>
                    @endif
                </div>
            @endif
        </div>

        @if($canEditIdentity)
        <div>
            <x-input-label for="current_password" :value="__('Current password (required only if you change your email)')" />
            <x-text-input id="current_password" name="current_password" type="password" class="mt-1 block w-full" autocomplete="current-password" />
            <p class="mt-1 text-xs text-slate-500">{{ __('Leave blank if you are only updating your name. Changing your email needs your current password — it protects the account if this session is left unattended.') }}</p>
            <x-input-error class="mt-2" :messages="$errors->get('current_password')" />
        </div>
        @endif

        {{-- Email notifications preference (Haroon, 2026-12-04): stored
             now, NOT acted on yet. Email sending is OFF, so ticking this
             changes nothing today — when SMTP is enabled later, only
             users who opted in get email notifications. Default OFF. --}}
        <div>
            <label for="email_notifications" class="flex items-start gap-3">
                <input type="hidden" name="email_notifications" value="0">
                <input id="email_notifications" name="email_notifications" type="checkbox" value="1" @checked(old('email_notifications', $user->email_notifications ?? false)) class="mt-1 h-4 w-4 rounded border-slate-300 text-sky-700 focus:ring-sky-500">
                <span>
                    <span class="block text-sm font-medium text-slate-700">{{ __('Email notifications') }}</span>
                    <span class="block text-sm text-slate-600">{{ __('Get leave decisions and reminders by email as well as in the app. Email sending is not enabled yet, so this does nothing until SMTP is configured later.') }}</span>
                </span>
            </label>
            <x-input-error class="mt-2" :messages="$errors->get('email_notifications')" />
        </div>

        <div class="flex items-center gap-4">
            <x-primary-button>{{ __('Save') }}</x-primary-button>

            {{-- Round 5 (Panel Round 4, P5 #2): the inline "Saved." is
                 removed — the global flash in layouts/app.blade.php
                 already says "Profile updated.", one message is enough. --}}
        </div>
    </form>
</section>
