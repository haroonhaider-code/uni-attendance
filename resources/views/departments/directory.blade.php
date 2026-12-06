<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            {{ __('Department Directory') }}
        </h2>
        <p class="mt-1 text-sm text-slate-600">Click a department to see its people as photo cards. Click a card to open that employee's record. Read-only — creating, editing or deleting departments stays with Admin.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">

            @forelse($departments as $department)
                {{-- Accordion row (Haroon, 2026-12-06): one Alpine toggle
                     per department. The cards render server-side and
                     hide via a :class binding, not x-show / x-cloak —
                     with no JavaScript the class never applies and the
                     cards stay visible (same no-JS fallback as the
                     Profile password form). --}}
                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm" x-data="{ open: false }">
                    <button type="button" @click="open = ! open" :aria-expanded="open.toString()" class="flex w-full items-center justify-between gap-3 px-4 py-3 text-left hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-sky-500 sm:px-6">
                        <span class="min-w-0">
                            <span class="block truncate text-base font-semibold text-slate-900">{{ $department->name }}</span>
                            <span class="mt-0.5 block text-xs text-slate-600">{{ $department->employees_count }} {{ $department->employees_count === 1 ? 'employee' : 'employees' }}</span>
                        </span>
                        <span class="flex shrink-0 items-center gap-2 text-sm font-semibold text-sky-700">
                            <span x-text="open ? 'Hide' : 'Show'">{{ __('Show') }}</span>
                            <svg class="h-4 w-4 transition-transform" :class="{ 'rotate-180': open }" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                        </span>
                    </button>

                    <div :class="{ 'hidden': ! open }" class="border-t border-slate-100 px-4 py-4 sm:px-6">
                        @if($department->employees->isEmpty())
                            <p class="py-2 text-sm text-slate-600">No employees in this department yet.</p>
                        @else
                            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
                                @foreach($department->employees as $employee)
                                    <a href="{{ route('employees.show', $employee) }}" class="group flex flex-col items-center rounded-xl border border-slate-200 bg-white px-3 py-4 text-center shadow-sm transition hover:border-sky-300 hover:shadow focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">
                                        <x-profile-photo :photo="$employee->photoUrl()" :name="$employee->name" size="h-20 w-20" />
                                        <span class="mt-3 block w-full truncate text-sm font-semibold text-slate-900 group-hover:text-sky-700">{{ $employee->name }}</span>
                                        <span class="mt-0.5 block text-xs text-slate-600">{{ $employee->employee_id }}</span>
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            @empty
                <div class="rounded-xl border border-slate-200 bg-white px-6 py-8 text-center shadow-sm">
                    <p class="text-sm text-slate-600">No departments to show.</p>
                </div>
            @endforelse

        </div>
    </div>
</x-app-layout>
