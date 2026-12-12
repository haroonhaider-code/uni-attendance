<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">&larr; Back to Dashboard</a>
        <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 font-semibold text-2xl text-slate-900 leading-tight">
            Daily Attendance - {{ \Carbon\Carbon::parse($date)->format('l, d M Y') }}
        </h1>
        <p class="mt-1 text-sm text-slate-600">Who was present, late, on leave or absent on this day - with names, not just counts.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <form method="GET" action="{{ route('reports.daily') }}" class="flex flex-wrap items-end gap-2">
                    <div>
                        <label for="date" class="block text-sm font-medium text-slate-700">Date</label>
                        <input id="date" type="date" name="date" value="{{ $date }}" class="mt-1 block border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11">
                    </div>
                    <x-primary-button>Filter</x-primary-button>
                    @if(request()->filled('date'))
                        <a href="{{ route('reports.daily') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline self-center focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Clear</a>
                    @endif
                    <a href="{{ route('reports.daily', ['date' => \Carbon\Carbon::parse($date)->subDay()->format('Y-m-d')]) }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">&larr; Previous day</a>
                    <a href="{{ route('reports.daily', ['date' => \Carbon\Carbon::parse($date)->addDay()->format('Y-m-d')]) }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">Next day &rarr;</a>
                    <a href="{{ route('reports.monthly', ['month' => \Carbon\Carbon::parse($date)->format('Y-m')]) }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">Monthly Report</a>
                </form>
                <div class="mt-4 flex flex-wrap gap-2 text-sm">
                    <span class="inline-flex items-center rounded-full bg-slate-100 px-3 py-1 font-semibold text-slate-700">Present: {{ $summary['present'] }}</span>
                    <span class="inline-flex items-center rounded-full bg-slate-100 px-3 py-1 font-semibold text-slate-700">Late: {{ $summary['late'] }}</span>
                    <span class="inline-flex items-center rounded-full bg-slate-100 px-3 py-1 font-semibold text-slate-700">On leave: {{ $summary['on_leave'] }}</span>
                    <span class="inline-flex items-center rounded-full bg-slate-100 px-3 py-1 font-semibold text-slate-700">Absent: {{ $summary['absent'] }}</span>
                    <span class="inline-flex items-center rounded-full bg-slate-100 px-3 py-1 font-semibold text-slate-700">Weekend/Holiday: {{ $summary['weekend_holiday'] }}</span>
                </div>
                <details class="mt-3">
                    <summary class="cursor-pointer text-sm font-semibold text-sky-700">How hours are calculated</summary>
                    <p class="mt-2 text-xs text-slate-600">Late = first-in after late time + grace. Gross = last Out minus first In. Effective = paired time only.</p>
                </details>
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                {{-- Phone par secondary columns hidden md:table-cell se chhupte hain taake
                     table side-scroll na kare; un ki maloomat primary cell ki md:hidden
                     doosri line mein hai. Desktop par poori table hai. Ye sirf dikhawa
                     hai, koi data ya action phone par ghayab nahi hota. --}}
                <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Employee</th>
                            <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Status</th>
                            <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">First In</th>
                            <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Last Out</th>
                            <th scope="col" class="hidden md:table-cell px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Gross</th>
                            <th scope="col" class="hidden md:table-cell px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Effective</th>
                            <th scope="col" class="hidden md:table-cell px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">OT Hours</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse($rows as $row)
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-4">
                                    <p class="font-semibold text-slate-900">{{ $row['name'] }}</p>
                                    <p class="text-xs text-slate-600">ID {{ $row['employee_id'] }} &middot; {{ $row['department'] }}</p>
                                
                                    <span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">Out {{ $row['last_out'] ?? 'Not yet' }} &middot; Gross {{ ($row['gross_hours'] ?? null) !== null ? number_format($row['gross_hours'], 1) . ' h' : '-' }} &middot; Eff {{ ($row['gross_hours'] ?? null) !== null ? number_format($row['effective_hours'] ?? 0, 1) . ' h' : '-' }} &middot; OT {{ $row['ot_hours'] }} h</span>
                                </td>
                                <td class="px-4 py-4">
                                    @if($row['status'] === 'Present')<span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">Present</span>
                                    @elseif($row['status'] === 'Late')<span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Late</span>
                                    @elseif($row['status'] === 'On leave')<span class="inline-flex items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">On leave</span>
                                    @elseif($row['status'] === 'Absent')<span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">Absent</span>
                                    @else<span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">{{ $row['status'] }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-4 text-slate-600">@if($row['first_in']){{ $row['first_in'] }}
                                @else<span class="italic text-slate-500">Not yet</span>
                                @endif</td>
                                <td class="hidden md:table-cell px-4 py-4 text-slate-600">@if($row['last_out']){{ $row['last_out'] }}
                                @else<span class="italic text-slate-500">Not yet</span>
                                @endif</td>
                                <td class="hidden md:table-cell px-4 py-4 text-right tabular-nums text-slate-600">@if(($row['gross_hours'] ?? null) !== null){{ number_format($row['gross_hours'], 1) }} h 
                                @else <span class="italic text-slate-500">-</span> 
                                @if($row['missing_out'] ?? false)<span class="text-xs font-semibold text-amber-700">missing Out</span>
                                @endif 
                                @endif</td>
                                <td class="hidden md:table-cell px-4 py-4 text-right tabular-nums text-slate-600">@if(($row['gross_hours'] ?? null) !== null){{ number_format($row['effective_hours'] ?? 0, 1) }} h @else <span class="italic text-slate-500">-</span> @endif</td>
                                <td class="hidden md:table-cell px-4 py-4 text-right tabular-nums text-slate-600">{{ $row['ot_hours'] }} h</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-12 text-center">
                                    <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" /></svg></span>
                                    <p class="mt-3 text-sm font-semibold text-slate-900">No active employees</p>
                                    <p class="mt-1 text-sm text-slate-600">Add employees first.</p>
                                    @can('manage-employees')
                                    <a href="{{ route('employees.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 mt-4">Add Employee</a>
                                    @endcan
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                </div>
            </div>

            <div>
                <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
