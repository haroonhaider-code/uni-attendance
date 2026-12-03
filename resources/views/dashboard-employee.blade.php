<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-sky-700">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
                <h2 class="mt-1 font-semibold text-2xl text-slate-900 leading-tight">
                    My Dashboard
                </h2>
                <p class="mt-1 text-sm text-slate-500">Aapki apni attendance, leaves aur balance — sirf aapka record.</p>
            </div>
            <a href="{{ route('leaves.create') }}" class="inline-flex items-center gap-2 rounded-xl bg-sky-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-700 hover:shadow focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Apply Leave</a>
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            {{-- Flash messages come from the global slot in layouts/app —
                 no per-page slot here (Panel Round 3: no duplicates). --}}

            @if($noLinkedEmployee)
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                    Aapka account abhi kisi employee record se linked nahi hai — aapki attendance yahan nahi dikhegi. Admin se apna account link karwayein.
                </div>
            @endif

            {{-- My Today --}}
            @if($myToday)
                <section class="rounded-2xl border border-sky-200 bg-gradient-to-r from-sky-50 via-white to-sky-50 px-6 py-5 shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h3 class="text-base font-semibold text-slate-900">My Today — {{ $myToday['employee']->name }}</h3>
                            <p class="mt-0.5 text-sm text-slate-600">
                                First in: <strong class="text-slate-900">{{ $myToday['first_in'] ? \Carbon\Carbon::parse($myToday['first_in'])->format('h:i A') : '—' }}</strong>
                                &nbsp;·&nbsp; Last out: <strong class="text-slate-900">{{ $myToday['last_out'] ? \Carbon\Carbon::parse($myToday['last_out'])->format('h:i A') : '—' }}</strong>
                            </p>
                        </div>
                        <span class="inline-flex items-center rounded-full px-3 py-1 text-xs font-semibold {{ $myToday['status'] === 'Late' ? 'bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-600/30' : ($myToday['status'] === 'Absent' ? 'bg-red-50 text-red-700 ring-1 ring-inset ring-red-600/30' : 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/30') }}">{{ $myToday['status'] }}</span>
                    </div>
                    @if($myMonth)
                        <p class="mt-2 text-sm text-slate-600">This month: <strong class="text-slate-900">{{ $myMonth['present_days'] }}</strong> present day(s), <strong class="text-slate-900">{{ $myMonth['late_days'] }}</strong> late day(s), <strong class="text-slate-900">{{ $myMonth['leave_days'] }}</strong> approved leave day(s).</p>
                    @endif
                </section>
            @endif

            {{-- Quick actions --}}
            <div class="flex flex-wrap items-center gap-3">
                <span class="text-sm font-semibold text-slate-700">Quick actions:</span>
                <a href="{{ route('leaves.create') }}" class="inline-flex items-center gap-1.5 rounded-lg bg-sky-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Apply Leave</a>
                <a href="{{ route('punches.index') }}" class="inline-flex items-center gap-1.5 rounded-lg bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">My Punches</a>
                <a href="{{ route('leaves.index') }}" class="inline-flex items-center gap-1.5 rounded-lg bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">My Leaves</a>
            </div>

            {{-- My Leave Balance --}}
            <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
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
                            <p class="mt-1 text-xs text-slate-500">Entitled {{ $b ? $b->entitled : 0 }} · Used {{ $b ? $b->used : 0 }}</p>
                        </div>
                    @endforeach
                </div>
            </section>

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                {{-- My Leaves --}}
                <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                        <h3 class="text-base font-semibold text-slate-900">My Leaves</h3>
                        <a href="{{ route('leaves.index') }}" class="shrink-0 text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">View all <span aria-hidden="true">&rarr;</span></a>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-sm">
                            <thead class="bg-slate-50">
                                <tr>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Type</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Dates</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                @forelse($myLeaves as $l)
                                    <tr class="transition hover:bg-sky-50/50">
                                        <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ ucfirst($l->type) }}</td>
                                        <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ \Carbon\Carbon::parse($l->from_date)->format('d M Y') }} &ndash; {{ \Carbon\Carbon::parse($l->to_date)->format('d M Y') }}</td>
                                        <td class="whitespace-nowrap px-6 py-4">@if($l->status === 'pending')<span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30"><span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>Pending</span>@elseif($l->status === 'approved')<span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30"><span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>Approved</span>@elseif($l->status === 'rejected')<span class="inline-flex items-center gap-1.5 rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-700 ring-1 ring-inset ring-red-600/30"><span class="h-1.5 w-1.5 rounded-full bg-red-500"></span>Rejected</span>@elseif($l->status === 'cancelled')<span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300"><span class="h-1.5 w-1.5 rounded-full bg-slate-400"></span>Cancelled</span>@else<span class="text-slate-600">{{ $l->status }}</span>@endif</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" class="px-6 py-12 text-center">
                                            <p class="text-sm font-semibold text-slate-900">No leaves yet</p>
                                            <p class="mt-1 text-sm text-slate-600">Apply karein — aapki requests yahan dikhengi.</p>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>

                {{-- My Recent Punches --}}
                <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                        <h3 class="text-base font-semibold text-slate-900">My Recent Punches</h3>
                        <a href="{{ route('punches.index') }}" class="shrink-0 text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">View all <span aria-hidden="true">&rarr;</span></a>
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
                                    <tr class="transition hover:bg-sky-50/50">
                                        <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $p->punch_time ? \Carbon\Carbon::parse($p->punch_time)->format('d M Y, h:i A') : '—' }}</td>
                                        <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ ucfirst($p->punch_type) }}</td>
                                        <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ ucfirst(str_replace('_', ' ', $p->source)) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" class="px-6 py-12 text-center">
                                            <p class="text-sm font-semibold text-slate-900">No punches yet</p>
                                            <p class="mt-1 text-sm text-slate-600">Machine se punch aate hi yahan dikhega.</p>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

        </div>
    </div>
</x-app-layout>
