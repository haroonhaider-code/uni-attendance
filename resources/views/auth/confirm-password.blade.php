<x-guest-layout>
    <div class="mb-4 text-sm text-slate-600">
        {{-- E9: pehle generic tha - user ko nahi pata tha kis cheez ke liye password confirm kar raha hai. Ab wahi page dikhta hai jahan confirm ke baad wapas jana hai. --}}
        @php $intendedPath = session('url.intended') ? parse_url(session('url.intended'), PHP_URL_PATH) : null; @endphp
        {{ __('Please confirm your password to continue') }}@if($intendedPath) {{ __('to') }} <strong>{{ $intendedPath }}</strong>@endif. {{ __('You will return there right after confirming.') }}
    </div>

    <form method="POST" action="{{ route('password.confirm') }}">
        @csrf

        <p class="text-xs text-slate-600">{{ __('* Required') }}</p>

        <!-- Password -->
        <div class="mt-2">
            <x-input-label for="password" :value="__('Password *')" />

            <x-text-input id="password" class="block mt-1 w-full"
                            type="password"
                            name="password"
                            required autocomplete="current-password" :aria-invalid="$errors->has('password') ? 'true' : 'false'" :aria-describedby="$errors->has('password') ? 'password-error' : null" />

            <x-input-error id="password-error" :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div class="flex justify-end mt-4">
            <x-primary-button class="w-full justify-center sm:w-auto">
                {{ __('Confirm') }}
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
