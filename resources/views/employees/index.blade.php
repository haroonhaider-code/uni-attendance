<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">&larr; Back to Dashboard</a>
        <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 font-semibold text-2xl text-slate-900 leading-tight">
            Employees
        </h1>
        <p class="mt-1 text-sm text-slate-600">All staff records - department, shift, role and status.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            {{-- Round 4 P0 #14: no per-page success slot - the global flash slot in layouts/app.blade.php shows it once. --}}
            @if ($errors->any())
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl" role="alert">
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
                        <input id="search" type="text" name="search" value="{{ $search }}" placeholder="Search by name or Employee ID..." aria-label="Search employees by name or ID" class="border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm w-full sm:w-64 min-h-11">
                        {{-- C7: department + Active/Inactive filters. --}}
                        <label for="department_id" class="sr-only">Filter by department</label>
                        <select id="department_id" name="department_id" aria-label="Filter by department" class="border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11">
                            <option value="">All departments</option>
                            @foreach ($filterDepartments as $d)
                                <option value="{{ $d->id }}" {{ (string) ($departmentId ?? '') === (string) $d->id ? 'selected' : '' }}>{{ $d->name }}</option>
                            @endforeach
                        </select>
                        <label for="status" class="sr-only">Filter by status</label>
                        <select id="status" name="status" aria-label="Filter by status" class="border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11">
                            <option value="">All statuses</option>
                            <option value="active" {{ ($status ?? '') === 'active' ? 'selected' : '' }}>Active</option>
                            <option value="inactive" {{ ($status ?? '') === 'inactive' ? 'selected' : '' }}>Inactive</option>
                        </select>
                        <x-primary-button>Filter</x-primary-button>
                        @if ($search || ($departmentId ?? null) || ($status ?? null))
                            <a href="{{ route('employees.index') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline self-center focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Clear</a>
                        @endif
                    </form>
                    {{-- Round 6 (Panel Round 5, Dept Manager FAIL 3): a department
                         manager is view-only - the Add button is admin-only. --}}
                    <div class="flex flex-wrap items-center gap-2">
                        @can('export-employees')
                        <a href="{{ route('employees.export') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">Export CSV</a>
                        @endcan
                        @can('manage-employee-records')
                        <a href="{{ route('employees.import') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">Import CSV</a>
                        @endcan
                        @can('manage-employee-records')
                        <a href="{{ route('employees.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">+ Add Employee</a>
                        @endcan
                    </div>
                </div>

                {{-- Phone par secondary columns hidden md:table-cell se chhupte hain taake
                     table side-scroll na kare; un ki maloomat primary cell ki md:hidden
                     doosri line mein hai. Desktop par poori table hai. Ye sirf dikhawa
                     hai, koi data ya action phone par ghayab nahi hota. --}}
                <div class="overflow-x-auto">
                {{-- C7: filtered count - "Showing X of Y" so the list size is visible at a glance. --}}
                <p class="mb-3 text-sm text-slate-600">Showing {{ $employees->total() }} of {{ $totalCount }} employees</p>
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Employee</th>
                            <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Designation</th>
                            <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Shift</th>
                            <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Role</th>
                            <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Active</th>
                            <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse($employees as $e)
                            <tr class="transition hover:bg-sky-50/50">
                                <td class="px-4 py-4">
                                    {{-- Round 6 P1: photo thumbnail in the list (was
                                         missing entirely - name + ID text only). --}}
                                    <div class="flex items-center gap-3">
                                        <x-profile-photo :photo="$e->photoUrl()" :name="$e->name" size="h-9 w-9" />
                                        <div>
                                            <p class="font-semibold text-slate-900">{{ $e->name }}</p>
                                            <p class="text-xs text-slate-600">ID {{ $e->employee_id }}</p>
                                        </div>
                                    </div>
                                
                                    <span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">{{ $e->designation ?? 'Not set' }} &middot; {{ $e->department?->name ?? 'No department' }} &middot; {{ $e->shift?->name ?? 'No shift' }} &middot; {{ ['employee' => 'Employee', 'hr' => 'HR', 'it' => 'IT', 'department_manager' => 'Department Head', 'admin' => 'Admin', 'super_admin' => 'Super Admin'][$e->role] ?? $e->role }} &middot; {{ $e->is_active ? 'Active' : 'Inactive' }}</span>
                                </td>
                                <td class="hidden md:table-cell px-4 py-4">
                                    @if($e->designation){{ $e->designation }}
                                @else<span class="italic text-slate-500">Not set</span>
                                @endif
                                    @if($e->department?->name)
                                        <span class="mt-1 block"><span class="inline-flex items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">{{ $e->department->name }}</span></span>
                                    @endif
                                </td>
                                <td class="hidden md:table-cell px-4 py-4 text-slate-600">@if($e->shift?->name){{ $e->shift->name }}
                                @else<span class="italic text-slate-500">Not set</span>
                                @endif
                                @if($e->campus)<span class="block text-xs">{{ $e->campus }}</span>@endif</td>
                                <td class="hidden md:table-cell px-4 py-4 text-slate-600">{{ ['employee' => 'Employee', 'hr' => 'HR', 'it' => 'IT', 'department_manager' => 'Department Head', 'admin' => 'Admin', 'super_admin' => 'Super Admin'][$e->role] ?? $e->role }}</td>
                                <td class="hidden md:table-cell px-4 py-4">
                                    @if($e->is_active)
                                        <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">Active</span>
                                    @else
                                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">Inactive</span>
                                    @endif
                                </td>
                                <td class="px-4 py-4 text-right align-top">
                                    {{-- Round 3 (Team 1 P1 / Team 3 P1): Edit only for
                                         admins and the owner of the row - the old
                                         condition only special-cased department
                                         managers, so HR still saw an Edit link on
                                         colleagues' rows that only ever 403'd
                                         (authorizeEmployeeEdit: admin + own record
                                         only). Everyone else gets the read-only
                                         View link (show() serves it). --}}
                                    {{-- HR full responsibilities (Haroon,
                                         2026-12-07): Edit is gate-based -
                                         manage-employee-records holders
                                         (admin + HR) see it on every row,
                                         like the row's owner. A department
                                         manager (read-only) sees View on
                                         colleagues' rows, never Edit. --}}
                                    {{-- My Record check (2026-12-04, Haroon's
                                         rule): a plain Employee NEVER sees an
                                         Edit link - not even on their own row.
                                         Edit belongs to Admin, HR, IT and
                                         Department Manager only. --}}
                                    @if(auth()->user()->can('manage-employee-records') || ((int) (auth()->user()->employee_id ?? 0) === (int) $e->id && auth()->user()->effectiveRole() !== 'employee'))
                                    <a href="{{ route('employees.edit', $e) }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sky-700 hover:text-sky-700 underline mr-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Edit</a>
                                    @else
                                    <a href="{{ route('employees.show', $e) }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sky-700 hover:text-sky-700 underline mr-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">View</a>
                                    @endif
                                    @can('manage-employee-records')
                                    @if((int) (auth()->user()->employee_id ?? 0) === (int) $e->id)
                                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300" title="You cannot delete your own record. Ask another admin.">Your record</span>
                                    @else
                                    <form method="POST" action="{{ route('employees.destroy', $e) }}" class="inline" data-confirm="Delete employee {{ $e->name }} ({{ $e->employee_id }})? If {{ $e->name }} has punches or leaves, deletion will be blocked - deactivate the employee instead. The employee record itself cannot be recovered once deleted.">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="inline-flex min-h-11 items-center px-1 -mx-1 text-red-600 hover:text-red-700 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Delete</button>
                                    </form>
                                    @endif
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-12 text-center">
                                    @if($search)
                                        <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7.5L12 3 4 7.5v9L12 21l8-4.5v-9zM12 12L4 7.5M12 12l8-4.5M12 12v9" /></svg></span>
                                        <p class="mt-3 text-sm font-semibold text-slate-900">No employees found for this search</p>
                                        <p class="mt-1 text-sm text-slate-600">Try a different search or clear the filter.</p>
                                    @else
                                        <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7.5L12 3 4 7.5v9L12 21l8-4.5v-9zM12 12L4 7.5M12 12l8-4.5M12 12v9" /></svg></span>
                                        <p class="mt-3 text-sm font-semibold text-slate-900">No employees yet</p>
                                        <p class="mt-1 text-sm text-slate-600">Add your first employee to start tracking attendance.</p>
                                        @can('manage-employee-records')
                                        <a href="{{ route('employees.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 mt-4">Add Employee</a>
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
                <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
