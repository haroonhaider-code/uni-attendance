<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h2 class="mt-1 font-semibold text-2xl text-slate-900 leading-tight">
            Attendance
        </h2>
        <p class="mt-1 text-sm text-slate-600">Punch records from devices, manual entries and corrections.</p>
        <p class="mt-2 text-sm"><a href="{{ route('dashboard') }}" class="font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">&larr; Back to Dashboard</a></p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            @if ($errors->any())
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if($noLinkedEmployee ?? false)
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                    Your account is not linked to any employee record yet - your attendance will not show here. Ask an admin to link your account.
                </div>
            @endif

            @can('manage-punches')
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <h3 class="text-lg font-semibold text-slate-900 mb-2">Record Punch (HR correction)</h3>
                <p class="text-sm text-slate-600 mb-4">This writes directly to the attendance record and is audit-logged. Use it only when the machine missed a punch or a correction is needed - it is not a test entry. The punch is saved as a manual entry, never as a biometric punch. Punches cannot be edited or deleted afterwards; a wrong entry is corrected with a new audited entry.</p>
                <form method="POST" action="{{ route('punches.store') }}" class="flex flex-col sm:flex-row flex-wrap gap-3 sm:items-end">
                    @csrf
                    <div>
                        <label for="employee_id" class="block text-sm font-medium text-slate-700">Employee *</label>
                        {{-- D17: pehle free-text box + datalist tha - naam likhne se match nahi hota tha, numeric ID yaad rakhna parta tha. Ab dropdown hai: "Name (ID)", overtime form jaisa. --}}
                        <select id="employee_id" name="employee_id" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                            <option value="">Select employee</option>
                            @foreach ($employees as $emp)
                                <option value="{{ $emp->employee_id }}" {{ old('employee_id') == $emp->employee_id ? 'selected' : '' }}>{{ $emp->name }} ({{ $emp->employee_id }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="punch_type" class="block text-sm font-medium text-slate-700">Punch Type *</label>
                        <select id="punch_type" name="punch_type" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                            <option value="in" {{ old('punch_type', 'in') == 'in' ? 'selected' : '' }}>In</option>
                            <option value="out" {{ old('punch_type') == 'out' ? 'selected' : '' }}>Out</option>
                        </select>
                    </div>
                    <div>
                        <label for="punch_time" class="block text-sm font-medium text-slate-700">Punch Time *</label>
                        <input id="punch_time" type="datetime-local" name="punch_time" value="{{ old('punch_time') }}" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>
                    <div class="sm:min-w-64">
                        <label for="note" class="block text-sm font-medium text-slate-700">Note (reason for correction)</label>
                        <input id="note" type="text" name="note" value="{{ old('note') }}" placeholder="e.g. K40 missed fingerprint" aria-label="Correction note" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>
                    <button type="submit" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Save Punch</button>
                </form>
            </div>
            @endcan

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                {{-- Filter row (Haroon, 2026-12-07): pehle paanch fields +
                     halka white Filter button ek bheed wali row mein the,
                     aur khaali list par Filter dabane se kuch nazar nahi
                     aata tha. Ab tidy grid hai, Filter asli primary action
                     hai, aur neeche result count batata hai ke kitni
                     punches dikh rahi hain. --}}
                <form method="GET" action="{{ route('punches.index') }}" class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6 items-end mb-4">
                    {{-- P2-16: the employee filter is shown to approvers AND
                         explicitly to department managers - a manager can
                         filter by employee in the controller, so they must
                         get the input for their own department's staff
                         (the datalist below is the controller's scoped
                         $employees list: own department only for a
                         manager, never all staff). --}}
                    @if(auth()->user()->isDepartmentManager() || auth()->user()->canany(['manage-employees', 'approve-leaves']))
                    <div>
                        <label for="filter_employee_id" class="block text-sm font-medium text-slate-700">Employee ID</label>
                        <input id="filter_employee_id" type="text" name="employee_id" value="{{ $employee_id }}" placeholder="Search by Employee ID..." list="filter-employee-ids" aria-label="Filter by employee ID" class="border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm w-full">
                        <datalist id="filter-employee-ids">
                            @foreach ($employees as $emp)
                                <option value="{{ $emp->employee_id }}">{{ $emp->name }}</option>
                            @endforeach
                        </datalist>
                    </div>
                    @endif
                    <div>
                        <label for="filter_date" class="block text-sm font-medium text-slate-700">Single date</label>
                        <input id="filter_date" type="date" name="date" value="{{ $date }}" aria-label="Filter by single date" class="border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm w-full">
                    </div>
                    <div>
                        <label for="filter_month" class="block text-sm font-medium text-slate-700">Month</label>
                        <input id="filter_month" type="month" name="month" value="{{ $month }}" aria-label="Filter by month" class="border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm w-full">
                    </div>
                    <div>
                        <label for="filter_from" class="block text-sm font-medium text-slate-700">From</label>
                        <input id="filter_from" type="date" name="from" value="{{ $from }}" aria-label="Date range from" class="border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm w-full">
                    </div>
                    <div>
                        <label for="filter_to" class="block text-sm font-medium text-slate-700">To</label>
                        <input id="filter_to" type="date" name="to" value="{{ $to }}" aria-label="Date range to" class="border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm w-full">
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="submit" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Filter</button>
                        @if ($employee_id || $date || $month || $from || $to)
                            <a href="{{ route('punches.index') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Clear</a>
                        @endif
                    </div>
                </form>
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                    <p class="text-xs text-slate-600">Pick a single date, a month, or a From/To range.</p>
                    <p class="text-sm text-slate-600">Showing {{ $punches->total() }} {{ $punches->total() === 1 ? 'punch' : 'punches' }}@if($employee_id || $date || $month || $from || $to) matching these filters @endif</p>
                </div>

                <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Employee</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Department</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Punch Time</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Type</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Late / Early</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Source</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Device Serial</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Verification</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Note</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Correction</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse($punches as $p)
                            <tr class="transition hover:bg-sky-50/50">
                                <td class="whitespace-nowrap px-6 py-4">
                                    <p class="font-semibold text-slate-900">@if($p->employee?->name){{ $p->employee->name }}
                                    @else<span class="italic text-slate-400">Not set</span>
                                    @endif</p>
                                    <p class="text-xs text-slate-600">ID {{ $p->employee_id }}</p>
                                </td>
                                <td class="whitespace-nowrap px-6 py-4">@if($p->employee?->department?->name)<span class="inline-flex items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">{{ $p->employee->department->name }}</span>
                                @else<span class="italic text-slate-400">Not set</span>
                                @endif</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">@if($p->punch_time){{ \Carbon\Carbon::parse($p->punch_time)->format('d M Y, h:i A') }}
                                @else<span class="italic text-slate-400">Not set</span>
                                @endif</td>
                                <td class="whitespace-nowrap px-6 py-4">@if($p->punch_type === 'in')<span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">In</span>
                                @else<span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Out</span>
                                @endif</td>
                                {{-- Employee fix (2026-12-03): Late/Early badge
                                     per punch - an "in" punch after the
                                     shift's late_time (+ grace) is Late, an
                                     "out" punch before min_exit_time is an
                                     early out. Uses the punch's own date
                                     and the employee's shift (default
                                     shift when they have none). --}}
                                @php
                                    $rowShift = $p->employee?->shift ?? $shift ?? null;
                                    $punchAt = $p->punch_time ? \Carbon\Carbon::parse($p->punch_time) : null;
                                    $isLateRow = false;
                                    $isEarlyRow = false;
                                    if ($punchAt && $rowShift) {
                                        if ($p->punch_type === 'in' && $rowShift->late_time) {
                                            $lateAt = $punchAt->copy()->setTimeFromTimeString($rowShift->late_time)->addMinutes((int) ($rowShift->grace_minutes ?? 0));
                                            $isLateRow = $punchAt->gt($lateAt);
                                        } elseif ($p->punch_type === 'out' && $rowShift->min_exit_time) {
                                            $minExit = $punchAt->copy()->setTimeFromTimeString($rowShift->min_exit_time);
                                            $isEarlyRow = $punchAt->lt($minExit);
                                        }
                                    }
                                @endphp
                                <td class="whitespace-nowrap px-6 py-4">@if($isLateRow)<span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Late</span>
                                @elseif($isEarlyRow)<span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Early out</span>
                                @else<span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">On time</span>
                                @endif</td>
                                {{-- Source label (AttendancePunch::sourceLabel()):
                                     reads the source directly, with the
                                     note-based branches for rows created
                                     before migration 210100 backfilled them.
                                     'auto' reads "Auto check-out" - never a
                                     biometric label. --}}
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $p->sourceLabel() }}@if($p->source === 'auto')
                                 <span class="inline-flex items-center rounded-full bg-sky-50 px-2 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/30">system</span>@endif</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">@if($p->device_serial){{ $p->device_serial }}
                                @else<span class="italic text-slate-400">Not set</span>
                                @endif</td>
                                <td class="whitespace-nowrap px-6 py-4">
                                    @if($p->verification_status === 'verified')
                                        <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">Verified ({{ implode(' + ', $p->verificationFactorsArray()) }})</span>
                                    @elseif($p->verification_status === 'incomplete')
                                        <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Incomplete - needs a second factor (only {{ implode(' + ', $p->verificationFactorsArray()) ?: 'nothing' }} recorded)</span>
                                    @elseif($p->verification_status === 'not_applicable')
                                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-300">Manual</span>
                                    @else
                                        <span class="italic text-slate-400">Not set</span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 text-slate-600">@if($p->note){{ $p->note }}
                                @else<span class="italic text-slate-400">Not set</span>
                                @endif</td>
                                {{-- Per-row correction link, prefilling ?date= like the
                                     per-day link on the employee record page
                                     (employees/show) - the correction form reads
                                     request('date') and pre-fills the Date field. --}}
                                <td class="whitespace-nowrap px-6 py-4">@if($p->punch_time)<a href="{{ route('punch-corrections.create', ['date' => \Carbon\Carbon::parse($p->punch_time)->format('Y-m-d')]) }}" class="text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Request correction</a>
                                @else<span class="italic text-slate-400">Not set</span>
                                @endif</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="px-6 py-12 text-center">
                                    @if($employee_id || $date || $month || $from || $to)
                                        <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7.5L12 3 4 7.5v9L12 21l8-4.5v-9zM12 12L4 7.5M12 12l8-4.5M12 12v9" /></svg></span>
                                        <p class="mt-3 text-sm font-semibold text-slate-900">No punches found for this search</p>
                                        <p class="mt-1 text-sm text-slate-600">Try a different search or clear the filter.</p>
                                    @else
                                        <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7.5L12 3 4 7.5v9L12 21l8-4.5v-9zM12 12L4 7.5M12 12l8-4.5M12 12v9" /></svg></span>
                                        <p class="mt-3 text-sm font-semibold text-slate-900">No punches yet</p>
                                        <p class="mt-1 text-sm text-slate-600">Punches will appear here as soon as the machine records them.</p>
                                    @endif
                                </td>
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
                <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
