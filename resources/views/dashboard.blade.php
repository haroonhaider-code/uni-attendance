<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Uni Attendance — Dashboard
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4">
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-4"><div class="text-sm text-gray-500">Employees</div><div class="text-2xl font-bold">{{ $employeeCount }}</div></div>
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-4"><div class="text-sm text-gray-500">Departments</div><div class="text-2xl font-bold">{{ $departmentCount }}</div></div>
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-4"><div class="text-sm text-gray-500">Shifts</div><div class="text-2xl font-bold">{{ $shiftCount }}</div></div>
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-4"><div class="text-sm text-gray-500">Devices</div><div class="text-2xl font-bold">{{ $deviceCount }}</div></div>
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-4"><div class="text-sm text-gray-500">Punches</div><div class="text-2xl font-bold">{{ $punchCount }}</div></div>
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-4"><div class="text-sm text-gray-500">Leaves</div><div class="text-2xl font-bold">{{ $leaveCount }}</div></div>
            </div>

            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                <h3 class="font-semibold text-lg mb-4">Employees</h3>
                <table class="w-full text-sm">
                    <thead><tr class="text-left border-b"><th class="py-2">ID</th><th>Name</th><th>Designation</th><th>Department</th><th>Shift</th><th>Campus</th></tr></thead>
                    <tbody>
                        @forelse($employees as $e)
                        <tr class="border-b"><td class="py-2">{{ $e->employee_id }}</td><td>{{ $e->name }}</td><td>{{ $e->designation }}</td><td>{{ $e->department?->name }}</td><td>{{ $e->shift?->name }}</td><td>{{ $e->campus }}</td></tr>
                        @empty
                        <tr><td colspan="6" class="py-4 text-gray-500">No employees yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                <h3 class="font-semibold text-lg mb-4">Recent Punches</h3>
                @forelse($punches as $p)
                    <div class="py-1 text-sm">{{ $p->employee_id }} — {{ $p->punch_type }} — {{ $p->punch_time }} — {{ $p->source }}</div>
                @empty
                    <div class="text-sm text-gray-500">No punches yet. Machine se punch aate hi yahan dikhega.</div>
                @endforelse
            </div>

            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                <h3 class="font-semibold text-lg mb-4">Leaves</h3>
                @forelse($leaves as $l)
                    <div class="py-1 text-sm">{{ $l->employee?->name }} — {{ $l->type }} — {{ $l->from_date }} to {{ $l->to_date }} — {{ $l->status }}</div>
                @empty
                    <div class="text-sm text-gray-500">No leaves yet.</div>
                @endforelse
            </div>

        </div>
    </div>
</x-app-layout>