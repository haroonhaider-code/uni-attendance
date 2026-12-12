<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Reset Password - {{ $user->name }}
        </h1>
        <p class="mt-1 text-sm text-slate-600">Set a new password for {{ $user->email }} ({{ $user->effectiveRole() }}). Tell them the new password directly - it is never shown again.</p>
        <p class="mt-2 text-sm"><a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 font-medium text-sky-700 underline rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600">&larr; Back to Dashboard</a></p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">

                @if ($errors->any())
                    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl mb-4" role="alert">
                        <ul class="list-disc pl-5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('users.reset-password.update', $user) }}" class="space-y-4">
                    @csrf

                    <p class="text-xs text-slate-600">* Required</p>

                    <div>
                        <label for="password" class="block text-sm font-medium text-slate-700">New Password *</label>
                        <div class="mt-1 flex gap-2">
                            <input type="password" id="password" name="password" autocomplete="new-password" required class="block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                            <x-input-error id="password-error" :messages="$errors->get('password')" class="mt-1 w-full" />
                            <x-secondary-button data-copy-target="password" class="shrink-0">Copy password</x-secondary-button>
                        </div>
                        <p class="mt-1 text-sm text-slate-600">Minimum 12 characters, with letters and numbers.</p>
                        <x-password-checklist input="password" />
                    </div>

                    <div>
                        <label for="password_confirmation" class="block text-sm font-medium text-slate-700">Confirm New Password *</label>
                        <input type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('password_confirmation') aria-invalid="true" aria-describedby="password_confirmation-error" @enderror>
                        <x-input-error id="password_confirmation-error" :messages="$errors->get('password_confirmation')" class="mt-1 w-full" />
                    </div>

                    <div class="flex gap-3">
                        <x-primary-button>Reset Password</x-primary-button>
                        @can('manage-employees')
                        <a href="{{ route('users.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50 self-center">Cancel</a>
                        @else
                        {{-- C25: IT ke paas Users list ka access nahi - Cancel dabane par dashboard par jao, dead end par nahi. --}}
                        <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50 self-center">Cancel</a>
                        @endcan
                    </div>
                </form>

            </div>
        </div>
    </div>
</x-app-layout>
