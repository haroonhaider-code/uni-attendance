{{--
    dashboard-employee.blade.php — v7 PROFESSIONAL (Graphic Designer Expert, Senior team, 2026-12-03).
    Employee (non-admin) dashboard. Replaces v5 on GitHub.

    Job (greytHR ESS pattern): the employee's own attendance, leaves
    and balance — nothing else. No admin KPIs, no Live Wall, no other
    employees, no devices, no reports.

    ONE COLOUR SYSTEM (same as admin v6 — see dashboard.blade.php):
    white cards, border-slate-200, slate-900 / slate-700 / slate-600
    text (no slate-500 / slate-400 text anywhere), sky-700 primary button
    and links only, status colours only in badges, red ONLY for
    Rejected, #16498C eyebrow only, no #FF7A00 / #0B2A5B, no gradients,
    no animations, no indigo.

    v6 fixes over v5 (see DESIGN-NOTES.txt):
    - Mixed-language UI fixed: the "Machine se punch aate hi yahan
      dikhega." line is now English, like the rest of the UI.
    - Disabled Apply Leave was bg-sky-700/40 (washed-out, looks broken);
      it is now a plain slate disabled chip.
    - Apply Leave appeared 3 times (header + quick actions + empty
      state); the quick-actions copy is removed — header + contextual
      empty-state CTA remain.
    - My Today was one long sentence; it is now a proper card: status
      badge + First in / Last out / Shift cells + a 6-cell month grid
      (Present / Late / Leave / Absent / Early out / Missing out).
    - Leave-balance inner cards were bg-slate-50 (grey on grey); they
      are now white cards with a slate border, like every other card.
    - Header now matches the other dashboards: FAST eyebrow, live clock.
    - All variables/routes are the ones DashboardController::
      employeeDashboard() already passes — nothing new, nothing dropped.
--}}

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
                <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">My Dashboard</h2>
                <p class="mt-1 text-sm text-slate-600">{{ $today->format('l, d F Y') }} &middot; <span id="live-clock">{{ \Carbon\Carbon::now()->format('h:i:s A') }}</span> PKT &middot; Your own attendance, leaves and balance — only your record.</p>
            </div>
            @if($noLinkedEmployee)
                <span class="inline-flex items-center rounded-lg bg-slate-200 px-4 py-2 text-sm font-semibold text-slate-600 cursor-not-allowed" aria-disabled="true" title="Please ask an admin to link your account first">Apply Leave</span>
            @else
                <a href="{{ route('leaves.create') }}" class="inline-flex items-center rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Apply Leave</a>
            @endif
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            {{-- Round 3 (Market: data-freshness stamp) — when this page was rendered and the newest punch on file. --}}
            <p class="text-xs text-slate-600">Data as of {{ $dataAsOf ?? \Carbon\Carbon::now()->format('H:i') }} &middot; Latest punch {{ isset($latestPunchAt) && $latestPunchAt ? \Carbon\Carbon::parse($latestPunchAt)->format('h:i A') : '—' }}</p>

            @if($noLinkedEmployee)
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                    Your account is not linked to any employee record yet — your attendance will not appear here. Please ask an admin to link your account first.
                </div>
            @endif

            {{-- My Today --}}
            @if($myToday)
                <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                        <div>
                            <h3 class="text-base font-semibold text-slate-900">My Today — {{ $myToday['employee']->name }}</h3>
                            <p class="mt-0.5 text-sm text-slate-600">{{ $today->format('l, d F Y') }}</p>
                        </div>
                        @if($myToday['status'] === 'Late')
                            <span class="inline-flex items-center rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">{{ $myToday['status'] }}</span>
                        @elseif($myToday['status'] === 'Absent')
                            <span class="inline-flex items-center rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-300">{{ $myToday['status'] }}</span>
                        @elseif($myToday['status'] === 'On leave')
                            <span class="inline-flex items-center rounded-full bg-sky-50 px-3 py-1 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/30">{{ $myToday['status'] }}</span>
                        @elseif(in_array($myToday['status'], ['Weekend', 'Not yet'], true))
                            <span class="inline-flex items-center rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-300">{{ $myToday['status'] }}</span>
                        @else
                            <span class="inline-flex items-center rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">{{ $myToday['status'] }}</span>
                        @endif
                    </div>
                    <div class="grid grid-cols-1 gap-4 px-6 py-5 sm:grid-cols-3">
                        <div>
                            <p class="text-sm font-medium text-slate-600">First in</p>
                            <p class="mt-1 text-xl font-bold tracking-tight text-slate-900">{{ $myToday['first_in'] ? \Carbon\Carbon::parse($myToday['first_in'])->format('h:i A') : '—' }}</p>
                        </div>
                        <div>
                            <p class="text-sm font-medium text-slate-600">Last out</p>
                            <p class="mt-1 text-xl font-bold tracking-tight text-slate-900">{{ $myToday['last_out'] ? \Carbon\Carbon::parse($myToday['last_out'])->format('h:i A') : '—' }}</p>
                        </div>
                        <div>
                            <p class="text-sm font-medium text-slate-600">Shift</p>
                            <p class="mt-1 text-xl font-bold tracking-tight text-slate-900">@if($myToday['shift']){{ $myToday['shift']->name }}@else — @endif</p>
                            @if($myToday['shift'])
                                <p class="mt-1 text-xs text-slate-600">{{ \Carbon\Carbon::parse($myToday['shift']->start_time)->format('H:i') }}&ndash;{{ \Carbon\Carbon::parse($myToday['shift']->end_time)->format('H:i') }}</p>
                            @endif
                        </div>
                    </div>
                    {{-- Round 4 (Market: Effective vs Gross hours) — Gross
                         = last Out minus first In (full span on site);
                         Effective = paired In→Out time only, gaps between
                         an Out and a later In excluded. Gross is "—" with
                         a missing-Out note when no Out is recorded yet —
                         never a guessed number. --}}
                    <p class="border-t border-slate-100 px-6 py-3 text-sm text-slate-700">Gross today: <strong class="font-semibold text-slate-900">@if(($myToday['gross_hours'] ?? null) !== null){{ number_format($myToday['gross_hours'], 1) }} h @else — <span class="font-normal text-amber-700">(missing Out)</span>@endif</strong> &middot; Effective today: <strong class="font-semibold text-slate-900">{{ number_format($myToday['effective_hours'] ?? 0, 1) }} h</strong></p>
                    @if($myToday['early_out'])
                        <p class="border-t border-slate-100 px-6 py-3 text-sm text-amber-700">You left before the earliest exit time ({{ $myToday['shift']?->min_exit_time ? \Carbon\Carbon::parse($myToday['shift']->min_exit_time)->format('H:i') : '' }}) — this counts as an early out.</p>
                    @elseif($myToday['missing_out'])
                        <p class="border-t border-slate-100 px-6 py-3 text-sm text-slate-600">You are checked in — no check-out recorded yet today.</p>
                    @endif
                    @if($myMonth)
                        <div class="grid grid-cols-2 gap-4 border-t border-slate-100 px-6 py-5 sm:grid-cols-3 lg:grid-cols-7">
                            <div><p class="text-sm font-medium text-slate-600">Present</p><p class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ $myMonth['present_days'] }}</p><p class="mt-1 text-xs text-slate-600">days this month</p></div>
                            <div><p class="text-sm font-medium text-slate-600">Late</p><p class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ $myMonth['late_days'] }}</p><p class="mt-1 text-xs text-slate-600">days this month</p></div>
                            <div><p class="text-sm font-medium text-slate-600">On leave</p><p class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ $myMonth['leave_days'] }}</p><p class="mt-1 text-xs text-slate-600">approved day(s)</p></div>
                            <div><p class="text-sm font-medium text-slate-600">Absent</p><p class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ $myMonth['absent_days'] ?? 0 }}</p><p class="mt-1 text-xs text-slate-600">day(s) this month</p></div>
                            <div><p class="text-sm font-medium text-slate-600">Early out</p><p class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ $myMonth['early_out_days'] ?? 0 }}</p><p class="mt-1 text-xs text-slate-600">day(s) this month</p></div>
                            <div><p class="text-sm font-medium text-slate-600">Missing out</p><p class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ $myMonth['missing_out_days'] ?? 0 }}</p><p class="mt-1 text-xs text-slate-600">check-out(s) missing</p></div>
                            <div><p class="text-sm font-medium text-slate-600">OT hours</p><p class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ $myMonth['ot_hours'] ?? 0 }}</p><p class="mt-1 text-xs text-slate-600">hours after shift end</p></div>
                        </div>
                        @if(! empty($myMonth['days']))
                        <div class="border-t border-slate-100 px-6 py-5">
                            <h4 class="text-sm font-semibold text-slate-900">My Month — per day</h4>
                            <div class="mt-3 overflow-x-auto">
                                <table class="min-w-full divide-y divide-slate-100 text-sm">
                                    <thead class="bg-slate-50">
                                        <tr>
                                            <th scope="col" class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Date</th>
                                            <th scope="col" class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Status</th>
                                            <th scope="col" class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">First In</th>
                                            <th scope="col" class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Last Out</th>
                                            <th scope="col" class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Gross</th>
                                            <th scope="col" class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Effective</th>
                                            <th scope="col" class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">OT Hours</th>
                                            {{-- Round 3 (Market: per-row "Request correction"
                                                 link — the row's date is pre-filled in the
                                                 correction form, so a missing/wrong punch
                                                 is one click away instead of re-typing the date. --}}
                                            <th scope="col" class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Correction</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100 bg-white">
                                        @foreach($myMonth['days'] as $day)
                                            <tr class="hover:bg-slate-50">
                                                <td class="whitespace-nowrap px-4 py-2 text-slate-700">{{ \Carbon\Carbon::parse($day['date'])->format('d M Y (D)') }}</td>
                                                <td class="whitespace-nowrap px-4 py-2">@if($day['status'] === 'Present')<span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">Present</span>@elseif($day['status'] === 'Late')<span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Late</span>@elseif($day['status'] === 'On leave')<span class="inline-flex items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/30">On leave</span>@else<span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">{{ $day['status'] }}</span>@endif</td>
                                                <td class="whitespace-nowrap px-4 py-2 text-slate-600">{{ $day['first_in'] ?? '—' }}</td>
                                                <td class="whitespace-nowrap px-4 py-2 text-slate-600">{{ $day['last_out'] ?? '—' }}</td>
                                                {{-- Round 4 (Market: Effective vs Gross hours) —
                                                     Gross = last Out − first In; "—" + missing-Out
                                                     note when no Out was recorded, never a guess. --}}
                                                <td class="whitespace-nowrap px-4 py-2 text-slate-600">@if(($day['gross_hours'] ?? null) !== null){{ number_format($day['gross_hours'], 1) }} h @else — @if($day['missing_out'] ?? false)<span class="text-xs font-semibold text-amber-700">missing Out</span>@endif @endif</td>
                                                <td class="whitespace-nowrap px-4 py-2 text-slate-600">{{ number_format($day['effective_hours'] ?? 0, 1) }} h</td>
                                                <td class="whitespace-nowrap px-4 py-2 text-slate-600">{{ $day['ot_hours'] }}</td>
                                                <td class="whitespace-nowrap px-4 py-2">@if(! \Carbon\Carbon::parse($day['date'])->isFuture())<a href="{{ route('punch-corrections.create', ['date' => $day['date']]) }}" class="font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Request correction</a>@else — @endif</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        @endif
                    @endif
                </section>
            @endif

            {{-- Round 4 (Market: attendance calendar grid) — the current
                 month as a Mon–Sun grid, one cell per day, using the same
                 per-day statuses as the "My Month — per day" table above
                 (same controller data, no second derivation). Future days
                 are blank. Legend below the grid. --}}
            @if($myMonth && ! empty($myMonth['calendar']))
                <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-6 py-5">
                        <h3 class="text-base font-semibold text-slate-900">My Month — calendar</h3>
                        <p class="mt-0.5 text-sm text-slate-600">{{ $myMonth['month_label'] ?? $today->format('F Y') }} &middot; one cell per day, same statuses as the per-day table</p>
                    </div>
                    <div class="px-6 py-5">
                        <div class="grid grid-cols-7 gap-1 text-center">
                            @foreach(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $wd)
                                <div class="py-1 text-xs font-semibold uppercase tracking-wider text-slate-600">{{ $wd }}</div>
                            @endforeach
                        </div>
                        <div class="mt-1 grid grid-cols-7 gap-1">
                            @for($i = 1; $i < ($myMonth['calendar_first_weekday'] ?? 1); $i++)
                                <div aria-hidden="true"></div>
                            @endfor
                            @foreach($myMonth['calendar'] as $cday)
                                <div class="min-h-14 rounded-lg border px-1.5 py-1 @if($cday['status'] === 'Future') border-slate-100 bg-slate-50 @elseif($cday['status'] === 'Weekend' || $cday['status'] === 'Holiday') border-slate-100 bg-slate-50 @else border-slate-200 bg-white @endif">
                                    <span class="block text-xs font-bold @if($cday['status'] === 'Future' || $cday['status'] === 'Weekend' || $cday['status'] === 'Holiday') text-slate-600 @else text-slate-900 @endif">{{ \Carbon\Carbon::parse($cday['date'])->format('j') }}</span>
                                    {{-- Item 33: at 390px each cell has only ~29px of text
                                         room, so the full words ("Present", "On leave",
                                         ...) spilled into the next cell. Cells now show
                                         only the coloured dot + a short code (P / L / Lv /
                                         A / H / W / –); the legend below carries the
                                         full words. --}}
                                    @if($cday['status'] === 'Present')
                                        <span class="mt-1 flex items-center gap-1 text-[11px] font-semibold text-emerald-700"><span class="h-2 w-2 shrink-0 rounded-full bg-emerald-600"></span>P</span>
                                    @elseif($cday['status'] === 'Late')
                                        <span class="mt-1 flex items-center gap-1 text-[11px] font-semibold text-amber-700"><span class="h-2 w-2 shrink-0 rounded-full bg-amber-600"></span>L</span>
                                    @elseif($cday['status'] === 'On leave')
                                        <span class="mt-1 flex items-center gap-1 text-[11px] font-semibold text-sky-700"><span class="h-2 w-2 shrink-0 rounded-full bg-sky-600"></span>Lv</span>
                                    @elseif($cday['status'] === 'Absent')
                                        <span class="mt-1 flex items-center gap-1 text-[11px] font-semibold text-slate-700"><span class="h-2 w-2 shrink-0 rounded-full bg-slate-300"></span>A</span>
                                    @elseif($cday['status'] === 'Holiday')
                                        <span class="mt-1 block text-[11px] font-semibold text-slate-600">H</span>
                                    @elseif($cday['status'] === 'Weekend')
                                        <span class="mt-1 block text-[11px] font-semibold text-slate-600">W</span>
                                    @elseif($cday['status'] === 'Not yet')
                                        <span class="mt-1 block text-[11px] font-semibold text-slate-600">–</span>
                                    @elseif($cday['status'] === '—')
                                        {{-- Round 5 fix (Team 3 P1-5): the controller's
                                             fallback status for a past/today day with
                                             no data at all is literally '—' (Item 29 —
                                             never invent an absence). No branch matched
                                             it, so the cell rendered with no code at
                                             all. It shows the same '–' code; the legend
                                             below says what it means. --}}
                                        <span class="mt-1 block text-[11px] font-semibold text-slate-600">–</span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                        <p class="mt-4 text-xs text-slate-600"><span class="mr-3"><span class="mr-1 inline-block h-2 w-2 rounded-full bg-emerald-600"></span>P = Present</span><span class="mr-3"><span class="mr-1 inline-block h-2 w-2 rounded-full bg-amber-600"></span>L = Late</span><span class="mr-3"><span class="mr-1 inline-block h-2 w-2 rounded-full bg-sky-600"></span>Lv = On leave</span><span class="mr-3"><span class="mr-1 inline-block h-2 w-2 rounded-full bg-slate-300"></span>A = Absent</span><span class="mr-3">H = Holiday</span><span class="mr-3">W = Weekend</span><span>– = Not yet / no data. Future days are blank.</span></p>
                    </div>
                </section>
            @endif

            {{-- Quick actions (Apply Leave lives in the header — not repeated here). --}}
            <div class="flex flex-wrap items-center gap-3">
                <span class="text-sm font-semibold text-slate-700">Quick actions:</span>
                <a href="{{ route('punch-corrections.create') }}" class="inline-flex items-center rounded-lg bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Request Correction</a>
                <a href="{{ route('punches.index') }}" class="inline-flex items-center rounded-lg bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">My Punches</a>
                <a href="{{ route('leaves.index') }}" class="inline-flex items-center rounded-lg bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">My Leaves</a>
            </div>

            {{-- My Leave Balance --}}
            <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-5">
                    <h3 class="text-base font-semibold text-slate-900">My Leave Balance — {{ \Carbon\Carbon::now()->year }}</h3>
                    <p class="mt-0.5 text-sm text-slate-600">Remaining = entitled minus used (approved leaves).</p>
                </div>
                <div class="grid grid-cols-1 gap-4 px-6 py-5 sm:grid-cols-3">
                    @foreach(['casual' => 'Casual', 'earned' => 'Earned', 'sick' => 'Sick'] as $type => $label)
                        @php $b = $myBalances[$type] ?? null; @endphp
                        <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                            <p class="text-sm font-semibold text-slate-700">{{ $label }}</p>
                            <p class="mt-1 text-3xl font-bold tracking-tight text-slate-900">{{ $b ? $b->remaining() : 0 }} <span class="text-sm font-semibold text-slate-600">days left</span></p>
                            <p class="mt-1 text-xs text-slate-600">Entitled {{ $b ? $b->entitled : 0 }} &middot; Used {{ $b ? $b->used : 0 }}</p>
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
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Type</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Dates</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Status</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Decision</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                @forelse($myLeaves as $l)
                                    <tr class="hover:bg-slate-50">
                                        <td class="whitespace-nowrap px-6 py-4 text-slate-700">{{ ucfirst($l->type) }}@if($l->half_day) <span class="inline-flex items-center rounded-full bg-sky-50 px-2 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">Half Day{{ $l->half_period === 'first_half' ? ' — First half' : ($l->half_period === 'second_half' ? ' — Second half' : '') }}</span>@endif</td>
                                        <td class="whitespace-nowrap px-6 py-4 text-slate-700">{{ \Carbon\Carbon::parse($l->from_date)->format('d M Y') }} &ndash; {{ \Carbon\Carbon::parse($l->to_date)->format('d M Y') }}</td>
                                        <td class="whitespace-nowrap px-6 py-4">
                                            @if($l->status === 'pending')
                                                <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Pending</span>
                                            @elseif($l->status === 'approved')
                                                <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">Approved</span>
                                            @elseif($l->status === 'rejected')
                                                <span class="inline-flex items-center rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-700 ring-1 ring-inset ring-red-600/30">Rejected</span>
                                            @elseif($l->status === 'cancelled')
                                                <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">Cancelled</span>
                                            @else
                                                <span class="text-slate-700">{{ ucfirst($l->status) }}</span>
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 text-slate-700">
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
                                            <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600">
                                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" /></svg>
                                            </span>
                                            <p class="mt-3 text-sm font-semibold text-slate-900">No leaves yet</p>
                                            <p class="mt-1 text-sm text-slate-600">Apply for leave — your requests will appear here.</p>
                                            @if($noLinkedEmployee)
                                                <span class="mt-4 inline-flex items-center rounded-lg bg-slate-200 px-4 py-2 text-sm font-semibold text-slate-600 cursor-not-allowed" aria-disabled="true" title="Please ask an admin to link your account first">Apply Leave</span>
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
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Punch Time</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Type</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Source</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                @forelse($myPunches as $p)
                                    <tr class="hover:bg-slate-50">
                                        <td class="whitespace-nowrap px-6 py-4 text-slate-700">{{ $p->punch_time ? \Carbon\Carbon::parse($p->punch_time)->format('d M Y, h:i A') : '—' }}</td>
                                        <td class="whitespace-nowrap px-6 py-4">
                                            @if($p->punch_type === 'in')
                                                <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">In</span>
                                            @else
                                                <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Out</span>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap px-6 py-4 text-slate-700">{{ $p->source === 'biometric' ? 'Biometric' : ($p->source === 'mobile' ? (! empty($p->note) ? 'HR correction' : 'Mobile') : ($p->source === 'csv_import' ? 'CSV Import' : ($p->source === 'manual' ? 'Manual (HR)' : 'Correction'))) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" class="px-6 py-12 text-center">
                                            <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600">
                                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                            </span>
                                            <p class="mt-3 text-sm font-semibold text-slate-900">No punches yet</p>
                                            <p class="mt-1 text-sm text-slate-600">Punches from the biometric device will appear here once recorded.</p>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            <p class="pb-1 text-center text-xs text-slate-600">Fingerprint template stays on the device — the server stores ID + time only.</p>

        </div>
    </div>

    <script>
        // Plain live clock in the header (text only — no animation, no data change).
        (function () {
            var el = document.getElementById('live-clock');
            if (!el) return;
            function tick() {
                var d = new Date();
                var h = d.getHours(), m = d.getMinutes(), s = d.getSeconds();
                var ap = h >= 12 ? 'PM' : 'AM'; h = h % 12 || 12;
                el.textContent = (h < 10 ? '0' + h : h) + ':' + (m < 10 ? '0' + m : m) + ':' + (s < 10 ? '0' + s : s) + ' ' + ap;
            }
            tick(); setInterval(tick, 1000);
        })();
    </script>

</x-app-layout>
