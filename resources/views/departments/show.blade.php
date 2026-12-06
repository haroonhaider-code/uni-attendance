{{--
    departments/show.blade.php — read-only department detail (Group C fix, 2026-12-06).
    GET /departments/{id} used to redirect to edit() — there was no show view
    at all, so the route never returned a 200 detail page. This page shows
    everything, edits nothing; editing stays on departments.edit.
--}}
<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
                <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">Department — {{ $department->name }}</h2>
                <p class="mt-1 text-sm text-slate-600">Read-only detail. To change this department, use Edit.</p>
            </div>
            <div class="flex gap-2">
                @can('manage-departments')
                <a href="{{ route('departments.edit', $department) }}" class="inline-flex items-center rounded-lg bg-sky-700 px-3.5 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Edit</a>
                @endcan
                <a href="{{ route('departments.index') }}" class="inline-flex items-center rounded-lg bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">&larr; Back to Departments</a>
            </div>
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8 space-y-6">
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-4">
                    <h3 class="text-lg font-semibold text-slate-900">Department details</h3>
                </div>
                <dl class="grid grid-cols-1 gap-x-8 gap-y-4 px-6 py-5 sm:grid-cols-2">
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Name</dt><dd class="mt-0.5 text-sm font-semibold text-slate-900">{{ $department->name }}</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Code</dt><dd class="mt-0.5 text-sm text-slate-900">
                        @if($department->code)
                            {{ $department->code }}
                        @else
                            <span class="italic text-slate-400">Not set</span>
                        @endif
                    </dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Employees</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $employeeCount }}</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Created</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $department->created_at->format('d M Y, h:i A') }}</dd></div>
                </dl>
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-4">
                    <h3 class="text-lg font-semibold text-slate-900">Employees in this department</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Employee ID</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Name</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Designation</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @forelse($employees as $employee)
                                <tr class="transition hover:bg-sky-50/50">
                                    <td class="whitespace-nowrap px-6 py-4 font-semibold text-slate-900">{{ $employee->employee_id }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-slate-900"><a href="{{ route('employees.show', $employee) }}" class="text-sky-700 hover:text-sky-800 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">{{ $employee->name }}</a></td>
                                    <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $employee->designation }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="px-6 py-12 text-center">
                                        <p class="text-sm font-semibold text-slate-900">No employees in this department yet</p>
                                        <p class="mt-1 text-sm text-slate-600">Employees assigned to this department will appear here.</p>
                                        @can('manage-employees')
                                        <a href="{{ route('employees.create', ['department_id' => $department->id]) }}" class="mt-4 inline-flex items-center rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Add Employee</a>
                                        @endcan
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
