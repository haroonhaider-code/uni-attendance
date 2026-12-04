{{--
    employees/show.blade.php — read-only record (Haroon, 2026-12-03).
    Two uses, same page: (1) a Department Manager opening another
    same-department employee from the list — they may VIEW their own
    department's staff, never edit them; (2) an employee opening their
    OWN record via "My Record". No form, no submit, no edit/delete
    actions on this page.
--}}
<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-sky-700">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
                <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">Employee Record — {{ $employee->name }}</h2>
                {{-- Round 5 fix (Team 3 P1-3): the subtitle said "your
                     department only" to everyone — an employee opening
                     their OWN record read the wrong words. Owners get
                     the owner wording; everyone else the department one. --}}
                @if((int) (auth()->user()->employee_id ?? 0) === (int) $employee->id)
                <p class="mt-1 text-sm text-slate-600">Your record — read-only here; ask an admin to change it.</p>
                @else
                <p class="mt-1 text-sm text-slate-600">Read-only view — your department only. Editing is done by an admin.</p>
                @endif
            </div>
            {{-- Round 5 fix (Team 3 P1-3): "Back to Employees" was shown
                 to everyone, but employees.index 403s for a plain
                 Employee/IT user (view-department-employees gate) — the
                 link only ever failed for them. It renders only for
                 users who may open the list; everyone else gets
                 "Back to Dashboard". --}}
            @can('view-department-employees')
            <a href="{{ route('employees.index') }}" class="inline-flex items-center rounded-lg bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">&larr; Back to Employees</a>
            @else
            <a href="{{ route('dashboard') }}" class="inline-flex items-center rounded-lg bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">&larr; Back to Dashboard</a>
            @endcan
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <dl class="divide-y divide-slate-100">
                    <div class="grid grid-cols-3 gap-4 px-6 py-4">
                        <dt class="text-sm font-medium text-slate-600">Name</dt>
                        <dd class="col-span-2 text-sm font-semibold text-slate-900">{{ $employee->name }}</dd>
                    </div>
                    <div class="grid grid-cols-3 gap-4 px-6 py-4">
                        <dt class="text-sm font-medium text-slate-600">Employee ID</dt>
                        <dd class="col-span-2 text-sm text-slate-900">{{ $employee->employee_id }}</dd>
                    </div>
                    <div class="grid grid-cols-3 gap-4 px-6 py-4">
                        <dt class="text-sm font-medium text-slate-600">Designation</dt>
                        <dd class="col-span-2 text-sm text-slate-900">{{ $employee->designation ?? '—' }}</dd>
                    </div>
                    <div class="grid grid-cols-3 gap-4 px-6 py-4">
                        <dt class="text-sm font-medium text-slate-600">Email</dt>
                        <dd class="col-span-2 text-sm text-slate-900">{{ $employee->email ?? '—' }}</dd>
                    </div>
                    <div class="grid grid-cols-3 gap-4 px-6 py-4">
                        <dt class="text-sm font-medium text-slate-600">Department</dt>
                        <dd class="col-span-2 text-sm text-slate-900">{{ $employee->department?->name ?? '—' }}</dd>
                    </div>
                    <div class="grid grid-cols-3 gap-4 px-6 py-4">
                        <dt class="text-sm font-medium text-slate-600">Shift</dt>
                        <dd class="col-span-2 text-sm text-slate-900">{{ $employee->shift?->name ?? '—' }}</dd>
                    </div>
                    <div class="grid grid-cols-3 gap-4 px-6 py-4">
                        <dt class="text-sm font-medium text-slate-600">Campus</dt>
                        <dd class="col-span-2 text-sm text-slate-900">{{ $employee->campus }}</dd>
                    </div>
                    <div class="grid grid-cols-3 gap-4 px-6 py-4">
                        <dt class="text-sm font-medium text-slate-600">Role</dt>
                        <dd class="col-span-2 text-sm text-slate-900">{{ $employee->role }}</dd>
                    </div>
                    <div class="grid grid-cols-3 gap-4 px-6 py-4">
                        <dt class="text-sm font-medium text-slate-600">Status</dt>
                        <dd class="col-span-2 text-sm text-slate-900">{{ $employee->is_active ? 'Active' : 'Inactive' }}</dd>
                    </div>
                </dl>
            </div>
        </div>
    </div>
</x-app-layout>
