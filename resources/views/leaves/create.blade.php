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

                    @if(! $isAdmin && ! $myEmployee)
                        {{-- Round 4 P0 #6: unlinked account — the form must say so
                             up front and the submit must be disabled, instead of
                             letting store() error after the click. --}}
                        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                            Your account is not linked to any employee record yet — you cannot apply for leave. Please ask an admin to link your account first.
                        </div>
                    @endif

                    @if($isAdmin)
                    <div>
                        <label for="employee_id" class="block text-sm font-medium text-slate-700">Employee *</label>
                        <select id="employee_id" name="employee_id" required onchange="window.location.href='{{ route('leaves.create') }}?employee_id='+this.value" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                            <option value="">-- Select --</option>
                            @foreach ($employees as $e)
                                <option value="{{ $e->id }}" {{ old('employee_id', $selectedEmployeeId) == $e->id ? 'selected' : '' }}>{{ $e->name }} ({{ $e->employee_id }})</option>
                            @endforeach
                        </select>
                    </div>
                    @else
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Employee *</label>
                        <p class="mt-1 text-sm font-semibold text-slate-900">{{ $myEmployee?->name ?? '—' }} ({{ $myEmployee?->employee_id ?? '—' }})</p>
                        <input type="hidden" name="employee_id" value="{{ $selectedEmployeeId }}">
                    </div>
                    @endif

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
                            Remaining balance this year — Casual: {{ $balances['casual'] ? $balances['casual']->remaining() : 0 }} ({{ $balances['casual'] ? $balances['casual']->entitled : 0 }} entitled, {{ $balances['casual'] ? $balances['casual']->used : 0 }} used) · Earned: {{ $balances['earned'] ? $balances['earned']->remaining() : 0 }} ({{ $balances['earned'] ? $balances['earned']->entitled : 0 }} / {{ $balances['earned'] ? $balances['earned']->used : 0 }}) · Sick: {{ $balances['sick'] ? $balances['sick']->remaining() : 0 }} ({{ $balances['sick'] ? $balances['sick']->entitled : 0 }} / {{ $balances['sick'] ? $balances['sick']->used : 0 }}).
                            <span class="block text-xs text-slate-600 mt-1">Days reserved by pending leaves — Casual: {{ $pendingByType['casual'] ?? 0 }} · Earned: {{ $pendingByType['earned'] ?? 0 }} · Sick: {{ $pendingByType['sick'] ?? 0 }}. Reserved days are already deducted from the available balance.</span>
                            <span class="block text-xs text-slate-600 mt-1">Approved days taken this year — Casual: {{ $takenByType['casual'] ?? 0 }} · Earned: {{ $takenByType['earned'] ?? 0 }} · Sick: {{ $takenByType['sick'] ?? 0 }}. You cannot request more days than your leave balance.</span>
                        </div>
                    @else
                        <p class="text-xs text-slate-600">Select an employee above to see their remaining leave balance.</p>
                    @endif

                    <div>
                        <label for="from_date" class="block text-sm font-medium text-slate-700">From Date *</label>
                        <input type="date" id="from_date" name="from_date" value="{{ old('from_date') }}" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>

                    <div>
                        <label for="to_date" class="block text-sm font-medium text-slate-700">To Date *</label>
                        <input type="date" id="to_date" name="to_date" value="{{ old('to_date') }}" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>

                    <div class="flex items-start gap-2">
                        <input type="checkbox" id="half_day" name="half_day" value="1" {{ old('half_day') ? 'checked' : '' }} class="mt-1 h-4 w-4 rounded border-slate-300 text-sky-700 focus:ring-sky-500">
                        <div>
                            <label for="half_day" class="block text-sm font-medium text-slate-700">Half-day leave</label>
                            <p class="text-xs text-slate-500">Uses only 0.5 days from your balance. Only for a single day — From and To must be the same date — and only on a working day (not a weekend or holiday).</p>
                        </div>
                    </div>
                    <div>
                        <label for="half_period" class="block text-sm font-medium text-slate-700">Which half? (half-day only)</label>
                        <select id="half_period" name="half_period" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                            <option value="">-- Select half --</option>
                            <option value="first_half" {{ old('half_period') == 'first_half' ? 'selected' : '' }}>First half (morning)</option>
                            <option value="second_half" {{ old('half_period') == 'second_half' ? 'selected' : '' }}>Second half (afternoon)</option>
                        </select>
                        <p class="mt-1 text-xs text-slate-500">Required when Half-day leave is ticked; ignored for a full-day leave.</p>
                    </div>

                    <div>
                        <label for="reason" class="block text-sm font-medium text-slate-700">Reason</label>
                        <textarea id="reason" name="reason" rows="3" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">{{ old('reason') }}</textarea>
                    </div>

                    <div class="flex gap-3">
                        <button type="submit" @if(! $isAdmin && ! $myEmployee) disabled title="Please ask an admin to link your account first" @endif class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 @if(! $isAdmin && ! $myEmployee) opacity-50 cursor-not-allowed hover:bg-sky-800 @endif">Apply Leave</button>
                        <a href="{{ route('leaves.index') }}" class="text-sm text-slate-600 underline self-center">Cancel</a>
                    </div>
                </form>

            </div>
        </div>
    </div>
</x-app-layout>
