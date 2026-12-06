<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h2 class="mt-1 font-semibold text-2xl text-slate-900 leading-tight">
            {{ __('Profile') }}
        </h2>
        <p class="mt-1 text-sm text-slate-600">Your name, email, password and account.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            {{-- Must-change-password (audit Q3, 2026-12-05): sirf tab dikhao jab session mein
                 must-change flag ho — matlab Admin ne account banaya tha aur yeh pehli login hai.
                 Password form "Change Password" button ke peechay chhupa hai; yeh notice user ko
                 batata hai ke aagay barhnay se pehle password badalna lazmi hai. --}}
            @if (session('must_change_password'))
                <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 shadow-sm sm:p-5" role="alert">
                    <p class="text-sm font-semibold text-amber-900">{{ __('Please change your password to continue') }}</p>
                    <p class="mt-1 text-sm text-amber-800">{{ __('This is your first login with a password set by an Admin. Please set your own password below using the') }} <a href="{{ route('profile.edit', ['section' => 'password']) }}#password" class="font-semibold text-amber-900 underline hover:text-amber-950 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-600 rounded">{{ __('Change Password form') }} &rarr;</a> {{ __('— you cannot use the rest of the system until you do.') }}</p>
                </div>
            @endif
            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                <div class="max-w-xl">
                    @include('profile.partials.update-profile-photo-form')
                </div>
            </div>

            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                <div class="max-w-xl">
                    @include('profile.partials.update-profile-information-form')
                </div>
            </div>

            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                <div class="max-w-xl">
                    @include('profile.partials.update-password-form')
                </div>
            </div>

            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                <div class="max-w-xl">
                    @include('profile.partials.delete-user-form')
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
