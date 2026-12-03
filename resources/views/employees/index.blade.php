<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Employees
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            @if (session('success'))
                <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded">
                    {{ session('success') }}
                </div>
            @endif

            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-4">
                    <form method="GET" action="{{ route('employees.index') }}" class="flex gap-2">
                        <input type="text" name="search" value="{{ $search }}" placeholder="Name ya Employee ID dhoondo..." class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm w-64">
                        <button type="submit" class="bg-gray-800 text-white px-4 py-2 rounded-md text-sm">Search</button>
                        @if ($search)
                            <a href="{{ route('employees.index') }}" class="text-sm text-gray-600 underline self-center">Clear</a>
                        @endif
                    </form>
                    <a href="{{ route('employees.create') }}" class="bg-indigo-600 text-white px-4 py-2 rounded-md text-sm text-center">+ Add Employee</a>
                </div>

                <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left border-b">
                            <th class="py-2">ID</th>
                            <th>Name</th>
                            <th>Designation</th>
                            <th>Department</th>
                            <th>Shift</th>
                            <th>Campus</th>
                            <th>Role</th>
                            <th>Active</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($employees as $e)
                            <tr class="border-b">
                                <td class="py-2">{{ $e->employee_id }}</td>
                                <td>{{ $e->name }}</td>
                                <td>{{ $e->designation ?? '-' }}</td>
                                <td>{{ $e->department?->name ?? '-' }}</td>
                                <td>{{ $e->shift?->name ?? '-' }}</td>
                                <td>{{ $e->campus }}</td>
                                <td>{{ $e->role }}</td>
                                <td>{{ $e->is_active ? 'Yes' : 'No' }}</td>
                                <td class="text-right whitespace-nowrap">
                                    <a href="{{ route('employees.edit', $e) }}" class="text-indigo-600 underline mr-3">Edit</a>
                                    <form method="POST" action="{{ route('employees.destroy', $e) }}" class="inline" onsubmit="return confirm('Is employee ko delete karna hai?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-red-600 underline">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="py-4 text-gray-500">No employees found.</td>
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
                <a href="{{ route('dashboard') }}" class="text-sm text-gray-600 underline">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
