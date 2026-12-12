<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 font-semibold text-2xl text-slate-900 leading-tight">
            Apply Leave
        </h1>
        <p class="mt-1 text-sm text-slate-600">Submit a new leave request - type, dates and reason.</p>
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

                <form method="POST" action="{{ route('leaves.store') }}" class="space-y-5">
                    <h3 class="text-lg font-semibold text-slate-900">Leave Details</h3>
                    <p class="text-xs text-slate-600">* Required</p>
                    @csrf

                    @if(! ($isAdmin ?? false) && ! $myEmployee)
                        {{-- Round 4 P0 #6: unlinked account - the form must say so
                             up front and the submit must be disabled, instead of
                             letting store() error after the click. --}}
                        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                            Your account is not linked to any employee record yet - you cannot apply for leave. Please ask an admin to link your account first.
                        </div>
                    @endif

                    @if($canFileForOthers ?? ($isAdmin ?? false))
                    <div>
                        <label for="employee_id" class="block text-sm font-medium text-slate-700">Employee *</label>
                        <select id="employee_id" name="employee_id" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('employee_id') aria-invalid="true" aria-describedby="employee_id-error" @enderror>
                            <option value="">-- Select --</option>
                            @foreach ($employees as $e)
                                <option value="{{ $e->id }}" {{ old('employee_id', $selectedEmployeeId) == $e->id ? 'selected' : '' }}>{{ $e->name }} ({{ $e->employee_id }})</option>
                            @endforeach
                        </select>
                        <x-input-error id="employee_id-error" :messages="$errors->get('employee_id')" class="mt-1 w-full" />
                        {{-- Round 5 fix (Team 3 P1-6): "Load balances" was a
                             <button type="button"> with an inline onclick -
                             dead whenever JavaScript was off or blocked, and
                             invisible to keyboard/screen-reader navigation
                             as a link. It is a real <a> now, styled as a
                             button, whose href already carries the currently
                             selected employee (server-rendered) - it works
                             with no JavaScript at all. The script at the
                             bottom of this form keeps the href in sync when
                             the selection changes. --}}
                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            <a id="load-balances-link" href="{{ $selectedEmployeeId ? route('leaves.create').'?employee_id='.$selectedEmployeeId : route('leaves.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">Load balances</a>
                            <p class="text-xs text-slate-600">Select an employee, then click Load balances to see their remaining balance and existing leaves.</p>
                        </div>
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
                        <input type="hidden" name="employee_id" value="{{ $selectedEmployeeId }}">
                    </div>
                    @endif

                    <div>
                        <label for="type" class="block text-sm font-medium text-slate-700">Type *</label>
                        <select id="type" name="type" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('type') aria-invalid="true" aria-describedby="type-error" @enderror>
                            <option value="casual" {{ old('type', 'casual') == 'casual' ? 'selected' : '' }}>Casual</option>
                            <option value="earned" {{ old('type') == 'earned' ? 'selected' : '' }}>Earned</option>
                            <option value="sick" {{ old('type') == 'sick' ? 'selected' : '' }}>Sick</option>
                        </select>
                        <x-input-error id="type-error" :messages="$errors->get('type')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">Casual 15 days/yr, Earned 10, Sick 10 - see your remaining balance below.</p>
                    </div>

                    @if($selectedEmployeeId)
                        <div class="rounded-xl bg-sky-50 px-4 py-3 text-sm text-sky-700 ring-1 ring-inset ring-sky-200">
                            <p class="font-semibold text-slate-900">Remaining balance this year (days)</p>
                            <table class="mt-2 w-full divide-y divide-slate-100 text-sm">
                                <thead class="bg-slate-50">
                                    <tr class="text-left text-xs font-semibold uppercase tracking-wider text-slate-600">
                                        <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Type</th>
                                        <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Remaining</th>
                                        <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Entitled</th>
                                        <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Reserved</th>
                                    </tr>
                                </thead>
                                <tbody class="text-slate-700">
                                    @foreach(['casual' => 'Casual', 'earned' => 'Earned', 'sick' => 'Sick'] as $bt => $blabel)
                                    <tr class="border-t border-sky-200/60">
                                        <td class="px-4 py-1 font-semibold">{{ $blabel }}</td>
                                        <td class="px-4 py-1 text-right tabular-nums">{{ $balances->get($bt) ? $balances->get($bt)->remaining() : 0 }}</td>
                                        <td class="px-4 py-1 text-right tabular-nums">{{ $balances->get($bt) ? $balances->get($bt)->entitled : 0 }}</td>
                                        <td class="px-4 py-1 text-right tabular-nums">{{ $pendingByType[$bt] ?? 0 }}</td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            <p class="mt-2 text-xs text-slate-600">Reserved days are held by pending leaves and come back if the request is rejected.</p>
                            <p class="mt-1 text-xs text-slate-600">Approved days taken this year - Casual: {{ $takenByType['casual'] ?? 0 }} · Earned: {{ $takenByType['earned'] ?? 0 }} · Sick: {{ $takenByType['sick'] ?? 0 }}. You cannot request more days than your leave balance.</p>
                        </div>
                    @else
                        <p class="text-xs text-slate-600">Select an employee above to see their remaining leave balance.</p>
                    @endif

                    {{-- Round 3 (Market: holiday/overlap display) - what is
                         already on file for this employee and the upcoming
                         holidays, so a clashing date is visible BEFORE
                         submitting instead of failing in store(). Existing
                         data only - nothing is invented. --}}
                    @if(! empty($upcomingHolidays) && $upcomingHolidays->count())
                        <div class="rounded-xl bg-slate-50 px-4 py-3 text-sm text-slate-700 ring-1 ring-inset ring-slate-200">
                            <p class="font-semibold text-slate-900">Upcoming holidays</p>
                            <ul class="mt-1 list-disc pl-5">
                                @foreach($upcomingHolidays as $h)
                                    <li>{{ \Carbon\Carbon::parse($h->date)->format('d M Y (D)') }} - {{ $h->name }}</li>
                                @endforeach
                            </ul>
                            <p class="mt-1 text-xs text-slate-600">Leave cannot be taken on a holiday - those days are not counted.</p>
                        </div>
                    @endif
                    @if($selectedEmployeeId && ! empty($existingLeaves) && $existingLeaves->count())
                        <div class="rounded-xl bg-slate-50 px-4 py-3 text-sm text-slate-700 ring-1 ring-inset ring-slate-200">
                            <p class="font-semibold text-slate-900">Existing leaves on file</p>
                            <ul class="mt-1 list-disc pl-5">
                                @foreach($existingLeaves as $l)
                                    <li>{{ ucfirst($l->type) }}: {{ \Carbon\Carbon::parse($l->from_date)->format('d M Y') }} – {{ \Carbon\Carbon::parse($l->to_date)->format('d M Y') }} ({{ ucfirst($l->status) }})@if($l->half_day)
                                     - Half day ({{ $l->half_period === 'first_half' ? 'First half' : 'Second half' }})@endif</li>
                                @endforeach
                            </ul>
                            <p class="mt-1 text-xs text-slate-600">A new leave overlapping an approved or pending leave will be rejected.</p>
                        </div>
                    @endif

                    <h3 class="border-t border-slate-200 pt-5 text-lg font-semibold text-slate-900">Dates and Reason</h3>
                    <div>
                        <label for="from_date" class="block text-sm font-medium text-slate-700">From Date *</label>
                        <input type="date" id="from_date" name="from_date" value="{{ old('from_date') }}" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('from_date') aria-invalid="true" aria-describedby="from_date-error" @enderror>
                        <x-input-error id="from_date-error" :messages="$errors->get('from_date')" class="mt-1 w-full" />
                    </div>

                    <div>
                        <label for="to_date" class="block text-sm font-medium text-slate-700">To Date *</label>
                        <input type="date" id="to_date" name="to_date" value="{{ old('to_date') }}" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('to_date') aria-invalid="true" aria-describedby="to_date-error" @enderror>
                        <x-input-error id="to_date-error" :messages="$errors->get('to_date')" class="mt-1 w-full" />
                    </div>

                    <div class="flex items-start gap-2">
                        <input type="checkbox" id="half_day" name="half_day" value="1" {{ old('half_day') ? 'checked' : '' }} class="mt-1 h-5 w-5 rounded border-slate-400 text-sky-700 focus:ring-sky-600">
                        <div>
                            <label for="half_day" class="block text-sm font-medium text-slate-700">Half-day leave</label>
                            <p class="text-xs text-slate-600">Uses 0.5 days. Single day only (From = To), on a working day.</p>
                        </div>
                    </div>
                    {{-- Round 3 (Team 3 P2): "Which half?" only applies to a
                         half-day leave - it was always visible, so a
                         full-day applicant could pick a half and wonder why
                         it was ignored. Master Report 7 (Team 3 P1-6):
                         the wrap used to be hidden SERVER-side unless
                         old('half_day') - with JS off (or before the
                         script ran) a half-day applicant could never see
                         the field at all. It is VISIBLE by default now;
                         the script below hides it on load when the box is
                         unchecked (progressive enhancement). --}}
                    <div id="half-period-wrap">
                        <label for="half_period" class="block text-sm font-medium text-slate-700">Which half? (half-day only)</label>
                        <select id="half_period" name="half_period" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('half_period') aria-invalid="true" aria-describedby="half_period-error" @enderror>
                            <option value="">-- Select half --</option>
                            <option value="first_half" {{ old('half_period') == 'first_half' ? 'selected' : '' }}>First half (morning)</option>
                            <option value="second_half" {{ old('half_period') == 'second_half' ? 'selected' : '' }}>Second half (afternoon)</option>
                        </select>
                        <x-input-error id="half_period-error" :messages="$errors->get('half_period')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">Required when Half-day leave is ticked; ignored for a full-day leave.</p>
                    </div>

                    <div>
                        <label for="reason" class="block text-sm font-medium text-slate-700">Reason</label>
                        <textarea id="reason" name="reason" rows="3" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('reason') aria-invalid="true" aria-describedby="reason-error" @enderror>{{ old('reason') }}</textarea>
                        <x-input-error id="reason-error" :messages="$errors->get('reason')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">Only HR/admin and you can see this reason - your department head cannot.</p>
                    </div>

                    <div class="flex gap-3">
                        <button type="submit" @if(! ($isAdmin ?? false) && ! $myEmployee) disabled title="Please ask an admin to link your account first" 
                        @endif class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 
                        @if(! ($isAdmin ?? false) && ! $myEmployee) opacity-50 cursor-not-allowed hover:bg-sky-800 
                        @endif">Apply Leave</button>
                        <a href="{{ route('leaves.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50 self-center">Cancel</a>
                    </div>

                    <script nonce="{{ $cspNonce ?? '' }}">
                        // Round 3 (Team 3 P2): show "Which half?" only when the half-day box is ticked.
                        // Master Report 7 (Team 3 P1-6): the wrap is visible by default in the markup -
                        // the script hides it on LOAD when the box is unchecked, so the field still works
                        // with JS off (progressive enhancement) and old('half_day') is respected.
                        (function () {
                            var box = document.getElementById('half_day');
                            var wrap = document.getElementById('half-period-wrap');
                            if (!box || !wrap) return;
                            wrap.style.display = box.checked ? '' : 'none';
                            box.addEventListener('change', function () { wrap.style.display = box.checked ? '' : 'none'; });
                        })();
                        // D8: employee badalte hi balance box khud load ho - pehle sirf link ka href update hota tha, click karna parta tha. Ab select badalte hi page us employee ke sath reload hota hai; link ab bhi hai (no-JS fallback).
                        (function () {
                            var select = document.getElementById('employee_id');
                            var link = document.getElementById('load-balances-link');
                            if (!select || !link) return;
                            var base = '{{ route('leaves.create') }}';
                            select.addEventListener('change', function () {
                                if (select.value) {
                                    window.location.href = base + '?employee_id=' + encodeURIComponent(select.value);
                                }
                            });
                        })();
                    </script>
                </form>

            </div>
        </div>
    </div>
</x-app-layout>
