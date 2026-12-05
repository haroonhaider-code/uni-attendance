<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-2xl text-slate-900 leading-tight">
            Daily Attendance — {{ \Carbon\Carbon::parse($date)->format('l, d M Y') }}
        </h2>
        <p class="mt-1 text-sm text-slate-600">Who was present, late, on leave or absent on this day — with names, not just counts.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <form method="GET" action="{{ route('reports.daily') }}" class="flex flex-wrap items-end gap-2">
                    <div>
                        <label for="date" class="block text-sm font-medium text-slate-700">Date</label>
                        <input id="date" type="date" name="date" value="{{ $date }}" class="mt-1 block border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>
                    <button type="submit" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Show Day</button>
                    <a href="{{ route('reports.monthly', ['month' => \Carbon\Carbon::parse($date)->format('Y-m')]) }}" class="bg-white text-slate-700 ring-1 ring-inset ring-slate-300 px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Monthly Report</a>
                </form>
                <p class="mt-4 text-xs text-slate-600">Present: {{ $summary['present'] }} · Late: {{ $summary['late'] }} · On leave: {{ $summary['on_leave'] }} · Absent: {{ $summary['absent'] }} · Weekend/Holiday: {{ $summary['weekend_holiday'] }}. Late = first-in after shift late time + grace. Absent counts only working days that have ended. Gross = last Out minus first In (full span on site); Effective = sum of paired In→Out spans, excluding gaps between an Out and a later In. If a day has an In with no Out, Gross shows — with a missing Out note, never a guessed number.</p> {{-- Hisaab ke usool: Late = shift late time + grace ke baad first-in; Absent sirf guzre hue working days par count hota hai; Gross = last Out minus first In (poora span); Effective = sirf paired In→Out spans, beech ke gaps nikaal kar. --}}
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Employee</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Department</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Status</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">First In</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Last Out</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Gross</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Effective</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">OT Hours</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse($rows as $row)
                            <tr class="hover:bg-slate-50">
                                <td class="whitespace-nowrap px-6 py-4">
                                    <p class="font-semibold text-slate-900">{{ $row['name'] }}</p>
                                    <p class="text-xs text-slate-600">ID {{ $row['employee_id'] }}</p>
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $row['department'] }}</td>
                                <td class="whitespace-nowrap px-6 py-4">
                                    @if($row['status'] === 'Present')<span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">Present</span> {{-- Status badge — status ke hisaab se rang: Present emerald, Late amber, On leave sky, Absent slate; koi aur status ho to plain text mein dikhta hai. --}}
                                    @elseif($row['status'] === 'Late')<span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Late</span>
                                    @elseif($row['status'] === 'On leave')<span class="inline-flex items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">On leave</span>
                                    @elseif($row['status'] === 'Absent')<span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">Absent</span>
                                    @else<span class="text-slate-600">{{ $row['status'] }}</span>@endif
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $row['first_in'] ?? '—' }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $row['last_out'] ?? '—' }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">@if(($row['gross_hours'] ?? null) !== null){{ number_format($row['gross_hours'], 1) }} h @else — @if($row['missing_out'] ?? false)<span class="text-xs font-semibold text-amber-700">missing Out</span>@endif @endif</td> {{-- Gross '—' dikhata hai jab Out punch nahi hai — kabhi andaza nahi lagaya jata; 'missing Out' note ke saath. Effective hamesha number hota hai (0 bhi ho to). --}}
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ number_format($row['effective_hours'] ?? 0, 1) }} h</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $row['ot_hours'] }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-6 py-12 text-center">
                                    <p class="text-sm font-semibold text-slate-900">No active employees</p>
                                    <p class="mt-1 text-sm text-slate-600">Add employees first.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                </div>
            </div>

            <div>
                <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
