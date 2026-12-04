{{--
    leave-encashment/index.blade.php — Year-End Leave Encashment report (Haroon, 2026-12-04).
    OPTIONAL, OFF by default. The report is calculated live from leave balances
    + the year's setting — it is never stored and never pays anything.
    Admin/HR see everyone; Department Head sees their department read-only;
    a plain employee / IT login sees only their own row, read-only.
    When encashment is OFF, no amounts are shown at all — only the default rule.
--}}
<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-2xl text-slate-900 leading-tight">
            Year-End Leave Encashment — {{ $year }}
        </h2>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            <form method="GET" action="{{ route('year-end-encashment.index') }}" class="flex flex-wrap items-center gap-2">
                <label for="year" class="text-sm font-medium text-slate-700">Closing year</label>
                <input id="year" type="number" name="year" value="{{ $year }}" min="2020" max="2100" class="w-28 rounded-lg border-slate-300 text-sm shadow-sm focus:border-sky-500 focus:ring-sky-500">
                <button type="submit" class="inline-flex items-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Show</button>
                @can('manage-leave-encashment')
                <a href="{{ route('year-end-encashment.settings', ['year' => $year]) }}" class="inline-flex items-center rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Year-End Settings</a>
                @endcan
                @if($scopeNote)
                <p class="text-sm text-slate-600">{{ $scopeNote }}</p>
                @endif
            </form>

            @if(!$report['enabled'])
            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="px-6 py-5">
                    <h3 class="text-base font-semibold text-slate-900">Encashment is OFF for {{ $year }} (default)</h3>
                    <p class="mt-1 text-sm text-slate-600">Default year-end rule applies and nothing changes: unused casual and sick days lapse at year end, unused earned days carry forward up to 5 days, and no leave is ever paid out. An Admin or HR can turn encashment ON for this year in Year-End Settings — it only enables a report; payment is still marked by hand, never automatically.</p>
                </div>
            </section>
            @else
            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-5">
                    <h3 class="text-base font-semibold text-slate-900">Encashment report — {{ $year }} (ON)</h3>
                    <p class="mt-0.5 text-sm text-slate-600">Encashable days are the unused days ABOVE the carry (earned: above 5 carried days; casual/sick: above 0, they lapse), capped at {{ $report['max_encashable_days'] }} day(s) per employee. Encashable types: {{ implode(', ', $report['encashable_types']) }}. @if($report['rate_per_day'] === null)<span class="font-semibold text-amber-700">No per-day rate is set yet — amounts cannot be shown and nothing can be marked Paid until Admin/HR sets the rate.</span>@else Rate: Rs {{ number_format($report['rate_per_day'], 2) }} per day (entered by HR/Admin, never guessed from salary).@endif The earned carry is still granted in full — encashment never reduces it. This report pays nobody; Admin/HR mark payment by hand, one employee at a time.</p>
                    <p class="mt-1 text-sm text-slate-600">Total: {{ $report['total_days'] }} encashable day(s)@if($report['total_amount'] !== null) · Rs {{ number_format($report['total_amount'], 2) }}@endif · {{ $report['paid_count'] }} Paid · {{ $report['unpaid_count'] }} Unpaid.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Employee</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Type</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Unused</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Carried</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Encashable (days)</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Rate / day (Rs)</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Amount (Rs)</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Status</th>
                                <th scope="col" class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @forelse($report['rows'] as $row)
                            <tr class="hover:bg-slate-50">
                                <td class="whitespace-nowrap px-6 py-4 font-semibold text-slate-900">
                                    {{ $row['employee']->name }}
                                    <span class="block text-xs font-normal text-slate-600">ID {{ $row['employee']->employee_id }}</span>
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ ucfirst($row['type']) }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $row['unused'] }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $row['carried'] }}</td>
                                <td class="whitespace-nowrap px-6 py-4 font-semibold text-slate-900">{{ $row['encashable_days'] }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $row['rate_per_day'] !== null ? number_format($row['rate_per_day'], 2) : '— not set' }}</td>
                                <td class="whitespace-nowrap px-6 py-4 font-semibold text-slate-900">{{ $row['amount'] !== null ? number_format($row['amount'], 2) : '—' }}</td>
                                <td class="whitespace-nowrap px-6 py-4">
                                    @if($row['status'] === 'paid')
                                    <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">Paid</span>
                                    @if($row['paid_at'])<span class="block text-xs font-normal text-slate-600">{{ $row['paid_at']->format('d M Y') }}@if($row['paid_by']) · {{ $row['paid_by']->name }}@endif</span>@endif
                                    @else
                                    <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Unpaid</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-right">
                                    @can('manage-leave-encashment')
                                    @if($row['status'] === 'paid')
                                    <form method="POST" action="{{ route('year-end-encashment.mark-unpaid') }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="employee_id" value="{{ $row['employee']->id }}">
                                        <input type="hidden" name="year" value="{{ $year }}">
                                        <input type="hidden" name="type" value="{{ $row['type'] }}">
                                        <button type="submit" class="inline-flex items-center rounded-lg bg-white px-3 py-1.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Mark Unpaid</button>
                                    </form>
                                    @else
                                    <form method="POST" action="{{ route('year-end-encashment.mark-paid') }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="employee_id" value="{{ $row['employee']->id }}">
                                        <input type="hidden" name="year" value="{{ $year }}">
                                        <input type="hidden" name="type" value="{{ $row['type'] }}">
                                        <button type="submit" @if($row['amount'] === null) disabled title="Set the per-day rate in Year-End Settings first" @endif class="inline-flex items-center rounded-lg bg-sky-700 px-3 py-1.5 text-sm font-semibold text-white shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 disabled:cursor-not-allowed disabled:bg-slate-300">Mark Paid</button>
                                    </form>
                                    @endif
                                    @endcan
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="9" class="px-6 py-12 text-center">
                                    <p class="text-sm font-semibold text-slate-900">No encashable days for {{ $year }}</p>
                                    <p class="mt-1 text-sm text-slate-600">Nobody has unused days above the carry for the encashable types — or no balances exist for this year yet.</p>
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
            @endif

            <div>
                <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
