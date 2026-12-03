{{--
    dashboard-employee.blade.php — v5 PROFESSIONAL (Senior team, 2026-12-03).
    Employee (non-admin) dashboard. Replaces the Round 2 version.

    Job (greytHR ESS pattern): the employee's own attendance, leaves
    and balance — nothing else. No admin KPIs, no Live Wall, no other
    employees, no devices, no reports.

    v5 changes (professional, market standard):
    - My Leaves status is a proper badge now (Panel Round 2, P5 #4 —
      it was plain ucfirst text).
    - Designed empty states with an icon circle (DESIGN-STANDARDS §5)
      instead of a bare line.
    - My Today shows the shift name/times and flags early-out and
      "in, no out yet" (controller supplies early_out / missing_out).
    - Flat cards, one sky-700 primary button (Apply Leave), sky-700
      text links, no gradients, no animations, no slate-400 text.
    - Flash messages come from the global slot in layouts/app.blade.php.
--}}
<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-sky-700">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
                <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">My Dashboard</h2>
                <p class="mt-1 text-sm text-slate-500">{{ $today->format('l, d F Y') }} &middot; Your own attendance, leaves and balance — only your record.</p>
            </div>
            @if($noLinkedEmployee)
                <span class="inline-flex items-center rounded-lg bg-sky-700/40 px-4 py-2 text-sm font-semibold text-white shadow-sm cursor-not-allowed" title="Please ask an admin to link your account first">Apply Leave</span>
            @else
                <a href="{{ route('leaves.create') }}" class="inline-flex items-center rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Apply Leave</a>
            @endif
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            @if($noLinkedEmployee)
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                    Your account is not linked to any employee record yet — your attendance will not appear here. Please ask an admin to link your account first.
                </div>
            @endif

            {{-- My Today --}}
            @if($myToday)
                <section class="rounded-xl border border-slate-200 bg-white px-6 py-5 shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h3 class="text-base font-semibold text-slate-900">My Today — {{ $myToday['employee']->name }}</h3>
                            <p class="mt-0.5 text-sm text-slate-600">
                                First in: <strong class="text-slate-900">{{ $myToday['first_in'] ? \Carbon\Carbon::parse($myToday['first_in'])->format('h:i A') : '—' }}</strong>
                                &nbsp;·&nbsp; Last out: <strong class="text-slate-900">{{ $myToday['last_out'] ? \Carbon\Carbon::parse($myToday['last_out'])->format('h:i A') : '—' }}</strong>
                                @if($myToday['shift']) &nbsp;·&nbsp; {{ $myToday['shift']->name }} ({{ \Carbon\Carbon::parse($myToday['shift']->start_time)->format('H:i') }}&ndash;{{ \Carbon\Carbon::parse($myToday['shift']->end_time)->format('H:i') }})@endif
                            </p>
                            @if($myToday['early_out'])
                                <p class="mt-1 text-sm text-amber-700">You left before the earliest exit time ({{ $myToday['shift']?->min_exit_time ? \Carbon\Carbon::parse($myToday['shift']->min_exit_time)->format('H:i') : '' }}) — this counts as an early out.</p>
                            @elseif($myToday['missing_out'])
                                <p class="mt-1 text-sm text-slate-500">You are checked in — no check-out recorded yet today.</p>
                            @endif
                        </div>
                        @if($myToday['status'] === 'Late')
                            <span class="inline-flex items-center rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">{{ $myToday['status'] }}</span>
                        @elseif($myToday['status'] === 'Absent')
                            <span class="inline-flex items-center rounded-full bg-red-50 px-3 py-1 text-xs font-semibold text-red-700 ring-1 ring-inset ring-red-600/30">{{ $myToday['status'] }}</span>
                        @elseif($myToday['status'] === 'On leave')
                            <span class="inline-flex items-center rounded-full bg-sky-50 px-3 py-1 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/30">{{ $myToday['status'] }}</span>
                        @elseif(in_array($myToday['status'], ['Weekend', 'Not yet'], true))
                            <span class="inline-flex items-center rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">{{ $myToday['status'] }}</span>
                        @else
                            <span class="inline-flex items-center rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">{{ $myToday['status'] }}</span>
                        @endif
                    </div>
                    @if($myMonth)
                        <p class="mt-3 border-t border-slate-100 pt-3 text-sm text-slate-600">This month: <strong class="text-slate-900">{{ $myMonth['present_days'] }}</strong> present day(s), <strong class="text-slate-900">{{ $myMonth['late_days'] }}</strong> late day(s), <strong class="text-slate-900">{{ $myMonth['leave_days'] }}</strong> approved leave day(s), <strong class="text-slate-900">{{ $myMonth['absent_days'] ?? 0 }}</strong> absent day(s), <strong class="text-slate-900">{{ $myMonth['early_out_days'] ?? 0 }}</strong> early out(s), <strong class="text-slate-900">{{ $myMonth['missing_out_days'] ?? 0 }}</strong> missing check-out(s).</p>
                    @endif
                </section>
            @endif

            {{-- Quick actions --}}
            <div class="flex flex-wrap items-center gap-3">
                <span class="text-sm font-semibold text-slate-700">Quick actions:</span>
                @if($noLinkedEmployee)
                    <span class="inline-flex items-center rounded-lg bg-sky-700/40 px-3.5 py-2 text-sm font-semibold text-white shadow-sm cursor-not-allowed" title="Please ask an admin to link your account first">Apply Leave</span>
                @else
                    <a href="{{ route('leaves.create') }}" class="inline-flex items-center rounded-lg bg-sky-700 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Apply Leave</a>
                @endif
                <a href="{{ route('punch-corrections.create') }}" class="inline-flex items-center rounded-lg bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Request Correction</a>
                <a href="{{ route('punches.index') }}" class="inline-flex items-center rounded-lg bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">My Punches</a>
                <a href="{{ route('leaves.index') }}" class="inline-flex items-center rounded-lg bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">My Leaves</a>
            </div>

            {{-- My Leave Balance --}}
            <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-5">
                    <h3 class="text-base font-semibold text-slate-900">My Leave Balance — {{ \Carbon\Carbon::now()->year }}</h3>
                    <p class="mt-0.5 text-sm text-slate-500">Remaining = entitled minus used (approved leaves).</p>
                </div>
                <div class="grid grid-cols-1 gap-4 px-6 py-5 sm:grid-cols-3">
                    @foreach(['casual' => 'Casual', 'earned' => 'Earned', 'sick' => 'Sick'] as $type => $label)
                        @php $b = $myBalances[$type] ?? null; @endphp
                        <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-4">
                            <p class="text-sm font-semibold text-slate-700">{{ $label }}</p>
                            <p class="mt-1 text-3xl font-bold tracking-tight text-slate-900">{{ $b ? $b->remaining() : 0 }} <span class="text-sm font-semibold text-slate-500">days left</span></p>
                            <p class="mt-1 text-xs text-slate-500">Entitled {{ $b ? $b->entitled : 0 }} &middot; Used {{ $b ? $b->used : 0 }}</p>
                        </div>
                    @endforeach
                </div>
            </section>

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                {{-- My Leaves (status badges — Panel Round 2, P5 #4 fix) --}}
                <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                        <h3 class="text-base font-semibold text-slate-900">My Leaves</h3>
                        <a href="{{ route('leaves.index') }}" class="shrink-0 text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">View all &rarr;</a>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-sm">
                            <thead class="bg-slate-50">
                                <tr>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Type</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Dates</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Status</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Decision</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                @forelse($myLeaves as $l)
                                    <tr class="hover:bg-slate-50">
                                        <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ ucfirst($l->type) }}@if($l->half_day) <span class="inline-flex items-center rounded-full bg-sky-50 px-2 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">Half Day</span>@endif</td>
                                        <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ \Carbon\Carbon::parse($l->from_date)->format('d M Y') }} &ndash; {{ \Carbon\Carbon::parse($l->to_date)->format('d M Y') }}</td>
                                        <td class="whitespace-nowrap px-6 py-4">
                                            @if($l->status === 'pending')
                                                <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Pending</span>
                                            @elseif($l->status === 'approved')
                                                <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">Approved</span>
                                            @elseif($l->status === 'rejected')
                                                <span class="inline-flex items-center rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-700 ring-1 ring-inset ring-red-600/30">Rejected</span>
                                            @elseif($l->status === 'cancelled')
                                                <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">Cancelled</span>
                                            @else
                                                <span class="text-slate-600">{{ ucfirst($l->status) }}</span>
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 text-slate-600">
                                            @if($l->decision_note)
                                                {{ $l->decision_note }}@if($l->decidedBy)<br><span class="text-xs text-slate-600">by {{ $l->decidedBy->name }}</span>@endif
                                            @elseif($l->decidedBy)
                                                {{ $l->decidedBy->name }}
                                            @else
                                                —
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="px-6 py-12 text-center">
                                            <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-500">
                                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" /></svg>
                                            </span>
                                            <p class="mt-3 text-sm font-semibold text-slate-900">No leaves yet</p>
                                            <p class="mt-1 text-sm text-slate-500">Apply for leave — your requests will appear here.</p>
                                            @if($noLinkedEmployee)
                                                <span class="mt-4 inline-flex items-center rounded-lg bg-sky-700/40 px-4 py-2 text-sm font-semibold text-white shadow-sm cursor-not-allowed" title="Please ask an admin to link your account first">Apply Leave</span>
                                                <p class="mt-2 text-sm text-amber-700">Your account is not linked to any employee record yet — please ask an admin to link your account first.</p>
                                            @else
                                                <a href="{{ route('leaves.create') }}" class="mt-4 inline-flex items-center rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Apply Leave</a>
                                            @endif
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>

                {{-- My Recent Punches --}}
                <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                        <h3 class="text-base font-semibold text-slate-900">My Recent Punches</h3>
                        <a href="{{ route('punches.index') }}" class="shrink-0 text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">View all &rarr;</a>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-sm">
                            <thead class="bg-slate-50">
                                <tr>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Punch Time</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Type</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Source</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                @forelse($myPunches as $p)
                                    <tr class="hover:bg-slate-50">
                                        <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $p->punch_time ? \Carbon\Carbon::parse($p->punch_time)->format('d M Y, h:i A') : '—' }}</td>
                                        <td class="whitespace-nowrap px-6 py-4">
                                            @if($p->punch_type === 'in')
                                                <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">In</span>
                                            @else
                                                <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Out</span>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $p->source === 'biometric' ? 'Biometric' : ($p->source === 'mobile' ? (! empty($p->note) ? 'HR correction' : 'Mobile') : 'CSV Import') }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" class="px-6 py-12 text-center">
                                            <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-500">
                                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                            </span>
                                            <p class="mt-3 text-sm font-semibold text-slate-900">No punches yet</p>
                                            <p class="mt-1 text-sm text-slate-500">Machine se punch aate hi yahan dikhega.</p>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            <p class="pb-1 text-center text-xs text-slate-500">Fingerprint template stays on the device — the server stores ID + time only.</p>

        </div>
    </div>
</x-app-layout>
