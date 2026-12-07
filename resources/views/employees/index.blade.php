<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">&larr; Back to Dashboard</a>
        <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h2 class="mt-1 font-semibold text-2xl text-slate-900 leading-tight">
            Employees
        </h2>
        <p class="mt-1 text-sm text-slate-600">All staff records - department, shift, role and status.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            {{-- Round 4 P0 #14: no per-page success slot - the global flash slot in layouts/app.blade.php shows it once. --}}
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
                    <form method="GET" action="{{ route('employees.index') }}" class="flex flex-wrap gap-2">
                        <label for="search" class="sr-only">Search employees by name or ID</label>
                        <input id="search" type="text" name="search" value="{{ $search }}" placeholder="Search by name or Employee ID..." aria-label="Search employees by name or ID" class="border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm w-full sm:w-64">
                        {{-- C7: department + Active/Inactive filters. --}}
                        <label for="department_id" class="sr-only">Filter by department</label>
                        <select id="department_id" name="department_id" aria-label="Filter by department" class="border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                            <option value="">All departments</option>
                            @foreach ($filterDepartments as $d)
                                <option value="{{ $d->id }}" {{ (string) ($departmentId ?? '') === (string) $d->id ? 'selected' : '' }}>{{ $d->name }}</option>
                            @endforeach
                        </select>
                        <label for="status" class="sr-only">Filter by status</label>
                        <select id="status" name="status" aria-label="Filter by status" class="border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                            <option value="">All statuses</option>
                            <option value="active" {{ ($status ?? '') === 'active' ? 'selected' : '' }}>Active</option>
                            <option value="inactive" {{ ($status ?? '') === 'inactive' ? 'selected' : '' }}>Inactive</option>
                        </select>
                        <button type="submit" class="bg-white text-slate-700 ring-1 ring-inset ring-slate-300 px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Search</button>
                        @if ($search || ($departmentId ?? null) || ($status ?? null))
                            <a href="{{ route('employees.index') }}" class="text-sm text-slate-600 underline self-center focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Clear</a>
                        @endif
                    </form>
                    {{-- Round 6 (Panel Round 5, Dept Manager FAIL 3): a department
                         manager is view-only - the Add button is admin-only. --}}
                    <div class="flex flex-wrap items-center gap-2">
                        @can('export-employees')
                        <a href="{{ route('employees.export') }}" class="bg-white text-slate-700 ring-1 ring-inset ring-slate-300 px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Export CSV</a>
                        @endcan
                        @can('import-employees')
                        <a href="{{ route('employees.import') }}" class="bg-white text-slate-700 ring-1 ring-inset ring-slate-300 px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Import CSV</a>
                        @endcan
                        @can('manage-employees')
                        <a href="{{ route('employees.create') }}" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold text-center shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">+ Add Employee</a>
                        @endcan
                    </div>
                </div>

                <div class="overflow-x-auto">
                {{-- C7: filtered count - "Showing X of Y" so the list size is visible at a glance. --}}
                <p class="mb-3 text-sm text-slate-600">Showing {{ $employees->total() }} of {{ $totalCount }} employees</p>
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Employee</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Designation</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Department</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Shift</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Campus</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Role</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Active</th>
                            <th scope="col" class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse($employees as $e)
                            <tr class="transition hover:bg-sky-50/50">
                                <td class="whitespace-nowrap px-6 py-4">
                                    {{-- Round 6 P1: photo thumbnail in the list (was
                                         missing entirely - name + ID text only). --}}
                                    <div class="flex items-center gap-3">
                                        <x-profile-photo :photo="$e->photoUrl()" :name="$e->name" size="h-9 w-9" />
                                        <div>
                                            <p class="font-semibold text-slate-900">{{ $e->name }}</p>
                                            <p class="text-xs text-slate-600">ID {{ $e->employee_id }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">@if($e->designation){{ $e->designation }}
                                @else<span class="italic text-slate-400">Not set</span>
                                @endif</td>
                                <td class="whitespace-nowrap px-6 py-4">
                                    @if($e->department?->name)
                                        <span class="inline-flex items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">{{ $e->department->name }}</span>
                                    @else
                                        <span class="italic text-slate-400">Not set</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">@if($e->shift?->name){{ $e->shift->name }}
                                @else<span class="italic text-slate-400">Not set</span>
                                @endif</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">@if($e->campus){{ $e->campus }}
                                @else<span class="italic text-slate-400">Not set</span>
                                @endif</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ ['employee' => 'Employee', 'hr' => 'HR', 'it' => 'IT', 'department_manager' => 'Department Head', 'admin' => 'Admin', 'super_admin' => 'Super Admin'][$e->role] ?? $e->role }}</td>
                                <td class="whitespace-nowrap px-6 py-4">
                                    @if($e->is_active)
                                        <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">Active</span>
                                    @else
                                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">Inactive</span>
                                    @endif
                                </td>
                                <td class="text-right whitespace-nowrap px-6 py-4">
                                    {{-- Round 3 (Team 1 P1 / Team 3 P1): Edit only for
                                         admins and the owner of the row - the old
                                         condition only special-cased department
                                         managers, so HR still saw an Edit link on
                                         colleagues' rows that only ever 403'd
                                         (authorizeEmployeeEdit: admin + own record
                                         only). Everyone else gets the read-only
                                         View link (show() serves it). --}}
                                    {{-- P2-15: Edit is gate-based, not role-name
                                         based - only manage-employees holders
                                         (admin) or the row's owner ever see it.
                                         A department manager (read-only) sees
                                         View on colleagues' rows, never Edit. --}}
                                    {{-- My Record check (2026-12-04, Haroon's
                                         rule): a plain Employee NEVER sees an
                                         Edit link - not even on their own row.
                                         Edit belongs to Admin, HR, IT and
                                         Department Manager only. --}}
                                    @if(auth()->user()->can('manage-employees') || ((int) (auth()->user()->employee_id ?? 0) === (int) $e->id && auth()->user()->effectiveRole() !== 'employee'))
                                    <a href="{{ route('employees.edit', $e) }}" class="text-sky-700 hover:text-sky-700 underline mr-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Edit</a>
                                    @else
                                    <a href="{{ route('employees.show', $e) }}" class="text-sky-700 hover:text-sky-700 underline mr-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">View</a>
                                    @endif
                                    @can('manage-employees')
                                    @if((int) (auth()->user()->employee_id ?? 0) === (int) $e->id)
                                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300" title="You cannot delete your own record. Ask another admin.">Your record</span>
                                    @else
                                    <form method="POST" action="{{ route('employees.destroy', $e) }}" class="inline" onsubmit="return confirm('Delete employee {{ $e->name }} ({{ $e->employee_id }})? If {{ $e->name }} has punches or leaves, deletion will be blocked - deactivate the employee instead. The employee record itself cannot be recovered once deleted.');">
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
                                <td colspan="8" class="px-6 py-12 text-center">
                                    @if($search)
                                        <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7.5L12 3 4 7.5v9L12 21l8-4.5v-9zM12 12L4 7.5M12 12l8-4.5M12 12v9" /></svg></span>
                                        <p class="mt-3 text-sm font-semibold text-slate-900">No employees found for this search</p>
                                        <p class="mt-1 text-sm text-slate-600">Try a different search or clear the filter.</p>
                                    @else
                                        <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7.5L12 3 4 7.5v9L12 21l8-4.5v-9zM12 12L4 7.5M12 12l8-4.5M12 12v9" /></svg></span>
                                        <p class="mt-3 text-sm font-semibold text-slate-900">No employees yet</p>
                                        <p class="mt-1 text-sm text-slate-600">Add your first employee to start tracking attendance.</p>
                                        @can('manage-employees')
                                        <a href="{{ route('employees.create') }}" class="mt-4 inline-flex items-center rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Add Employee</a>
                                        @endcan
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                </div>

                <div class="mt-4">
                    {{ $employees->links() }}
                </div>
            </div>

            <div>
                <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
