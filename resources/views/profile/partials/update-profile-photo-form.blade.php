{{--
    Profile photo form (Haroon, 2026-12-04): upload / remove your own
    profile picture. This is a plain photo only - NOT a fingerprint
    or biometric image. JPG/PNG/WebP, max 2 MB. Only you can change
    your own photo; admins/HR change an employee's photo from the
    employee edit page instead.
--}}
<section>
    <header>
        <h2 class="text-lg font-medium text-slate-900">
            {{ __('Profile Photo') }}
        </h2>

        <p class="mt-1 text-sm text-slate-600">
            {{ __('Your picture shown next to your name - in the top bar, on dashboards and in employee lists. JPG, PNG or WebP, max 2 MB. This is only a profile picture, not a fingerprint.') }}
        </p>
    </header>

    <div class="mt-6 flex items-center gap-4">
        <x-profile-photo :photo="$user->photoUrl()" :name="$user->name" size="h-20 w-20" />
        <div class="text-sm text-slate-600">
            @if($user->photoUrl())
                <p class="font-medium text-slate-900">{{ __('Photo uploaded') }}</p>
                <p>{{ __('Upload a new one to replace it, or remove it to go back to your initials.') }}</p>
            @else
                <p class="font-medium text-slate-900">{{ __('No photo yet') }}</p>
                <p class="italic text-slate-500">{{ __('Not set - your initials are shown until you upload a photo.') }}</p>
            @endif
        </div>
    </div>

    <form method="post" action="{{ route('profile.photo.update') }}" enctype="multipart/form-data" class="mt-6 space-y-4">
        @csrf
        <div>
            <x-input-label for="photo" :value="__('Upload a photo')" />
            <input id="photo" name="photo" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" class="mt-1 block w-full text-sm text-slate-600 file:mr-4 file:rounded-lg file:border-0 file:bg-sky-700 file:px-4 file:py-2.5 file:text-sm file:font-semibold file:text-white hover:file:bg-sky-800" @error('photo') aria-invalid="true" aria-describedby="photo-error" @enderror>
            <x-input-error id="photo-error" class="mt-2" :messages="$errors->get('photo')" />
        </div>

        <div class="flex items-center gap-4">
            <x-primary-button>{{ __('Save Photo') }}</x-primary-button>
        </div>
    </form>

    @if($user->photoUrl())
        <form method="post" action="{{ route('profile.photo.remove') }}" class="mt-4">
            @csrf
            @method('delete')
            <button type="submit" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm font-semibold text-red-700 underline hover:text-red-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">{{ __('Remove photo') }}</button>
        </form>
    @endif
</section>
