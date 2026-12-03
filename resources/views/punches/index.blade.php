<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Attendance
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            @if (session('success'))
                <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded">
                    {{ session('success') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                <h3 class="font-medium text-gray-800 mb-4">Manual Test Punch</h3>
                <p class="text-sm text-gray-500 mb-4">Machine se punch aane se pehle yahan test punch daal kar check kar sakte hain. Ye punch biometric nahi, manual (mobile) ke tor par save hota hai.</p>
                <form method="POST" action="{{ route('punches.store') }}" class="flex flex-col sm:flex-row gap-3 sm:items-end">
                    @csrf
                    <div>
                        <label class="block text-sm font-medium text-gray-700">Employee ID *</label>
                        <input type="text" name="employee_id" value="{{ old('employee_id') }}" required placeholder="e.g. 7044" list="employee-ids" class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                        <datalist id="employee-ids">
                            @foreach ($employees as $emp)
                                <option value="{{ $emp->employee_id }}">{{ $emp->name }}</option>
                            @endforeach
                        </datalist>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">Punch Type *</label>
                        <select name="punch_type" class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                            <option value="in" {{ old('punch_type', 'in') == 'in' ? 'selected' : '' }}>In</option>
                            <option value="out" {{ old('punch_type') == 'out' ? 'selected' : '' }}>Out</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">Punch Time *</label>
                        <input type="datetime-local" name="punch_time" value="{{ old('punch_time') }}" required class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                    </div>
                    <button type="submit" class="bg-indigo-600 text-white px-4 py-2 rounded-md text-sm">Save Punch</button>
                </form>
            </div>

            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                <form method="GET" action="{{ route('punches.index') }}" class="flex flex-col sm:flex-row gap-2 mb-4">
                    <input type="text" name="employee_id" value="{{ $employee_id }}" placeholder="Employee ID dhoondo..." class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm w-64">
                    <input type="date" name="date" value="{{ $date }}" class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                    <button type="submit" class="bg-gray-800 text-white px-4 py-2 rounded-md text-sm">Filter</button>
                    @if ($employee_id || $date)
                        <a href="{{ route('punches.index') }}" class="text-sm text-gray-600 underline self-center">Clear</a>
                    @endif
                </form>

                <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left border-b">
                            <th class="py-2">Employee ID</th>
                            <th>Punch Time</th>
                            <th>Type</th>
                            <th>Source</th>
                            <th>Device Serial</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($punches as $p)
                            <tr class="border-b">
                                <td class="py-2">{{ $p->employee_id }}</td>
                                <td>{{ $p->punch_time ? \Carbon\Carbon::parse($p->punch_time)->format('d M Y, h:i A') : '—' }}</td>
                                <td>@if($p->punch_type === 'in')<span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700">In</span>@else<span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700">Out</span>@endif</td>
                                <td>{{ ucfirst(str_replace('_', ' ', $p->source)) }}</td>
                                <td>{{ $p->device_serial ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-4 text-gray-500">No punches yet. Upar form se test punch daal kar dekhein.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                </div>

                <div class="mt-4">
                    {{ $punches->links() }}
                </div>
            </div>

            <div>
                <a href="{{ route('dashboard') }}" class="text-sm text-gray-600 underline">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
