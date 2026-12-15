<section class="space-y-6">
    {{-- Danger zone laal hai taake ghalti se click na ho - account delete permanent hai, aur aakhri super_admin khud ko delete nahi kar sakta (neeche guard hai). --}}
    <div class="rounded-xl border border-red-300 bg-red-50/60 p-5 sm:p-6 space-y-6">
    <header>
        <h2 class="text-lg font-medium text-red-800">
            {{ __('Danger zone') }}
        </h2>

        <p class="mt-1 text-sm font-medium text-slate-900">
            {{ __('Delete Account') }}
        </p>

        <p class="mt-1 text-sm text-slate-600">
            {{ __('Once your account is deleted, all of its resources and data will be permanently deleted. Before deleting your account, please download any data or information that you wish to retain.') }}
        </p>

        @if ($isLastSuperAdmin ?? false)
            <p class="mt-3 rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-800">
                {{ __('You are the last super_admin. Deleting this account is not allowed - make someone else a super_admin first, or the system would be left with no super admin.') }}
            </p>
        @endif
    </header>

    <x-danger-button
        x-data=""
        x-on:click.prevent="$dispatch('open-modal', 'confirm-user-deletion')"
    >{{ __('Delete Account') }}</x-danger-button>
    </div>

    <x-modal name="confirm-user-deletion" :show="$errors->userDeletion->isNotEmpty()" focusable>
        <form method="post" action="{{ route('profile.destroy') }}" class="p-6">
            @csrf
            @method('delete')

            <p class="text-xs text-slate-600">{{ __('* Required') }}</p>

            <h2 id="modal-title-confirm-user-deletion" class="mt-2 text-lg font-medium text-slate-900">
                {{ __('Are you sure you want to delete your account?') }}
            </h2>

            <p class="mt-1 text-sm text-slate-600">
                {{ __('Once your account is deleted, all of its resources and data will be permanently deleted. Please enter your password to confirm you would like to permanently delete your account.') }}
            </p>

            <div class="mt-6">
                <x-input-label for="delete_password" value="{{ __('Password *') }}" />

                <x-text-input
                    id="delete_password"
                    name="password" required
                    type="password"
                    autocomplete="current-password"
                    class="mt-1 block w-3/4"
                    placeholder="{{ __('Password') }}" :aria-invalid="$errors->userDeletion->has('password') ? 'true' : 'false'" :aria-describedby="$errors->userDeletion->has('password') ? 'delete_password-error' : null" />

                <x-input-error id="delete_password-error" :messages="$errors->userDeletion->get('password')" class="mt-2" />
            </div>

            <div class="mt-6 flex justify-end">
                <x-secondary-button x-on:click="$dispatch('close')">
                    {{ __('Cancel') }}
                </x-secondary-button>

                <x-danger-button class="ms-3">
                    {{ __('Delete Account') }}
                </x-danger-button>
            </div>
        </form>
    </x-modal>
</section>
