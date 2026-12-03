<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Devices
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
                    <form method="GET" action="{{ route('devices.index') }}" class="flex gap-2">
                        <input type="text" name="search" value="{{ $search }}" placeholder="Name, brand ya serial dhoondo..." class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm w-64">
                        <button type="submit" class="bg-gray-800 text-white px-4 py-2 rounded-md text-sm">Search</button>
                        @if ($search)
                            <a href="{{ route('devices.index') }}" class="text-sm text-gray-600 underline self-center">Clear</a>
                        @endif
                    </form>
                    <a href="{{ route('devices.create') }}" class="bg-indigo-600 text-white px-4 py-2 rounded-md text-sm text-center">+ Add Device</a>
                </div>

                <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left border-b">
                            <th class="py-2">Name</th>
                            <th>Brand</th>
                            <th>Model</th>
                            <th>Serial</th>
                            <th>IP Address</th>
                            <th>Port</th>
                            <th>Connection</th>
                            <th>Active</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($devices as $d)
                            <tr class="border-b">
                                <td class="py-2">{{ $d->name }}</td>
                                <td>{{ $d->brand }}</td>
                                <td>{{ $d->model ?? '-' }}</td>
                                <td>{{ $d->serial ?? '-' }}</td>
                                <td>{{ $d->ip_address ?? '-' }}</td>
                                <td>{{ $d->port }}</td>
                                <td>{{ $d->connection_type }}</td>
                                <td>{{ $d->is_active ? 'Yes' : 'No' }}</td>
                                <td class="text-right whitespace-nowrap">
                                    <a href="{{ route('devices.edit', $d) }}" class="text-indigo-600 underline mr-3">Edit</a>
                                    <form method="POST" action="{{ route('devices.destroy', $d) }}" class="inline" onsubmit="return confirm('Is device ko delete karna hai?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-red-600 underline">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="py-4 text-gray-500">No devices found. Add your first device (e.g. ZKTeco K40 Pro).</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                </div>

                <div class="mt-4">
                    {{ $devices->links() }}
                </div>
            </div>

            <div>
                <a href="{{ route('dashboard') }}" class="text-sm text-gray-600 underline">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
