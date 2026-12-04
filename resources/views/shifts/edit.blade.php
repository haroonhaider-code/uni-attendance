<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-2xl text-slate-900 leading-tight">
            Edit Shift — {{ $shift->name }}
        </h2>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-xl p-6">

                @if ($errors->any())
                    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded mb-4">
                        <ul class="list-disc pl-5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if($employeeCount > 0)
                    <p class="mb-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-700">This shift has {{ $employeeCount }} employee(s) — move them to another shift before deleting.</p>
                @endif

                <form method="POST" action="{{ route('shifts.update', $shift) }}" class="space-y-4">
                    @csrf
                    @method('PUT')

                    <div>
                        <label for="name" class="block text-sm font-medium text-slate-700">Name *</label>
                        <input id="name" type="text" name="name" value="{{ old('name', $shift->name) }}" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>

                    <div>
                        <label for="start_time" class="block text-sm font-medium text-slate-700">Start Time *</label>
                        <input id="start_time" type="time" name="start_time" value="{{ old('start_time', $shift->start_time ? \Carbon\Carbon::parse($shift->start_time)->format('H:i') : '09:00') }}" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>

                    <div>
                        <label for="late_time" class="block text-sm font-medium text-slate-700">Late After *</label>
                        <input id="late_time" type="time" name="late_time" value="{{ old('late_time', $shift->late_time ? \Carbon\Carbon::parse($shift->late_time)->format('H:i') : '10:00') }}" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>

                    <div>
                        <label for="min_exit_time" class="block text-sm font-medium text-slate-700">Minimum Exit Time *</label>
                        <input id="min_exit_time" type="time" name="min_exit_time" value="{{ old('min_exit_time', $shift->min_exit_time ? \Carbon\Carbon::parse($shift->min_exit_time)->format('H:i') : '14:00') }}" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>

                    <div>
                        <label for="end_time" class="block text-sm font-medium text-slate-700">End Time *</label>
                        <input id="end_time" type="time" name="end_time" value="{{ old('end_time', $shift->end_time ? \Carbon\Carbon::parse($shift->end_time)->format('H:i') : '17:00') }}" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>

                    <div>
                        <label for="grace_minutes" class="block text-sm font-medium text-slate-700">Grace Minutes</label>
                        <input id="grace_minutes" type="number" name="grace_minutes" min="0" max="180" value="{{ old('grace_minutes', $shift->grace_minutes ?? 0) }}" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>

                    <div>
                        <p class="text-xs text-slate-600">Times must order: start &lt; late &lt; end and start &lt; minimum exit &le; end. A night shift may end after midnight (end before start); late must still be after start.</p>
                    </div>

                    <div>
                        <label class="inline-flex items-center">
                            <input type="hidden" name="is_night_shift" value="0">
                            <input type="checkbox" name="is_night_shift" value="1" {{ old('is_night_shift', $shift->is_night_shift) ? 'checked' : '' }} class="rounded border-slate-300 text-sky-700 shadow-sm focus:ring-sky-500">
                            <span class="ml-2 text-sm text-slate-700">Night Shift</span>
                        </label>
                    </div>

                    {{-- Auto check-out (Haroon, 2026-12-04): per-shift opt-in.
                         The global switch (Auto Check-Out Settings) must ALSO
                         be ON — this shift alone cannot turn it on. Leave
                         the grace empty to use the global grace. --}}
                    <div class="border-t border-slate-200 pt-4">
                        <label class="inline-flex items-center">
                            <input type="hidden" name="auto_checkout_enabled" value="0">
                            <input type="checkbox" name="auto_checkout_enabled" value="1" {{ old('auto_checkout_enabled', $shift->auto_checkout_enabled) ? 'checked' : '' }} class="rounded border-slate-300 text-sky-700 shadow-sm focus:ring-sky-500">
                            <span class="ml-2 text-sm font-medium text-slate-700">Auto check-out for this shift</span>
                        </label>
                        <p class="mt-1 text-xs text-slate-600">Employees who checked in but never checked out are checked out automatically at shift end (+ grace). The check-out is marked "Auto check-out", never a biometric punch.</p>
                    </div>

                    <div>
                        <label for="auto_checkout_grace_minutes" class="block text-sm font-medium text-slate-700">Auto check-out grace (minutes)</label>
                        <input id="auto_checkout_grace_minutes" type="number" name="auto_checkout_grace_minutes" min="0" max="180" value="{{ old('auto_checkout_grace_minutes', $shift->auto_checkout_grace_minutes) }}" placeholder="Use global grace" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                        <p class="mt-1 text-xs text-slate-600">Empty = use the global grace from Auto Check-Out Settings (0 = at shift end itself).</p>
                    </div>

                    <div class="flex gap-3">
                        <button type="submit" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Update Shift</button>
                        <a href="{{ route('shifts.index') }}" class="text-sm text-slate-600 underline self-center">Cancel</a>
                    </div>
                </form>

            </div>
        </div>
    </div>
</x-app-layout>
