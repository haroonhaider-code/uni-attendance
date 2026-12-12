<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">&larr; Back to Dashboard</a>
        <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Auto Check-Out Settings
        </h1>
        <p class="mt-1 text-sm text-slate-600">If an employee forgets to check out, the system checks them out at shift end (+ grace).</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            {{-- UX review must-fix 2 (2026-12-12): success/error ka
                 message ab sirf layout mein ek dafa dikhta hai.
                 Yahan apna block dobara NAHI lagana, warna wohi
                 message do dafa aayega. --}}


            @if ($errors->any())
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl" role="alert">
                    <ul class="list-disc pl-5 text-sm">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <p class="text-sm text-slate-600 mb-4">
                    Always marked <strong>Auto check-out</strong> - never a biometric punch.
                </p>

                <p class="mb-4 rounded-xl px-3 py-2 text-sm ring-1 ring-inset {{ $settings['is_enabled'] ? 'bg-emerald-50 text-emerald-800 ring-emerald-600/30' : 'bg-slate-100 text-slate-700 ring-slate-300' }}">
                    Status: <strong>{{ $settings['is_enabled'] ? 'ON' : 'OFF' }}</strong>
                    @if(! $settings['is_enabled'])
                        - OFF means auto check-out does nothing.
                    @endif
                </p>

                <form method="POST" action="{{ route('auto-checkout-settings.update') }}" class="space-y-4">
                    @csrf

                    <div>
                        <label class="inline-flex items-center min-h-11 cursor-pointer py-2">
                            <input type="hidden" name="is_enabled" value="0">
                            <input id="is_enabled" type="checkbox" name="is_enabled" value="1" {{ old('is_enabled', $settings['is_enabled']) ? 'checked' : '' }} class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
                            <span class="ml-2 text-sm font-medium text-slate-700">Enable auto check-out globally</span>
                        </label>
                        <p class="mt-1 text-xs text-slate-600">Each shift must also opt in on its edit page.</p>
                    </div>

                    <div id="grace-wrap">
                        <label for="grace_minutes" class="block text-sm font-medium text-slate-700">Global grace (minutes after shift end)</label>
                        {{-- F69: grace sirf ON hone par kaam aati hai - OFF ho to field band rehti hai aur khaali chhorne par purani value rehti hai. --}}
                        <input id="grace_minutes" type="number" name="grace_minutes" min="0" max="180" value="{{ old('grace_minutes', $settings['grace_minutes']) }}" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('grace_minutes') aria-invalid="true" aria-describedby="grace_minutes-error" @enderror>
                        <x-input-error id="grace_minutes-error" :messages="$errors->get('grace_minutes')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">0 = check-out at shift end. Blank keeps the current value.</p>
                    </div>
                    <script nonce="{{ $cspNonce ?? '' }}">
                        (function () {
                            var toggle = document.getElementById('is_enabled');
                            var grace = document.getElementById('grace_minutes');
                            var wrap = document.getElementById('grace-wrap');
                            if (!toggle || !grace || !wrap) return;
                            function sync() {
                                grace.disabled = !toggle.checked;
                                wrap.classList.toggle('opacity-50', !toggle.checked);
                            }
                            toggle.addEventListener('change', sync);
                            sync();
                        })();
                    </script>

                    <div class="flex gap-3">
                        <x-primary-button>Save Settings</x-primary-button>
                    </div>
                </form>

                <div class="mt-6 border-t border-slate-200 pt-4 text-sm text-slate-600 space-y-1">
                    <p><strong>How it works:</strong></p>
                    <ul class="list-disc pl-5 space-y-1">
                        <li>Runs every 15 minutes, for staff still checked in only.</li>
                        <li>Working days only. Night shifts use the shift date.</li>
                        <li>No check-in means no auto check-out - absence stays absence.</li>
                        <li>Every auto check-out is audit-logged.</li>
                        <li>Employees can opt out on their own record.</li>
                    </ul>
                </div>
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <h3 class="text-lg font-semibold text-slate-900 mb-3">Per-shift opt-in</h3>
                <p class="text-sm text-slate-600 mb-4">Only shifts opted in here are auto-checked-out.</p>
                {{-- Phone par secondary columns hidden md:table-cell se chhupte hain taake
                     table side-scroll na kare; un ki maloomat primary cell ki md:hidden
                     doosri line mein hai. Desktop par poori table hai. Ye sirf dikhawa
                     hai, koi data ya action phone par ghayab nahi hota. --}}
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Shift</th>
                                <th scope="col" class="hidden md:table-cell px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Employees</th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Auto check-out</th>
                                <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @forelse($shifts as $shift)
                                <tr class="transition hover:bg-sky-50/50">
                                    <td class="px-4 py-4 font-semibold text-slate-900">{{ $shift->name }}
                                    <span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">{{ $shift->employees_count }} employees</span>
                                </td>
                                    <td class="hidden md:table-cell px-4 py-4 text-right tabular-nums text-slate-600">{{ $shift->employees_count }}</td>
                                    <td class="px-4 py-4 text-slate-600">
                                        @if($shift->auto_checkout_enabled)
                                            @if($settings['is_enabled'])
                                            <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">On</span>
                                            @else
                                            <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">On - global OFF</span>
                                            @endif
                                            <span class="text-xs text-slate-600">+ {{ $shift->auto_checkout_grace_minutes ?? $settings['grace_minutes'] }} min grace</span>
                                        @else
                                            <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">Off</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-4 text-right align-top">
                                        <a href="{{ route('shifts.edit', $shift) }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sky-700 hover:text-sky-800 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Edit shift</a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-4 py-12 text-center">
                                        <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" /></svg></span>
                                        <p class="mt-3 text-sm font-semibold text-slate-900">No shifts yet</p>
                                        <p class="mt-1 text-sm text-slate-600">Add a shift first - auto check-out is set per shift.</p>
                                        <a href="{{ route('shifts.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 mt-4">Add Shift</a>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div>
                <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
