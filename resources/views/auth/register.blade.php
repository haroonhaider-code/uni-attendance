<x-guest-layout>
    <div class="mb-4 text-sm text-gray-600">
        {{ __('Registration is disabled. New accounts are created by the admin.') }}
    </div>

    <div class="flex items-center justify-end mt-4">
        <a class="underline text-sm text-gray-600 hover:text-gray-900 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500" href="{{ route('login') }}">
            {{ __('Already registered?') }}
        </a>

        <x-primary-button class="ms-4">
            <a href="{{ route('login') }}">{{ __('Log in') }}</a>
        </x-primary-button>
    </div>
</x-guest-layout>
