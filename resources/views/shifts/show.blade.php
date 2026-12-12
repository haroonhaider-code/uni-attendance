{{--
    shifts/show.blade.php - read-only shift detail (F14, 2026-12-06).
    GET /shifts/{id} used to redirect to edit() - there was no show view
    at all, so the route never returned a 200 detail page. This page shows
    everything, edits nothing; editing stays on shifts.edit.
--}}
<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
                <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">Shift - {{ $shift->name }}</h1>
                <p class="mt-1 text-sm text-slate-600">Read-only detail. To change this shift, use Edit.</p>
            </div>
            <div class="flex gap-2">
                @can('manage-shifts')
                <a href="{{ route('shifts.edit', $shift) }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">Edit</a>
                @endcan
                <a href="{{ route('shifts.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">&larr; Back to Shifts</a>
            </div>
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8 space-y-6">
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-4">
                    <h3 class="text-lg font-semibold text-slate-900">Shift details</h3>
                </div>
                <dl class="grid grid-cols-1 gap-x-8 gap-y-4 px-6 py-5 sm:grid-cols-2">
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Name</dt><dd class="mt-0.5 text-sm font-semibold text-slate-900">{{ $shift->name }}</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Employees</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $employeeCount }}</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Start time</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $shift->start_time }}</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Late after</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $shift->late_time }}</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Minimum exit</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $shift->min_exit_time }}</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">End time</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $shift->end_time }}</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Grace</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $shift->grace_minutes ?? 0 }} min</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Night shift</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $shift->is_night_shift ? 'Yes' : 'No' }}</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Auto check-out</dt><dd class="mt-0.5 text-sm text-slate-900">
                        {{-- Packed @elseOff jaisi shaklein blade ko syntax error deti hain (Team 3, 2026-12-12) - directive hamesha alag line par rakho. --}}
                        @if($shift->auto_checkout_enabled)
                            On (+ {{ $shift->auto_checkout_grace_minutes ?? 'global' }} min grace)
                        @else
                            Off
                        @endif
                    </dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Schedule</dt><dd class="mt-0.5 text-sm text-slate-900">
                        @if($shift->isRotating())
                            Rotating {{ $shift->rotation_cycle_days }}-day cycle, off on days {{ $shift->rotationOffPositions() ? implode(', ', $shift->rotationOffPositions()) : 'none' }}
                        @elseif(is_array($shift->off_days) && count($shift->off_days) === 0)
                            Works all 7 days
                        @else
                            {{ implode(', ', array_map(fn ($d) => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'][$d - 1], $shift->offDays())) }} off
                        @endif
                    </dd></div>
                </dl>
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-4">
                    <h3 class="text-lg font-semibold text-slate-900">Employees on this shift</h3>
                </div>
                {{-- Phone par secondary columns hidden md:table-cell se chhupte hain taake
                     table side-scroll na kare; un ki maloomat primary cell ki md:hidden
                     doosri line mein hai. Desktop par poori table hai. Ye sirf dikhawa
                     hai, koi data ya action phone par ghayab nahi hota. --}}
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Employee ID</th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Name</th>
                                <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Department</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @forelse($employees as $employee)
                                <tr class="transition hover:bg-sky-50/50">
                                    <td class="px-4 py-4 font-semibold text-slate-900">{{ $employee->employee_id }}</td>
                                    <td class="px-4 py-4 text-slate-900"><a href="{{ route('employees.show', $employee) }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sky-700 hover:text-sky-800 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">{{ $employee->name }}</a>
                                    <span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">{{ $employee->department?->name ?? '-' }}</span>
                                </td>
                                    <td class="hidden md:table-cell px-4 py-4 text-slate-600">{{ $employee->department?->name ?? '-' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="px-4 py-12 text-center">
                                        <p class="text-sm font-semibold text-slate-900">No employees on this shift yet</p>
                                        <p class="mt-1 text-sm text-slate-600">Employees assigned to this shift will appear here.</p>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="px-6 py-4">
                    {{ $employees->links() }}
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
