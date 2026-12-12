<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 font-semibold text-2xl text-slate-900 leading-tight">
            Request Punch Correction
        </h1>
        <p class="mt-1 text-sm text-slate-600">Request a correction for a missed fingerprint punch.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-xl p-6">

                @if ($errors->any())
                    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl mb-4" role="alert">
                        <ul class="list-disc pl-5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('punch-corrections.store') }}" class="space-y-5">
                    <h3 class="text-lg font-semibold text-slate-900">Correction Details</h3>
                    <p class="text-xs text-slate-600">* Required</p>
                    @csrf

                    @if(! ($canDecide ?? false) && ! $myEmployee)
                        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                            Your account is not linked to any employee record yet - you cannot request a correction. Please ask an admin to link your account first.
                        </div>
                    @endif

                    @if($canDecide ?? false)
                    <div>
                        <label for="employee_id" class="block text-sm font-medium text-slate-700">Employee *</label>
                        <select id="employee_id" name="employee_id" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('employee_id') aria-invalid="true" aria-describedby="employee_id-error" @enderror>
                            <option value="">-- Select --</option>
                            @foreach ($employees as $e)
                                <option value="{{ $e->id }}" {{ old('employee_id') == $e->id ? 'selected' : '' }}>{{ $e->name }} ({{ $e->employee_id }})</option>
                            @endforeach
                        </select>
                        <x-input-error id="employee_id-error" :messages="$errors->get('employee_id')" class="mt-1 w-full" />
                    </div>
                    @else
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Employee *</label>
                        <p class="mt-1 text-sm font-semibold text-slate-900">@if($myEmployee?->name){{ $myEmployee->name }}
                        @else<span class="italic text-slate-500">Not set</span>
                        @endif
                         (@if($myEmployee?->employee_id){{ $myEmployee->employee_id }}
                        @else<span class="italic text-slate-500">Not set</span>
                        @endif)</p>
                        <input type="hidden" name="employee_id" value="{{ $myEmployee?->id }}">
                    </div>
                    @endif

                    <div>
                        <label for="date" class="block text-sm font-medium text-slate-700">Date *</label>
                        {{-- Round 3 (Market): pre-filled from ?date=YYYY-MM-DD when
                             the employee dashboard's per-row "Request correction"
                             link opens this form - the date is already known, so
                             it is not re-typed. Old input still wins after a
                             validation error. --}}
                        <input type="date" id="date" name="date" value="{{ old('date', request('date')) }}" max="{{ \Carbon\Carbon::today()->toDateString() }}" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('date') aria-invalid="true" aria-describedby="date-error" @enderror>
                        <x-input-error id="date-error" :messages="$errors->get('date')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600"><a id="view-punches-link" href="{{ route('punches.index', ['date' => old('date', request('date'))]) }}" class="font-semibold text-sky-700 hover:text-sky-800 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">View punches for this date</a> - see what the machine actually recorded before you claim times.</p>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="claimed_in" class="block text-sm font-medium text-slate-700">Claimed In Time</label>
                            <input type="time" id="claimed_in" name="claimed_in" value="{{ old('claimed_in') }}" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('claimed_in') aria-invalid="true" aria-describedby="claimed_in-error" @enderror>
                            <x-input-error id="claimed_in-error" :messages="$errors->get('claimed_in')" class="mt-1 w-full" />
                        </div>
                        <div>
                            <label for="claimed_out" class="block text-sm font-medium text-slate-700">Claimed Out Time</label>
                            <input type="time" id="claimed_out" name="claimed_out" value="{{ old('claimed_out') }}" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('claimed_out') aria-invalid="true" aria-describedby="claimed_out-error" @enderror>
                            <x-input-error id="claimed_out-error" :messages="$errors->get('claimed_out')" class="mt-1 w-full" />
                        </div>
                    </div>
                    <p class="text-xs text-slate-600">Fill in the In time, the Out time, or both - at least one is required.</p>

                    <div>
                        <label for="reason" class="block text-sm font-medium text-slate-700">Reason *</label>
                        <textarea id="reason" name="reason" rows="3" required placeholder="e.g. Fingerprint did not register at the morning check-in." class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('reason') aria-invalid="true" aria-describedby="reason-error" @enderror>{{ old('reason') }}</textarea>
                        <x-input-error id="reason-error" :messages="$errors->get('reason')" class="mt-1 w-full" />
                    </div>

                    <div class="flex gap-3">
                        <button type="submit" @if(! ($canDecide ?? false) && ! $myEmployee) disabled title="Please ask an admin to link your account first" 
                        @endif class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 
                        @if(! ($canDecide ?? false) && ! $myEmployee) opacity-50 cursor-not-allowed hover:bg-sky-800 
                        @endif">Submit Request</button>
                        <a href="{{ route('punch-corrections.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50 self-center">Cancel</a>
                    </div>

                    <script nonce="{{ $cspNonce ?? '' }}">
                        // Keep the "View punches for this date" link in sync
                        // with the Date field (same pattern as the
                        // "Load balances" link on leaves/create). The link
                        // also works with no JS - its server-rendered href
                        // already carries the pre-filled date, if any.
                        (function () {
                            var input = document.getElementById('date');
                            var link = document.getElementById('view-punches-link');
                            if (!input || !link) return;
                            var base = '{{ route('punches.index') }}';
                            input.addEventListener('change', function () {
                                link.href = input.value ? base + '?date=' + encodeURIComponent(input.value) : base;
                            });
                        })();
                    </script>
                </form>

            </div>
        </div>
    </div>
</x-app-layout>
