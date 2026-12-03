<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Leaves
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
                    <form method="GET" action="{{ route('leaves.index') }}" class="flex gap-2">
                        <select name="status" class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                            <option value="">All statuses</option>
                            @foreach (['pending', 'approved', 'rejected'] as $s)
                                <option value="{{ $s }}" {{ $status == $s ? 'selected' : '' }}>{{ $s }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="bg-gray-800 text-white px-4 py-2 rounded-md text-sm">Filter</button>
                        @if ($status)
                            <a href="{{ route('leaves.index') }}" class="text-sm text-gray-600 underline self-center">Clear</a>
                        @endif
                    </form>
                    <a href="{{ route('leaves.create') }}" class="bg-indigo-600 text-white px-4 py-2 rounded-md text-sm text-center">+ Apply Leave</a>
                </div>

                <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left border-b">
                            <th class="py-2">Employee</th>
                            <th>Type</th>
                            <th>From</th>
                            <th>To</th>
                            <th>Reason</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($leaves as $l)
                            <tr class="border-b">
                                <td class="py-2">{{ $l->employee?->name ?? '-' }} ({{ $l->employee?->employee_id ?? '-' }})</td>
                                <td>{{ $l->type }}</td>
                                <td>{{ \Carbon\Carbon::parse($l->from_date)->format('d M Y') }}</td>
                                <td>{{ \Carbon\Carbon::parse($l->to_date)->format('d M Y') }}</td>
                                <td>{{ $l->reason ?? '-' }}</td>
                                <td>@if($l->status === 'pending')<span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700">Pending</span>@elseif($l->status === 'approved')<span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700">Approved</span>@elseif($l->status === 'rejected')<span class="inline-flex items-center rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-700">Rejected</span>@else{{ $l->status }}@endif</td>
                                <td class="text-right whitespace-nowrap">
                                    <a href="{{ route('leaves.edit', $l) }}" class="text-indigo-600 underline mr-3">Edit</a>
                                    <form method="POST" action="{{ route('leaves.destroy', $l) }}" class="inline" onsubmit="return confirm('Is leave ko delete karna hai?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-red-600 underline">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-4 text-gray-500">No leaves found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                </div>

                <div class="mt-4">
                    {{ $leaves->links() }}
                </div>
            </div>

            <div>
                <a href="{{ route('dashboard') }}" class="text-sm text-gray-600 underline">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
