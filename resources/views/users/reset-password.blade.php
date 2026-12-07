<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Reset Password - {{ $user->name }}
        </h2>
        <p class="mt-1 text-sm text-slate-600">Set a new password for {{ $user->email }} ({{ $user->effectiveRole() }}). Tell them the new password directly - it is never shown back after saving. They must set their own password on next login before they can use the system.</p>
        <p class="mt-2 text-sm"><a href="{{ route('dashboard') }}" class="font-medium text-sky-700 underline">&larr; Back to Dashboard</a></p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">

                @if ($errors->any())
                    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl mb-4">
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
                            <input type="password" id="password" name="password" autocomplete="new-password" required class="block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                            <button type="button" onclick="navigator.clipboard.writeText(document.getElementById('password').value); this.textContent = 'Copied'; setTimeout(() => { this.textContent = 'Copy password'; }, 2000);" class="shrink-0 inline-flex items-center rounded-lg bg-white px-3 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Copy password</button>
                        </div>
                        <p class="mt-1 text-sm text-slate-600">Minimum 12 characters, with letters and numbers.</p>
                        <x-password-checklist input="password" />
                    </div>

                    <div>
                        <label for="password_confirmation" class="block text-sm font-medium text-slate-700">Confirm New Password *</label>
                        <input type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                    </div>

                    <div class="flex gap-3">
                        <button type="submit" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Reset Password</button>
                        @can('manage-employees')
                        <a href="{{ route('users.index') }}" class="inline-flex items-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 self-center">Cancel</a>
                        @else
                        {{-- C25: IT ke paas Users list ka access nahi - Cancel dabane par dashboard par jao, dead end par nahi. --}}
                        <a href="{{ route('dashboard') }}" class="inline-flex items-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 self-center">Cancel</a>
                        @endcan
                    </div>
                </form>

            </div>
        </div>
    </div>
</x-app-layout>
