<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-slate-900 leading-tight">
            Employees
        </h2>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            @if (session('success'))
                <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl">
                    {{ session('success') }}
                </div>
            @endif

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
                        <input id="search" type="text" name="search" value="{{ $search }}" placeholder="Name ya Employee ID dhoondo..." aria-label="Search employees by name or ID" class="border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm w-full sm:w-64">
                        <button type="submit" class="bg-white text-slate-700 ring-1 ring-inset ring-slate-300 px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Search</button>
                        @if ($search)
                            <a href="{{ route('employees.index') }}" class="text-sm text-slate-600 underline self-center focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Clear</a>
                        @endif
                    </form>
                    <a href="{{ route('employees.create') }}" class="bg-sky-600 text-white px-4 py-2 rounded-lg text-sm font-semibold text-center shadow-sm hover:bg-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">+ Add Employee</a>
                </div>

                <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Employee</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Designation</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Department</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Shift</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Campus</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Role</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Active</th>
                            <th scope="col" class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-500"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse($employees as $e)
                            <tr class="transition hover:bg-sky-50/50">
                                <td class="whitespace-nowrap px-6 py-4">
                                    <p class="font-semibold text-slate-900">{{ $e->name }}</p>
                                    <p class="text-xs text-slate-600">ID {{ $e->employee_id }}</p>
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $e->designation ?? '—' }}</td>
                                <td class="whitespace-nowrap px-6 py-4">
                                    @if($e->department?->name)
                                        <span class="inline-flex items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700">{{ $e->department->name }}</span>
                                    @else
                                        <span class="text-slate-600">—</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $e->shift?->name ?? '—' }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $e->campus }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $e->role }}</td>
                                <td class="whitespace-nowrap px-6 py-4">
                                    @if($e->is_active)
                                        <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700">Active</span>
                                    @else
                                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">Inactive</span>
                                    @endif
                                </td>
                                <td class="text-right whitespace-nowrap px-6 py-4">
                                    <a href="{{ route('employees.edit', $e) }}" class="text-sky-600 hover:text-sky-700 underline mr-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Edit</a>
                                    @if(auth()->user()->employee_id === $e->id)
                                        <span class="text-slate-400 underline cursor-not-allowed" title="Aap apna khud ka record delete nahi kar sakte — kisi aur admin se karwayein.">Delete</span>
                                    @else
                                    <form method="POST" action="{{ route('employees.destroy', $e) }}" class="inline" onsubmit="return confirm('Delete employee {{ $e->name }} ({{ $e->employee_id }})? Is employee ki punches/leaves ka record bhi affect ho sakta hai. This cannot be undone.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-red-600 hover:text-red-700 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Delete</button>
                                    </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-6 py-12 text-center">
                                    @if($search)
                                        <p class="mt-3 text-sm font-semibold text-slate-900">No employees found for this search</p>
                                        <p class="mt-1 text-sm text-slate-600">Try a different search or clear the filter.</p>
                                    @else
                                        <p class="mt-3 text-sm font-semibold text-slate-900">No employees yet</p>
                                        <p class="mt-1 text-sm text-slate-600">Add your first employee to start tracking attendance.</p>
                                        <a href="{{ route('employees.create') }}" class="mt-4 inline-flex items-center rounded-lg bg-sky-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Add Employee</a>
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
