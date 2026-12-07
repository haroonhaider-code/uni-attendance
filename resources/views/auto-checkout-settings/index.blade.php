<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">&larr; Back to Dashboard</a>
        <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Auto Check-Out Settings
        </h2>
        <p class="mt-1 text-sm text-slate-600">If an employee forgets to check out, the system checks them out at shift end (+ grace).</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            @if (session('success'))
                <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl text-sm">{{ session('success') }}</div>
            @endif

            @if ($errors->any())
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl">
                    <ul class="list-disc pl-5 text-sm">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <p class="text-sm text-slate-600 mb-4">
                    If an employee forgets to check out, the system checks them out automatically at shift end
                    (+ grace). The check-out is always marked <strong>Auto check-out</strong> - never a biometric punch.
                </p>

                <p class="mb-4 rounded-xl px-3 py-2 text-sm ring-1 ring-inset {{ $settings['is_enabled'] ? 'bg-emerald-50 text-emerald-800 ring-emerald-600/30' : 'bg-slate-100 text-slate-700 ring-slate-300' }}">
                    Status: <strong>{{ $settings['is_enabled'] ? 'ON' : 'OFF' }}</strong>
                    @if(! $settings['is_enabled'])
                        - auto check-out does nothing anywhere while it is OFF (default).
                    @endif
                </p>

                <form method="POST" action="{{ route('auto-checkout-settings.update') }}" class="space-y-4">
                    @csrf

                    <div>
                        <label class="inline-flex items-center">
                            <input type="hidden" name="is_enabled" value="0">
                            <input id="is_enabled" type="checkbox" name="is_enabled" value="1" {{ old('is_enabled', $settings['is_enabled']) ? 'checked' : '' }} class="rounded border-slate-300 text-sky-700 shadow-sm focus:ring-sky-500">
                            <span class="ml-2 text-sm font-medium text-slate-700">Enable auto check-out globally</span>
                        </label>
                        <p class="mt-1 text-xs text-slate-600">Turning this ON is only half the switch - each shift must also opt in on its own edit page.</p>
                    </div>

                    <div id="grace-wrap">
                        <label for="grace_minutes" class="block text-sm font-medium text-slate-700">Global grace (minutes after shift end)</label>
                        {{-- F69: grace sirf ON hone par kaam aati hai - OFF ho to field band rehti hai aur khaali chhorne par purani value rehti hai. --}}
                        <input id="grace_minutes" type="number" name="grace_minutes" min="0" max="180" value="{{ old('grace_minutes', $settings['grace_minutes']) }}" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                        <p class="mt-1 text-xs text-slate-600">0 = check-out happens at the shift end time itself. Applies to shifts that do not set their own grace. The recorded check-out time is shift end + grace. Leave blank to keep the current value.</p>
                    </div>
                    <script>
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
                        <button type="submit" class="bg-sky-700 text-white px-4 py-2 rounded-xl text-sm font-semibold shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Save Settings</button>
                    </div>
                </form>

                <div class="mt-6 border-t border-slate-200 pt-4 text-sm text-slate-600 space-y-1">
                    <p><strong>How it works:</strong></p>
                    <ul class="list-disc pl-5 space-y-1">
                        <li>Runs every 15 minutes (<code>attendance:auto-checkout</code>) - only employees who checked in but never checked out - so check-out happens up to 15 minutes after shift end + grace.</li>
                        <li>Working days only - weekends and holidays are skipped. Night shifts are handled by shift date.</li>
                        <li>An employee with no check-in is never "checked out" - absence stays absence.</li>
                        <li>Every auto check-out is audit-logged, and the employee sees "Auto check-out" on their record.</li>
                        <li>Individual employees can also opt out on their own record - those are never auto-checked-out.</li>
                    </ul>
                </div>
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <h3 class="text-lg font-semibold text-slate-900 mb-3">Per-shift opt-in</h3>
                <p class="text-sm text-slate-600 mb-4">A shift is only auto-checked-out when it opts in here. Edit a shift to change it.</p>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Shift</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Employees</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Auto check-out</th>
                                <th scope="col" class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @forelse($shifts as $shift)
                                <tr class="transition hover:bg-sky-50/50">
                                    <td class="whitespace-nowrap px-6 py-4 font-semibold text-slate-900">{{ $shift->name }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $shift->employees_count }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-slate-600">
                                        @if($shift->auto_checkout_enabled)
                                            @if($settings['is_enabled'])
                                            <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">On</span>
                                            @else
                                            <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">On - inactive, global switch OFF</span>
                                            @endif
                                            <span class="text-xs text-slate-600">+ {{ $shift->auto_checkout_grace_minutes ?? $settings['grace_minutes'] }} min grace</span>
                                        @else
                                            <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">Off</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-4 text-right">
                                        <a href="{{ route('shifts.edit', $shift) }}" class="text-sky-700 hover:text-sky-800 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Edit shift</a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-6 py-12 text-center">
                                        <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" /></svg></span>
                                        <p class="mt-3 text-sm font-semibold text-slate-900">No shifts yet</p>
                                        <p class="mt-1 text-sm text-slate-600">Add a shift first - auto check-out is set per shift.</p>
                                        <a href="{{ route('shifts.create') }}" class="mt-4 inline-flex items-center rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Add Shift</a>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div>
                <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
