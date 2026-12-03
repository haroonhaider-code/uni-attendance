<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-slate-900 leading-tight">
            Apply Leave
        </h2>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-xl p-6">

                @if ($errors->any())
                    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded mb-4">
                        <ul class="list-disc pl-5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('leaves.store') }}" class="space-y-4">
                    @csrf

                    <div>
                        <label for="employee_id" class="block text-sm font-medium text-slate-700">Employee *</label>
                        <select id="employee_id" name="employee_id" required onchange="window.location.href='{{ route('leaves.create') }}?employee_id='+this.value" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                            <option value="">-- Select --</option>
                            @foreach ($employees as $e)
                                <option value="{{ $e->id }}" {{ old('employee_id', $selectedEmployeeId) == $e->id ? 'selected' : '' }}>{{ $e->name }} ({{ $e->employee_id }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="type" class="block text-sm font-medium text-slate-700">Type *</label>
                        <select id="type" name="type" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                            <option value="casual" {{ old('type', 'casual') == 'casual' ? 'selected' : '' }}>Casual</option>
                            <option value="earned" {{ old('type') == 'earned' ? 'selected' : '' }}>Earned</option>
                            <option value="sick" {{ old('type') == 'sick' ? 'selected' : '' }}>Sick</option>
                        </select>
                    </div>

                    @if($selectedEmployeeId)
                        <div class="rounded-lg bg-sky-50 px-3 py-2 text-sm text-sky-700">
                            Approved days taken this year — Casual: {{ $takenByType['casual'] ?? 0 }} · Earned: {{ $takenByType['earned'] ?? 0 }} · Sick: {{ $takenByType['sick'] ?? 0 }}.
                            <span class="block text-xs text-slate-600 mt-1">No entitlement/remaining balance is stored yet — remaining balance is a Phase 2 item. These are approved days taken only.</span>
                        </div>
                    @else
                        <p class="text-xs text-slate-600">Select an employee above to see their approved days taken this year.</p>
                    @endif

                    <div>
                        <label for="from_date" class="block text-sm font-medium text-slate-700">From Date *</label>
                        <input type="date" id="from_date" name="from_date" value="{{ old('from_date') }}" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm"
                    </div>

                    <div>
                        <label for="to_date" class="block text-sm font-medium text-slate-700">To Date *</label>
                        <input type="date" id="to_date" name="to_date" value="{{ old('to_date') }}" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm"
                    </div>

                    <div>
                        <label for="reason" class="block text-sm font-medium text-slate-700">Reason</label>
                        <textarea id="reason" name="reason" rows="3" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm"{{ old('reason') }}</textarea>
                    </div>

                    <div class="flex gap-3">
                        <button type="submit" class="bg-sky-600 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Apply Leave</button>
                        <a href="{{ route('leaves.index') }}" class="text-sm text-slate-600 underline self-center">Cancel</a>
                    </div>
                </form>

            </div>
        </div>
    </div>
</x-app-layout>
