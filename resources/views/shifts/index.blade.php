<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">&larr; Back to Dashboard</a>
        <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Shifts
        </h2>
        <p class="mt-1 text-sm text-slate-600">Working hours, grace and weekly off days for every shift.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            {{-- Round 4 P0 #14: no per-page success slot — the global flash slot in layouts/app.blade.php shows it once. --}}
            @if ($errors->any())
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-4">
                    <p class="text-sm text-slate-600">Shifts that have employees cannot be deleted — move the employees first.</p>
                    {{-- Round 3 (Team 3 P2): Add/Edit/Delete are manage
                         actions — hidden from anyone without the gate
                         instead of showing controls that only 403. --}}
                    @can('manage-shifts')
                    <a href="{{ route('shifts.create') }}" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold text-center shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">+ Add Shift</a>
                    @endcan
                </div>

                <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Name</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Start</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600" title="Time after which an arrival counts as late (plus grace)">Late after</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600" title="Earliest time an employee may check out">Earliest exit</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">End</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600" title="Late tolerance in minutes — an arrival counts as late only after Late after + grace">Grace (min)</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Night</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Auto check-out</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Schedule</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Employees</th>
                            <th scope="col" class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse($shifts as $s)
                            <tr class="transition hover:bg-sky-50/50">
                                {{-- F14: naam par click karo to shift ki read-only detail khule (show page) — Edit par nahi. --}}
                                <td class="whitespace-nowrap px-6 py-4 font-semibold text-slate-900"><a href="{{ route('shifts.show', $s) }}" class="text-sky-700 hover:text-sky-800 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">{{ $s->name }}</a></td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $s->start_time }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $s->late_time }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $s->min_exit_time }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $s->end_time }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $s->grace_minutes ?? 0 }} min</td>
                                <td class="whitespace-nowrap px-6 py-4">@if($s->is_night_shift)<span class="inline-flex items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">Yes</span>
                                @else<span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">No</span>
                                @endif</td>
                                {{-- Auto check-out (Haroon, 2026-12-04): per-shift opt-in; the global switch must also be ON. --}}
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">@if($s->auto_checkout_enabled)<span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">On</span> <span class="text-xs">+ {{ $s->auto_checkout_grace_minutes ?? 'global' }} min</span>
                                @else<span class="text-xs text-slate-600">Off</span>
                                @endif</td>
                                {{-- Schedule summary (2026-12-05): weekly off
                                     days, 7-day, ya rotating cycle. --}}
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">@if($s->isRotating())Rotating {{ $s->rotation_cycle_days }}-day cycle, off on days {{ $s->rotationOffPositions() ? implode(', ', $s->rotationOffPositions()) : 'none' }}
                                @elseif(is_array($s->off_days) && count($s->off_days) === 0)Works all 7 days
                                @else{{ implode(', ', array_map(fn ($d) => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'][$d - 1], $s->offDays())) }}
                                @endif</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $s->employees_count }}</td>
                                <td class="text-right whitespace-nowrap px-6 py-4">
                                    @can('manage-shifts')
                                    <a href="{{ route('shifts.edit', $s) }}" class="text-sky-700 hover:text-sky-700 underline mr-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Edit</a>
                                    @if($s->employees_count > 0)
                                        <span class="text-slate-400">Delete</span> <span class="ml-1 inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">Has employees</span>
                                    @else
                                    <form method="POST" action="{{ route('shifts.destroy', $s) }}" class="inline" onsubmit="return confirm('Delete shift {{ $s->name }}? It has no employees. This cannot be undone.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-red-600 hover:text-red-700 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Delete</button>
                                    </form>
                                    @endif
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="11" class="px-6 py-12 text-center">
                                    <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7.5L12 3 4 7.5v9L12 21l8-4.5v-9zM12 12L4 7.5M12 12l8-4.5M12 12v9" /></svg></span>
                                    <p class="mt-3 text-sm font-semibold text-slate-900">No shifts yet</p>
                                    <p class="mt-1 text-sm text-slate-600">Add your first shift to set working hours.</p>
                                    @can('manage-shifts')
                                    <a href="{{ route('shifts.create') }}" class="mt-4 inline-flex items-center rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Add Shift</a>
                                    @endcan
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                </div>

                <div class="mt-4">
                    {{ $shifts->links() }}
                </div>
            </div>

            <div>
                <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
