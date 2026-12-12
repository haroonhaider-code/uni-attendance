{{--
    leave-encashment/index.blade.php - Year-End Leave Encashment report (Haroon, 2026-12-04).
    OPTIONAL, OFF by default. The report is calculated live from leave balances
    + the year's setting - it is never stored and never pays anything.
    Admin/HR see everyone; Department Head sees their department read-only;
    a plain employee / IT login sees only their own row, read-only.
    When encashment is OFF, no amounts are shown at all - only the default rule.
--}}
<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">&larr; Back to Dashboard</a>
        <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Year-End Leave Encashment - {{ $year }}
        </h1>
        <p class="mt-1 text-sm text-slate-600">Off by default; never pays automatically.@if($scopeNote) <strong class="text-sky-700">{{ $scopeNote }}</strong>@endif</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            <form method="GET" action="{{ route('year-end-encashment.index') }}" class="flex flex-wrap items-center gap-2">
                <label for="year" class="text-sm font-medium text-slate-700">Closing year</label>
                <input id="year" type="number" name="year" value="{{ $year }}" min="2020" max="2100" class="w-28 rounded-lg border-slate-400 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600 min-h-11">
                <x-primary-button>Filter</x-primary-button>
                @if(request()->filled('year'))
                    <a href="{{ route('year-end-encashment.index') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline self-center focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Clear</a>
                @endif
                @can('manage-leave-encashment')
                <a href="{{ route('year-end-encashment.settings', ['year' => $year]) }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">Year-End Settings</a>
                @endcan
            </form>

            @if(!$report['enabled'])
            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="px-6 py-5">
                    <h3 class="text-lg font-semibold text-slate-900">Encashment is OFF for {{ $year }} (default)</h3>
                    <p class="mt-1 text-sm text-slate-600">Unused casual and sick days lapse; earned days carry up to 5.</p>
                </div>
            </section>
            {{-- F60: OFF-state preview - kaun se employees ke kitne unused days hain, agar encashment ON hota to kitne encashable hote. Sirf andaza hai: koi raqam nahi, kuch payable nahi, aur yahan se kuch Paid mark nahi ho sakta. --}}
            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-5">
                    <h3 class="text-lg font-semibold text-slate-900">Preview - unused days for {{ $year }} (encashment OFF)</h3>
                    <p class="mt-0.5 text-sm text-slate-600">Preview only. No amounts, nothing owed.</p>
                    <p class="mt-1 text-sm text-slate-600">Total: {{ $preview['total_days'] }} day(s) across {{ $preview['employee_count'] }} employee(s).</p>
                </div>
                {{-- Phone par secondary columns hidden md:table-cell se chhupte hain taake
                     table side-scroll na kare; un ki maloomat primary cell ki md:hidden
                     doosri line mein hai. Desktop par poori table hai. Ye sirf dikhawa
                     hai, koi data ya action phone par ghayab nahi hota. --}}
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Employee</th>
                                <th scope="col" class="hidden md:table-cell px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Casual</th>
                                <th scope="col" class="hidden md:table-cell px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Earned</th>
                                <th scope="col" class="hidden md:table-cell px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Sick</th>
                                <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Total would-be encashable (days)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            {{-- Haroon, 2026-12-07: har employee ki ek hi row, pehle har type ki alag row thi, is liye ek employee 3 dafa dikhta tha. Har type wale khane mein encashable days bara aur unused/carried chhota likha hai, taake koi maloomat na ghate. --}}
                            @forelse($preview['groups'] as $group)
                                <tr class="hover:bg-slate-50">
                                    <td class="px-4 py-4 font-semibold text-slate-900">
                                        {{ $group['employee']->name }}
                                        <span class="block text-xs font-normal text-slate-600">ID {{ $group['employee']->employee_id }}</span>
                                    
                                    <span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">Casual {{ $group['types']['casual']['encashable_days'] ?? 0 }} &middot; Earned {{ $group['types']['earned']['encashable_days'] ?? 0 }} &middot; Sick {{ $group['types']['sick']['encashable_days'] ?? 0 }}</span>
                                </td>
                                    @foreach(['casual', 'earned', 'sick'] as $type)
                                        @php $cell = $group['types'][$type] ?? null; @endphp
                                        <td class="hidden md:table-cell px-4 py-4 text-right tabular-nums">
                                            <span class="font-semibold text-slate-900">{{ $cell ? $cell['encashable_days'] : 0 }}</span>
                                            @if($cell)
                                            <span class="block text-xs font-normal text-slate-600">{{ $cell['unused'] }} unused · {{ $cell['carried'] }} carried</span>
                                            @endif
                                        </td>
                                    @endforeach
                                    <td class="px-4 py-4 text-right tabular-nums font-semibold text-slate-900">{{ $group['total'] }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-4 py-12 text-center">
                                        <p class="text-sm font-semibold text-slate-900">No unused days to preview</p>
                                        <p class="mt-1 text-sm text-slate-600">Nobody has unused days above the carry for {{ $year }} - or no leave balances exist for this year yet.</p>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
            @else
            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-5">
                    <h3 class="text-lg font-semibold text-slate-900">Encashment report - {{ $year }} (ON)</h3>
                    <p class="mt-0.5 text-sm text-slate-600">Encashable days are unused days above the carry, capped at {{ $report['max_encashable_days'] }} day(s) per employee. @if($report['rate_per_day'] === null)<span class="font-semibold text-amber-700">No per-day rate set yet. Ask Admin/HR to set it.</span>
                    @else
                     Rate: Rs {{ number_format($report['rate_per_day'], 2) }} per day.@endif This report pays nobody; Admin/HR mark payment by hand.</p>
                    <p class="mt-1 text-sm text-slate-600">Total: {{ $report['total_days'] }} encashable day(s)@if($report['total_amount'] !== null)
                     · Rs {{ number_format($report['total_amount'], 2) }}@endif · {{ $report['paid_count'] }} Paid · {{ $report['unpaid_count'] }} Unpaid.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Employee</th>
                                <th scope="col" class="hidden md:table-cell px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Unused</th>
                                <th scope="col" class="hidden md:table-cell px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Carried</th>
                                <th scope="col" class="hidden md:table-cell px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Encashable (days)</th>
                                <th scope="col" class="hidden md:table-cell px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Rate / day (Rs)</th>
                                <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Amount (Rs)</th>
                                <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Status</th>
                                <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @forelse($report['rows'] as $row)
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-4 font-semibold text-slate-900">
                                    {{ $row['employee']->name }}
                                    <span class="block text-xs font-normal text-slate-600">ID {{ $row['employee']->employee_id }} &middot; {{ ucfirst($row['type']) }}</span>
                                
                                    <span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">{{ $row['unused'] }} unused &middot; {{ $row['carried'] }} carried &middot; {{ $row['encashable_days'] }} encashable &middot; Rs {{ $row['rate_per_day'] !== null ? number_format($row['rate_per_day'], 2) : '-' }} / day &middot; {{ ucfirst($row['status']) }}</span>
                                </td>
                                <td class="hidden md:table-cell px-4 py-4 text-right tabular-nums text-slate-600">{{ $row['unused'] }}</td>
                                <td class="hidden md:table-cell px-4 py-4 text-right tabular-nums text-slate-600">{{ $row['carried'] }}</td>
                                <td class="hidden md:table-cell px-4 py-4 text-right tabular-nums font-semibold text-slate-900">{{ $row['encashable_days'] }}</td>
                                <td class="hidden md:table-cell px-4 py-4 text-right tabular-nums {{ $row['rate_per_day'] !== null ? 'text-slate-600' : 'italic text-slate-500' }}">{{ $row['rate_per_day'] !== null ? number_format($row['rate_per_day'], 2) : '-' }}</td>
                                <td class="px-4 py-4 text-right tabular-nums {{ $row['amount'] !== null ? 'font-semibold text-slate-900' : 'italic text-slate-500' }}">{{ $row['amount'] !== null ? number_format($row['amount'], 2) : '-' }}</td>
                                <td class="hidden md:table-cell px-4 py-4">
                                    @if($row['status'] === 'paid')
                                    <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">Paid</span>
                                    @if($row['paid_at'])<span class="block text-xs font-normal text-slate-600">{{ $row['paid_at']->format('d M Y') }}
                                    @if($row['paid_by'])
                                     · {{ $row['paid_by']->name }}@endif</span>
                                    @endif
                                    @else
                                    <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Unpaid</span>
                                    @endif
                                </td>
                                <td class="px-4 py-4 text-right align-top">
                                    @can('manage-leave-encashment')
                                    @if($row['status'] === 'paid')
                                    <form method="POST" action="{{ route('year-end-encashment.mark-unpaid') }}" class="inline" data-confirm="Mark this encashment Unpaid? This reverses the payment marking.">
                                        @csrf
                                        <input type="hidden" name="employee_id" value="{{ $row['employee']->id }}">
                                        <input type="hidden" name="year" value="{{ $year }}">
                                        <input type="hidden" name="type" value="{{ $row['type'] }}">
                                        <x-secondary-button type="submit">Mark Unpaid</x-secondary-button>
                                    </form>
                                    @else
                                    <form method="POST" action="{{ route('year-end-encashment.mark-paid') }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="employee_id" value="{{ $row['employee']->id }}">
                                        <input type="hidden" name="year" value="{{ $year }}">
                                        <input type="hidden" name="type" value="{{ $row['type'] }}">
                                        <button type="submit" @if($row['amount'] === null) disabled title="Set the per-day rate in Year-End Settings first" 
                                        @endif class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 disabled:bg-slate-300">Mark Paid</button>
                                    </form>
                                    @if($row['amount'] === null)
                                    <span class="block text-xs text-slate-600">Set the per-day rate in Year-End Settings first</span>
                                    @endif
                                    @endif
                                    @endcan
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="8" class="px-4 py-12 text-center">
                                    <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" /></svg></span>
                                    <p class="mt-3 text-sm font-semibold text-slate-900">No encashable days for {{ $year }}</p>
                                    <p class="mt-1 text-sm text-slate-600">Nobody has unused days above the carry, or no balances exist for this year yet.</p>
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
            @endif

            <div>
                <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
