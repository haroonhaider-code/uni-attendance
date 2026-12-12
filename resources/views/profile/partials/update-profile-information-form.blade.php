<section>
    {{-- Round 8 fix (Panel + Role), cleaned up in Round 3 (Role
         re-test): NOBODY edits their OWN login identity here - not
         even Admin / HR / IT / a Department Manager (PATCH /profile
         was the bypass around the employee-record self-edit lock).
         Name/email are HR-record data, readonly for EVERYONE, with
         no role branching at all - the old role switch is removed
         entirely, so no role can ever render these fields
         editable again. Identity changes go through the employee
         edit path (Admin/HR/IT, or a DM for somebody else in their
         own department) - never for oneself, never here. The server
         enforces the same rule (ProfileUpdateRequest +
         ProfileController force the stored name/email back for
         every role). The current-password field is gone from this
         form: the only change allowed here is the
         email_notifications preference, and that needs no password. --}}
    <header>
        <h2 class="text-lg font-medium text-slate-900">
            {{ __('Profile Information') }}
        </h2>

        <p class="mt-1 text-sm text-slate-600">
            {{ __('Your profile information, as held in your HR record. You can view it here - only HR or your department head can change it.') }}
        </p>
    </header>

    <form id="send-verification" method="post" action="{{ route('verification.send') }}">
        @csrf
    </form>

    <form method="post" action="{{ route('profile.update') }}" class="mt-6 space-y-6">
        @csrf
        @method('patch')

        {{-- Naam/email yahan sirf dikhte hain, input nahi - yeh HR record ka data hai, profile se badalta nahi. Badalna ho to HR ya department head se kaho (neeche wali line bhi yahi kehti hai). --}}
        <div>
            <p class="text-sm font-medium text-slate-700">{{ __('Name') }}</p>
            <p class="mt-1 text-sm text-slate-900">{{ $user->name }}</p>
        </div>

        <div>
            <p class="text-sm font-medium text-slate-700">{{ __('Email') }}</p>
            <p class="mt-1 text-sm text-slate-900">{{ $user->email }}</p>
            <p class="mt-1 text-xs text-slate-600">{{ __('Your name and email are part of your HR record - ask HR or your department head to change them.') }}</p>

            @if ($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail())
                <div class="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2">
                    <p class="text-sm text-amber-900">
                        {{ __('Your email address is unverified.') }}

                        <button form="send-verification" class="inline-flex min-h-11 items-center px-1 -mx-1 underline text-sm text-amber-800 hover:text-amber-900 rounded-lg focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-sky-600">
                            {{ __('Click here to re-send the verification email.') }}
                        </button>
                    </p>

                    @if (session('status') === 'verification-link-sent')
                        <p class="mt-1 font-medium text-sm text-emerald-700">
                            {{ __('A new verification link has been sent to your email address.') }}
                        </p>
                    @endif
                </div>
            @endif
        </div>

        {{-- Email notifications preference (Haroon, 2026-12-04): stored
             now, NOT acted on yet. Email sending is OFF, so ticking this
             changes nothing today - when SMTP is enabled later, only
             users who opted in get email notifications. Default OFF.
             This is the ONLY field on this form the user may change,
             and changing it needs no current password. --}}
        <div>
            <label for="email_notifications" class="flex items-start gap-3 min-h-11 cursor-pointer py-2">
                <input type="hidden" name="email_notifications" value="0">
                <input id="email_notifications" name="email_notifications" type="checkbox" value="1" @checked(old('email_notifications', $user->email_notifications ?? false)) class="mt-1 h-5 w-5 rounded border-slate-400 text-sky-700 focus:ring-sky-600" @error('email_notifications') aria-invalid="true" aria-describedby="email_notifications-error" @enderror>
                <span>
                    <span class="block text-sm font-medium text-slate-700">{{ __('Email notifications') }}</span>
                    <span class="block text-sm text-slate-600">{{ __('Get leave decisions and reminders by email as well as in the app. We\'ll use this once email is enabled.') }}</span>
                </span>
            </label>
            <x-input-error id="email_notifications-error" class="mt-2" :messages="$errors->get('email_notifications')" />
        </div>

        <div class="flex items-center gap-4">
            <x-primary-button>{{ __('Save notification preference') }}</x-primary-button>

            {{-- Round 5 (Panel Round 4, P5 #2): the inline "Saved." is
                 removed - the global flash in layouts/app.blade.php
                 already says "Profile updated.", one message is enough. --}}
        </div>
    </form>
</section>
