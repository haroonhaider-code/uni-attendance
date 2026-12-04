{{--
    dashboard-employee.blade.php — v9 USER DASHBOARD (Graphic Designer Expert, Senior team, 2026-12-04).
    Haroon (voice call 2026-12-04): "user dashboard view ki look hi maza nahi aaya — look change karo,
    thoda maza ki ho. Samne front pe uski My Record show ho — ek side pe uski tasveer ho, upar boxes
    mein joining date waghera, jaisi image share ki thi us type ka ho. Graphic team apni research
    achi kare — front-end aisa ho ke pehli nazar mein lage koi PROFESSIONAL dashboard hai."

    RESEARCH (done first, 2026-12-04):
    - Zoho People "My Space" / ESS: one personal hub — profile identity block first,
      leave balance + attendance as glanceable widgets, one accent colour, calm white
      cards, no decoration. What reads "professional" at first glance: a single strong
      brand band on top, one identity card, big readable numbers, generous white space.
    - BambooHR ESS: employee home = photo + name + job title header, then at-a-glance
      tiles (time off, hours), then tables. Hierarchy: WHO (identity) → TODAY (status)
      → BALANCES (numbers) → HISTORY (tables). Never more than one colour system.
    - BioTime employee view: today first-in/last-out as big numbers, month totals as
      plain stat tiles, calendar as a quiet grid. No gradients, no coloured sidebars.
    - greytHR / Keka ESS: profile card with photo left + field boxes right; leave
      balances as paired cards with a small progress bar (used vs entitled).

    v9 changes (view only — NO controller change, same variables, same routes):
    1. Hero: deep FAST blue (#16498C) band — greeting, date, live clock chip,
       status, white Apply Leave button. One brand moment, then calm white cards.
    2. Information card front & centre ("My Record"): photo panel on one side
       (photo + name + designation + department + status), 12 fields as small
       labelled BOXES (bg-slate-50) in a 3-column grid — joining date etc. on top.
    3. My Today stat tiles: First in / Last out / Shift as boxed tiles.
    4. Leave Balance: one card per type — big Remaining number + progress bar
       (remaining / entitled) + "of X entitled · Y approved".
    5. Everything else (calendar, month table, Weekly Report, leaves, punches,
       scripts, ids) UNCHANGED — same $myToday / $myMonth / $myBalances data.
    READ-ONLY: no edit buttons anywhere (profile data changed by Manager / HR /
    IT / Admin only). ALMS image is reference only, NOT copied. One colour
    system: white cards, slate text, sky-700 links/buttons, #16498C hero only,
    red ONLY for Rejected, no #FF7A00 / #0B2A5B, no gradients (hero is flat).
--}}

<x-app-layout>
    <x-slot name="header">
        @php
            $hour = (int) $today->format('H');
            $greet = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
            $firstName = $myEmployee ? strtok(trim($myEmployee->name), ' ') : strtok(trim(auth()->user()->name ?? 'there'), ' ');
        @endphp
        {{-- v9 hero: one flat FAST-blue brand band — greeting, date, live clock
             chip, Apply Leave as a white button. First-glance "professional". --}}
        <div class="rounded-xl bg-[#16498C] px-6 py-5 shadow-sm sm:px-8">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-widest text-sky-200">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
                    <h2 class="mt-1 text-2xl font-semibold leading-tight text-white">{{ $greet }}, {{ $firstName }}!</h2>
                    <p class="mt-1 text-sm text-sky-100">{{ $today->format('l, d F Y') }} &middot; <span id="live-clock" class="inline-flex items-center rounded-md bg-white/15 px-2 py-0.5 font-semibold text-white">{{ \Carbon\Carbon::now()->format('h:i:s A') }}</span> PKT &middot; Your own attendance, leaves and balance — only your record.</p>
                </div>
                @if($noLinkedEmployee ?? false)
                    <span class="inline-flex items-center rounded-lg bg-white/20 px-4 py-2 text-sm font-semibold text-white cursor-not-allowed" aria-disabled="true" title="Please ask an admin to link your account first">Apply Leave</span>
                @else
                    <a href="{{ route('leaves.create') }}" class="inline-flex items-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-[#16498C] shadow-sm transition hover:bg-sky-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">Apply Leave</a>
                @endif
            </div>
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            {{-- Round 3 (Market: data-freshness stamp) — when this page was rendered and the newest punch on file. --}}
            <p class="text-xs text-slate-600">Data as of {{ $dataAsOf ?? \Carbon\Carbon::now()->format('H:i') }} &middot; Latest punch {{ isset($latestPunchAt) && $latestPunchAt ? \Carbon\Carbon::parse($latestPunchAt)->format('h:i A') : '—' }}</p>

            @if($noLinkedEmployee ?? false)
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                    Your account is not linked to any employee record yet — your attendance will not appear here. Please ask an admin to link your account first.
                </div>
            @endif

            {{-- v9: My Record / Information card — front & centre (ALMS-style,
                 FAST premium). Left: photo panel (photo + name + designation +
                 department + status). Right: the 12 fields as small labelled
                 BOXES in a 3-column grid. Read-only — no edit buttons. --}}
            @if($myEmployee)
                <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-6 py-4">
                        <div class="flex items-center gap-3">
                            <h3 class="text-base font-semibold text-slate-900">My Record</h3>
                            <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-300">Read-only</span>
                        </div>
                        <a href="{{ route('my-record') }}" class="shrink-0 text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">View full record &rarr;</a>
                    </div>
                    <div class="flex flex-col gap-6 px-6 py-5 lg:flex-row">
                        <div class="shrink-0 rounded-xl bg-slate-50 px-5 py-5 text-center ring-1 ring-inset ring-slate-200 lg:w-56">
                            <x-profile-photo :photo="$myEmployee->photoUrl()" :name="$myEmployee->name" size="h-28 w-28" />
                            <p class="mt-3 text-base font-semibold leading-tight text-slate-900">{{ $myEmployee->name }}</p>
                            <p class="mt-0.5 text-sm text-slate-600">{{ $myEmployee->designation ?? '—' }}</p>
                            <p class="mt-0.5 text-sm text-slate-600">{{ $myEmployee->department?->name ?? '—' }}</p>
                            <p class="mt-2">@if($myEmployee->is_active)<span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">Active</span>@else<span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-300">Inactive</span>@endif</p>
                        </div>
                        <dl class="grid flex-1 grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                            <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Employee ID</dt><dd class="mt-0.5 text-sm font-semibold text-slate-900">{{ $myEmployee->employee_id }}</dd></div>
                            <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Name</dt><dd class="mt-0.5 text-sm font-semibold text-slate-900">{{ $myEmployee->name }}</dd></div>
                            <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Designation</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $myEmployee->designation ?? '—' }}</dd></div>
                            <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Specialization</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $myEmployee->specialization ?? '—' }}</dd></div>
                            <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Date of Birth</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $myEmployee->date_of_birth ? \Carbon\Carbon::parse($myEmployee->date_of_birth)->format('d M Y') : '—' }}</dd></div>
                            <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Date of Joining</dt><dd class="mt-0.5 text-sm font-semibold text-slate-900">{{ $myEmployee->joining_date ? \Carbon\Carbon::parse($myEmployee->joining_date)->format('d M Y') : '—' }}</dd></div>
                            <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Campus</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $myEmployee->campus }}</dd></div>
                            <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Department</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $myEmployee->department?->name ?? '—' }}</dd></div>
                            <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Category</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $myEmployee->category ?? '—' }}</dd></div>
                            <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Email</dt><dd class="mt-0.5 break-all text-sm text-slate-900">{{ $myEmployee->email ?? '—' }}</dd></div>
                            <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Shift</dt><dd class="mt-0.5 text-sm text-slate-900">{{ ($myToday['shift'] ?? null)?->name ?? $myEmployee->shift?->name ?? '—' }}</dd></div>
                            <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Status</dt><dd class="mt-0.5 text-sm font-semibold text-slate-900">{{ $myEmployee->is_active ? 'Active' : 'Inactive' }}</dd></div>
                        </dl>
                    </div>
                    <p class="border-t border-slate-100 px-6 py-3 text-xs text-slate-600">Read-only — if any detail is wrong, ask an admin or HR to change it.</p>
                </section>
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
                    <div class="grid grid-cols-1 gap-3 px-6 py-5 sm:grid-cols-3">
                        <div class="rounded-lg bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200">
                            <p class="text-xs font-semibold uppercase tracking-wider text-slate-600">First in</p>
                            <p class="mt-1 text-xl font-bold tracking-tight text-slate-900">{{ $myToday['first_in'] ? \Carbon\Carbon::parse($myToday['first_in'])->format('h:i A') : '—' }}</p>
                        </div>
                        <div class="rounded-lg bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200">
                            <p class="text-xs font-semibold uppercase tracking-wider text-slate-600">Last out</p>
                            <p class="mt-1 text-xl font-bold tracking-tight text-slate-900">{{ $myToday['last_out'] ? \Carbon\Carbon::parse($myToday['last_out'])->format('h:i A') : '—' }}@if($myToday['last_out_auto'] ?? false) <span class="text-xs font-semibold text-sky-700">Auto check-out</span>@endif</p>
                            @if($myToday['last_out_auto'] ?? false)<p class="mt-1 text-xs text-slate-600">System checked out at shift end — not a biometric punch.</p>@endif
                        </div>
                        <div class="rounded-lg bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200">
                            <p class="text-xs font-semibold uppercase tracking-wider text-slate-600">Shift</p>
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
                                                <td class="whitespace-nowrap px-4 py-2 text-slate-600">{{ $day['last_out'] ?? '—' }}@if($day['auto_checkout'] ?? false) <span class="inline-flex items-center rounded-full bg-sky-50 px-2 py-0.5 text-[11px] font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/30">Auto check-out</span>@endif</td>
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
                <a href="{{ route('shift-changes.create') }}" class="inline-flex items-center rounded-lg bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Request Shift Change</a>
                <a href="{{ route('punches.index') }}" class="inline-flex items-center rounded-lg bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">My Punches</a>
                <a href="{{ route('leaves.index') }}" class="inline-flex items-center rounded-lg bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">My Leaves</a>
            </div>

            {{-- My Leave Balance — v9 ALMS-style: Remaining + Approved per type.
                 Master Report 7 (Team 3 P1-7): gated on $myEmployee — an
                 unlinked login used to see 0/0/0 for every type, which
                 reads as "no leave left" instead of "no record linked". --}}
            @if($myEmployee)
            <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-5">
                    <h3 class="text-base font-semibold text-slate-900">Leave Balance — {{ \Carbon\Carbon::now()->year }}</h3>
                    <p class="mt-0.5 text-sm text-slate-600">Remaining = entitled minus used (approved leaves).</p>
                </div>
                <div class="grid grid-cols-1 gap-4 px-6 py-5 sm:grid-cols-3">
                    @foreach(['casual' => 'Casual', 'earned' => 'Earned', 'sick' => 'Sick'] as $type => $label)
                        @php
                            $b = $myBalances[$type] ?? null;
                            $entitled = $b ? (float) $b->entitled : 0;
                            $approved = $b ? (float) $b->used : 0;
                            $remaining = $b ? (float) $b->remaining() : $entitled;
                            $fmt = fn ($v) => rtrim(rtrim(number_format($v, 1), '0'), '.');
                            $pct = $entitled > 0 ? (int) round($remaining / $entitled * 100) : 0;
                        @endphp
                        <div class="rounded-xl bg-slate-50 px-4 py-4 ring-1 ring-inset ring-slate-200">
                            <div class="flex items-baseline justify-between gap-2">
                                <p class="text-xs font-semibold uppercase tracking-wider text-slate-600">{{ $label }} Leaves</p>
                                <p class="text-xs font-semibold text-sky-700">{{ $fmt($approved) }} approved</p>
                            </div>
                            <p class="mt-1 text-3xl font-bold tracking-tight text-slate-900">{{ $fmt($remaining) }} <span class="text-base font-semibold text-slate-600">left</span></p>
                            <div class="mt-3 h-2 overflow-hidden rounded-full bg-slate-200" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="Remaining {{ $label }} leaves"><div class="h-full rounded-full bg-sky-600" style="width: {{ $pct }}%"></div></div>
                            {{-- Master Report 8 P2: the bar had no
                                 percentage text — the number is shown
                                 next to the entitled total. --}}
                            <p class="mt-2 text-xs text-slate-600">of {{ $fmt($entitled) }} entitled this year &middot; {{ $pct }}% remaining</p>
                        </div>
                    @endforeach
                </div>
            </section>
            @endif

            {{-- v9: Last check-out note (ALMS) + Weekly Report (ALMS-style).
                 Weekly Report derives from the SAME $myMonth['days'] rows as
                 the per-day table — grouped by ISO week (Monday start).
                 Current week shown first; Previous / Next step through the
                 weeks of THIS month; search filters the visible week's rows.
                 Older weeks live on My Record — linked below the table. --}}
            <div class="rounded-xl border border-sky-200 bg-sky-50 px-6 py-4 text-sm text-sky-900">
                <strong>Note:</strong> Last check-out of the day will be considered as today's check-out.
            </div>

            @if($myMonth && ! empty($myMonth['days']))
                @php
                    $weeks = collect($myMonth['days'])->groupBy(fn ($d) => \Carbon\Carbon::parse($d['date'])->startOfWeek(\Carbon\Carbon::MONDAY)->toDateString());
                    $weekKeys = $weeks->keys()->sort()->values()->all();
                    $currentWeekKey = \Carbon\Carbon::parse($today)->startOfWeek(\Carbon\Carbon::MONDAY)->toDateString();
                    $weekIndex = array_search($currentWeekKey, $weekKeys);
                    if ($weekIndex === false) { $weekIndex = count($weekKeys) - 1; }
                @endphp
                <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                        <div>
                            <h3 class="text-base font-semibold text-slate-900">Weekly Report <span id="weekly-total"></span></h3>
                            <p class="mt-0.5 text-sm text-slate-600"><span id="weekly-label">Monday to Sunday</span></p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <input type="search" id="weekly-search" placeholder="Search date or status…" aria-label="Search weekly report" class="w-44 rounded-lg border-slate-300 text-sm shadow-sm focus:border-sky-500 focus:ring-sky-500">
                            <button type="button" id="weekly-prev" class="inline-flex items-center rounded-lg bg-white px-3 py-1.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 disabled:cursor-not-allowed disabled:opacity-50">&larr; Previous week</button>
                            <button type="button" id="weekly-next" class="inline-flex items-center rounded-lg bg-white px-3 py-1.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 disabled:cursor-not-allowed disabled:opacity-50">Next week &rarr;</button>
                            <button type="button" id="weekly-this" class="hidden inline-flex items-center rounded-lg bg-sky-700 px-3 py-1.5 text-sm font-semibold text-white shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">This week</button>
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-sm">
                            <thead class="bg-slate-50">
                                <tr>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Date</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Check-in Time</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Check-in Status</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Check-out Time</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Check-out Status</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Summary</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Working Hours</th>
                                </tr>
                            </thead>
                            @foreach($weeks as $weekKey => $weekDays)
                                @php
                                    $weekStart = \Carbon\Carbon::parse($weekKey);
                                    $weekEnd = $weekStart->copy()->addDays(6);
                                    $weekTotal = $weekDays->sum(fn ($d) => $d['gross_hours'] ?? 0);
                                @endphp
                                <tbody class="weekly-week divide-y divide-slate-100 bg-white" data-week="{{ $weekKey }}" data-label="{{ $weekStart->format('d M Y') }} – {{ $weekEnd->format('d M Y') }}" data-total="{{ rtrim(rtrim(number_format($weekTotal, 1), '0'), '.') }} Hours" @if($weekKey !== $weekKeys[$weekIndex]) hidden @endif>
                                    @foreach($weekDays as $day)
                                        <tr class="weekly-row hover:bg-slate-50">
                                            <td class="whitespace-nowrap px-6 py-3 font-medium text-slate-900">{{ \Carbon\Carbon::parse($day['date'])->format('D, d M Y') }}</td>
                                            <td class="whitespace-nowrap px-6 py-3 text-slate-700">{{ $day['first_in'] ?? '—' }}</td>
                                            <td class="whitespace-nowrap px-6 py-3">
                                                @if($day['status'] === 'Late')<span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Late</span>
                                                @elseif($day['status'] === 'Present')<span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">On Time</span>
                                                @else <span class="text-slate-600">—</span>@endif
                                            </td>
                                            <td class="whitespace-nowrap px-6 py-3 text-slate-700">{{ $day['last_out'] ?? '—' }}@if($day['auto_checkout'] ?? false) <span class="inline-flex items-center rounded-full bg-sky-50 px-2 py-0.5 text-[11px] font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/30">Auto check-out</span>@endif</td>
                                            <td class="whitespace-nowrap px-6 py-3">
                                                @if($day['missing_out'] ?? false)<span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Missing</span>
                                                @elseif(($day['ot_hours'] ?? 0) > 0)<span class="inline-flex items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/30">Extra Time</span>
                                                @elseif($day['last_out'])<span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">On Time</span>
                                                @else <span class="text-slate-600">—</span>@endif
                                            </td>
                                            <td class="whitespace-nowrap px-6 py-3">
                                                @if($day['status'] === 'Present')<span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">Present</span>
                                                @elseif($day['status'] === 'Late')<span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Late</span>
                                                @elseif($day['status'] === 'On leave')<span class="inline-flex items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/30">On leave</span>
                                                @else<span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-300">{{ $day['status'] }}</span>@endif
                                            </td>
                                            <td class="whitespace-nowrap px-6 py-3 text-slate-700">@if(($day['gross_hours'] ?? null) !== null){{ number_format($day['gross_hours'], 1) }} h @else — @endif</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            @endforeach
                        </table>
                    </div>
                    @if($myEmployee)
                        <p class="border-t border-slate-100 px-6 py-3 text-sm text-slate-600">Older weeks: <a href="{{ route('my-record') }}" class="font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">View full record &rarr;</a></p>
                    @endif
                </section>
            @endif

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
                                            @if($noLinkedEmployee ?? false)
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
                                        <td class="whitespace-nowrap px-6 py-4 text-slate-700">{{ $p->sourceLabel() }}</td>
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

        // Weekly Report: Previous / Next / This week + search filter.
        // Weeks are the ISO weeks of THIS month (from the same per-day
        // rows as the month table); only one week is visible at a time.
        (function () {
            var groups = Array.prototype.slice.call(document.querySelectorAll('.weekly-week'));
            if (!groups.length) return;
            var idx = 0;
            groups.forEach(function (g, i) { if (!g.hidden) idx = i; });
            // Master Report 7 (Team 3 P1-1): "This week" used to jump to
            // groups.length - 1 (the LAST week of the month) and the
            // button hid itself there — the initial visible week is
            // $weekIndex (the CURRENT week), so both must target it.
            var currentWeek = {{ $weekIndex ?? 0 }};
            var label = document.getElementById('weekly-label');
            var total = document.getElementById('weekly-total');
            var prev = document.getElementById('weekly-prev');
            var next = document.getElementById('weekly-next');
            var thisBtn = document.getElementById('weekly-this');
            var search = document.getElementById('weekly-search');
            function show(i) {
                idx = Math.max(0, Math.min(groups.length - 1, i));
                groups.forEach(function (g, j) { g.hidden = j !== idx; });
                if (label) label.textContent = groups[idx].getAttribute('data-label') + ' · Monday to Sunday';
                if (total) total.textContent = groups[idx].getAttribute('data-total');
                if (prev) prev.disabled = idx === 0;
                if (next) next.disabled = idx === groups.length - 1;
                if (thisBtn) thisBtn.classList.toggle('hidden', idx === currentWeek);
                applySearch();
            }
            function applySearch() {
                var q = search ? search.value.trim().toLowerCase() : '';
                groups[idx].querySelectorAll('.weekly-row').forEach(function (row) {
                    row.style.display = !q || row.textContent.toLowerCase().indexOf(q) !== -1 ? '' : 'none';
                });
            }
            if (prev) prev.addEventListener('click', function () { show(idx - 1); });
            if (next) next.addEventListener('click', function () { show(idx + 1); });
            if (thisBtn) thisBtn.addEventListener('click', function () { show(currentWeek); });
            if (search) search.addEventListener('input', applySearch);
            show(idx);
        })();
    </script>

</x-app-layout>
