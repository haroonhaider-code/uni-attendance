<x-guest-layout>
    {{-- Account user ne khud sign up kar ke nahi banaya - admin ne banaya hai. Is liye "Thanks for signing up" wali line nahi, yeh line hai: apne account ki email verify karo. --}}
    <div class="mb-4 text-sm text-slate-600">
        {{ __('Your admin created your account - please verify the email address on your account by clicking on the link we just emailed to you. If you didn\'t receive the email, we will gladly send you another.') }}
    </div>

    @if (session('status') == 'verification-link-sent')
        <div class="mb-4 font-medium text-sm text-emerald-700">
            {{ __('A new verification link has been sent to the email address on your account.') }}
        </div>
    @endif

    <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <form method="POST" action="{{ route('verification.send') }}">
            @csrf

            <div>
                <x-primary-button class="w-full justify-center sm:w-auto">
                    {{ __('Resend Verification Email') }}
                </x-primary-button>
            </div>
        </form>

        <form method="POST" action="{{ route('logout') }}" class="text-center sm:text-left">
            @csrf

            <button type="submit" class="inline-flex min-h-11 items-center px-1 -mx-1 underline text-sm text-slate-600 hover:text-slate-900 rounded-lg focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-sky-600">
                {{ __('Log Out') }}
            </button>
        </form>
    </div>
</x-guest-layout>
