<x-guest-layout>
    <div class="mb-4 text-sm text-slate-600">
        {{ __('Registration is disabled. New accounts are created by the admin.') }}
    </div>

    <div class="flex flex-col-reverse gap-3 mt-4 sm:flex-row sm:items-center sm:justify-end">
        <a class="underline text-sm text-center text-slate-600 hover:text-slate-900 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-sky-500 sm:text-start" href="{{ route('login') }}">
            {{ __('Already registered?') }}
        </a>

        <a href="{{ route('login') }}" class="inline-flex w-full items-center justify-center rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 sm:w-auto sm:ms-4">
            {{ __('Log in') }}
        </a>
    </div>
</x-guest-layout>
