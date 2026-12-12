{{--
    dashboard-employee.blade.php - v10 USER DASHBOARD (Graphic Designer Expert, Senior team, 2026-12-04).
    Rebuild of v9 after fresh static audit at HEAD 51fa118. Haroon: admin dashboard
    looks great, user dashboard did NOT feel professional at first glance.

    RESEARCH (Zoho People My Space / BambooHR ESS / greytHR-Keka ESS / BioTime):
    professional at first glance = ONE header system across all dashboards,
    ONE identity card first, then TODAY, then BALANCES, then HISTORY - never
    the same data three times, never a heading the same size as body text,
    never a 11px label, never a duplicated field. Calm white cards, one
    accent (sky-700), generous white space, big readable numbers.

    v10 fixes over v9 (view only - NO controller change, same variables,
    same routes, same ids/scripts; no fake data):
    1. Header UNIFIED with admin/HR/IT/DM dashboards: white header, #16498C
       eyebrow, slate-900 greeting h2, sky-700 Apply Leave. v9's flat blue
       band sat INSIDE the layout's white header box (double frame) and was
       the only dashboard with a coloured hero - the inconsistency itself
       read as unprofessional. Data-as-of/latest-punch folded into the
       header subline instead of an orphan line above My Record.
    2. My Record: 12 boxes -> 8. Name / Designation / Department / Status
       were duplicated (photo panel AND a box each). Joining date is now
       box 2 (top row), not box 6. Photo panel keeps name/designation/
       department/status only.
    3. Order fixed: My Record -> My Today -> Leave Balance -> calendar ->
       Quick actions -> Weekly Report -> Leaves/Punches. v9 buried Leave
       Balance after the calendar (line ~292) and the check-out note after
       Leave Balance; the note now sits inside My Today, next to Last out.
    4. Triple repetition removed: "My Month - per day" 8-column table
       DELETED - same $myMonth['days'] rows already shown in Weekly Report
       (grouped by week) and in the calendar. Page is one full table shorter.
    5. Month stats: 7 plain unboxed numbers -> 7 boxed tiles matching
       the My Today tiles (bg-slate-50, ring, uppercase label, text-2xl).
    6. Type scale: section headings text-base -> text-lg (hero h2 stays
       text-2xl); calendar codes text-[11px] -> text-xs (12px minimum).
    7. Weekly Report search: w-44 fixed -> w-full on mobile, sm:w-44,
       so at 390px it no longer crowds the Previous/Next buttons.
    v12 (2026-12-05, Senior Graphic Team): My Record card refined to
    match employees/show - photo 112px -> 128px, panel self-start (no
    stretched empty panel beside a taller grid), name text-lg, Inactive
    pill gains the same dot as Active. Grid stays sm:2 / xl:4 (8 tiles
    = even rows at every breakpoint, so no span fix needed here).
    READ-ONLY: no edit buttons anywhere. ALMS is reference only, NOT
    copied. One colour system: white cards, slate text, sky-700 links/
    buttons, #16498C eyebrow only, red ONLY for Rejected, no #FF7A00 /
    #0B2A5B, no gradients.
--}}

<x-app-layout>
    {{-- Dashboard polish (Haroon, 2026-12-08): neeche wali lambi lines chhoti ki gayin, koi card ya feature hataya nahi. Sirf dikhane ka text badla hai, hisaab aur route wahi hain. --}}
    <x-slot name="header">
        @php
            $hour = (int) $today->format('H');
            $greet = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
            $firstName = $myEmployee ? strtok(trim($myEmployee->name), ' ') : strtok(trim(auth()->user()->name ?? 'there'), ' ');
        @endphp
        {{-- v10 header: same system as admin/HR/IT/DM - white header,
             #16498C eyebrow, slate-900 h2, sky-700 primary button. --}}
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
                <h1 class="mt-1 text-2xl font-semibold leading-tight text-slate-900">{{ $greet }}, {{ $firstName }}!</h1>
                <p class="mt-1 text-sm text-slate-600">{{ $today->format('l, d F Y') }} &middot; <span id="live-clock" class="font-semibold text-slate-900" data-server-time="{{ \Carbon\Carbon::now()->toIso8601String() }}">{{ \Carbon\Carbon::now()->format('h:i A') }}</span> PKT &middot; Your own attendance, leaves and balance - only your record.</p>
            </div>
            @if($noLinkedEmployee ?? false)
                <span class="inline-flex min-h-11 items-center justify-center rounded-lg bg-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-600 shadow-sm cursor-not-allowed" aria-disabled="true" title="Please ask an admin to link your account first">Apply Leave</span>
            @else
                <a href="{{ route('leaves.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">Apply Leave</a>
            @endif
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            {{-- Birthday card (Haroon, 2026-12-07): only the logged-in person's own birthday, never anyone else's. --}}
            <x-birthday-card :employee="$birthdayEmployee ?? null" />

            {{-- Data-freshness stamp - same line as the other dashboards. --}}
            <p class="text-sm text-slate-600">Data as of {{ isset($dataAsOf) && $dataAsOf ? \Carbon\Carbon::parse($dataAsOf)->format('d M, h:i A') : \Carbon\Carbon::now()->format('d M, h:i A') }} &middot; <a href="{{ request()->fullUrl() }}" class="font-semibold text-sky-700 hover:text-sky-800">Refresh</a> &middot; Latest punch @if(isset($latestPunchAt) && $latestPunchAt){{ \Carbon\Carbon::parse($latestPunchAt)->format('h:i A') }}@else<span class="italic">Not yet</span>@endif</p>

            @if($noLinkedEmployee ?? false)
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                    Your account is not linked to any employee record yet - your attendance will not appear here. Please ask an admin to link your account first.
                </div>
            @endif

            {{-- My Record / Information card - front & centre (ALMS-style,
                 FAST premium). Left: photo panel (photo + name + designation +
                 department + status). Right: the 8 fields as small labelled
                 tiles (v12: same treatment as employees/show - 128px photo,
                 self-start panel, text-lg name, dotted Inactive pill).
                 Read-only - no edit buttons. --}}
            @if($myEmployee)
                <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-6 py-4">
                        <div class="flex items-center gap-3">
                            <h3 class="text-lg font-semibold text-slate-900">My Record</h3>
                            <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-300">Read-only</span>
                        </div>
                        <a href="{{ route('my-record') }}" class="inline-flex min-h-11 shrink-0 items-center px-1 -mx-1 text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">View full record &rarr;</a>
                    </div>
                    <div class="flex flex-col gap-6 px-6 py-5 lg:flex-row">
                        <div class="shrink-0 rounded-xl bg-slate-50 px-5 py-5 text-center ring-1 ring-inset ring-slate-200 lg:w-56 lg:self-start">
                            <x-profile-photo :photo="$myEmployee->photoUrl()" :name="$myEmployee->name" size="h-32 w-32" />
                            <p class="mt-3 text-lg font-semibold leading-tight text-slate-900">{{ $myEmployee->name }}</p>
                            <p class="mt-0.5 text-sm {{ $myEmployee->designation ? 'text-slate-600' : 'italic text-slate-500' }}">{{ $myEmployee->designation ?? 'Not set' }}</p>
                            <p class="mt-0.5 text-sm {{ $myEmployee->department ? 'text-slate-600' : 'italic text-slate-500' }}">{{ $myEmployee->department?->name ?? 'Not set' }}</p>
                            <p class="mt-2">@if($myEmployee->is_active)<span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30"><span class="mr-1.5 inline-block h-1.5 w-1.5 rounded-full bg-emerald-500"></span>Active</span>
                            @else<span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-300"><span class="mr-1.5 inline-block h-1.5 w-1.5 rounded-full bg-slate-400"></span>Inactive</span>
                            @endif</p>
                        </div>
                        <dl class="grid flex-1 grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Employee ID</dt><dd class="mt-0.5 text-sm font-semibold text-slate-900">{{ $myEmployee->employee_id }}</dd></div>
                            <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Date of Joining</dt><dd class="mt-0.5 text-sm {{ $myEmployee->joining_date ? 'font-semibold text-slate-900' : 'italic text-slate-500' }}">{{ $myEmployee->joining_date ? \Carbon\Carbon::parse($myEmployee->joining_date)->format('d M Y') : 'Not set' }}</dd></div>
                            <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Shift</dt><dd class="mt-0.5 text-sm {{ (($myToday['shift'] ?? null)?->name ?? $myEmployee->shift?->name) ? 'font-semibold text-slate-900' : 'italic text-slate-500' }}">{{ ($myToday['shift'] ?? null)?->name ?? $myEmployee->shift?->name ?? 'Not set' }}</dd></div>
                            <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Auto check-out</dt><dd class="mt-0.5 text-sm font-semibold {{ $myEmployee->wantsAutoCheckout() ? 'text-slate-900' : 'text-amber-700' }}">{{ $myEmployee->wantsAutoCheckout() ? 'ON' : 'OFF' }}</dd><p class="mt-1 text-xs text-slate-600">Ask an admin to change this.</p></div>
                            <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Campus</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $myEmployee->campus }}</dd></div>
                            <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Specialization</dt><dd class="mt-0.5 text-sm {{ $myEmployee->specialization ? 'text-slate-900' : 'italic text-slate-500' }}">{{ $myEmployee->specialization ?? 'Not set' }}</dd></div>
                            <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Date of Birth</dt><dd class="mt-0.5 text-sm {{ $myEmployee->date_of_birth ? 'text-slate-900' : 'italic text-slate-500' }}">{{ $myEmployee->date_of_birth ? \Carbon\Carbon::parse($myEmployee->date_of_birth)->format('d M Y') : 'Not set' }}</dd></div>
                            <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Category</dt><dd class="mt-0.5 text-sm {{ $myEmployee->category ? 'text-slate-900' : 'italic text-slate-500' }}">{{ $myEmployee->category ?? 'Not set' }}</dd></div>
                            <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200 sm:col-span-2 xl:col-span-4"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Email</dt><dd class="mt-0.5 break-all text-sm {{ $myEmployee->email ? 'text-slate-900' : 'italic text-slate-500' }}">{{ $myEmployee->email ?? 'Not set' }}</dd></div>
                        </dl>
                    </div>
                    <p class="border-t border-slate-100 px-6 py-3 text-xs text-slate-600">Read-only - ask an admin or HR to change a wrong detail. <a href="mailto:attendance.cfd@nu.edu.pk" class="font-semibold text-sky-700 hover:text-sky-800">Contact HR/Admin</a></p>
                </section>
            @endif

            {{-- My Today --}}
            @if($myToday)
                <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                        <div>
                            <h3 class="text-lg font-semibold text-slate-900">My Today</h3>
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
                            <p class="mt-1 text-xl font-bold tracking-tight text-slate-900">@if($myToday['first_in']){{ \Carbon\Carbon::parse($myToday['first_in'])->format('h:i A') }}@else<span class="italic font-normal text-slate-600">Not yet</span>@endif</p>
                        </div>
                        <div class="rounded-lg bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200">
                            <p class="text-xs font-semibold uppercase tracking-wider text-slate-600">Last out</p>
                            <p class="mt-1 text-xl font-bold tracking-tight text-slate-900">@if($myToday['last_out']){{ \Carbon\Carbon::parse($myToday['last_out'])->format('h:i A') }}@else<span class="italic font-normal text-slate-600">Not yet</span>@endif @if($myToday['last_out_auto'] ?? false)
                             <span class="text-xs font-semibold text-sky-700">Auto check-out</span>@endif</p>
                            @if($myToday['last_out_auto'] ?? false)<p class="mt-1 text-xs text-slate-600">System checked out at shift end - not a biometric punch.</p>
                            @endif
                        </div>
                        <div class="rounded-lg bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200">
                            <p class="text-xs font-semibold uppercase tracking-wider text-slate-600">Shift</p>
                            <p class="mt-1 text-xl font-bold tracking-tight text-slate-900">@if($myToday['shift']){{ $myToday['shift']->name }}
                            @else<span class="italic font-normal text-slate-600">Not set</span>
                            @endif</p>
                            @if($myToday['shift'])
                                <p class="mt-1 text-xs text-slate-600">{{ \Carbon\Carbon::parse($myToday['shift']->start_time)->format('H:i') }}&ndash;{{ \Carbon\Carbon::parse($myToday['shift']->end_time)->format('H:i') }}</p>
                            @endif
                        </div>
                    </div>
                    {{-- Round 4 (Market: Effective vs Gross hours) - Gross
                         = last Out minus first In (full span on site);
                         Effective = paired In→Out time only, gaps between
                         an Out and a later In excluded. Gross is "-" with
                         a missing-Out note when no Out is recorded yet -
                         never a guessed number. --}}
                    <p class="border-t border-slate-100 px-6 py-3 text-sm text-slate-700">Gross today: <strong class="font-semibold text-slate-900">@if(($myToday['gross_hours'] ?? null) !== null){{ number_format($myToday['gross_hours'], 1) }} h 
                    @else
                     - <span class="font-normal text-amber-700">(missing Out)</span>@endif</strong> &middot; Effective today: <strong class="font-semibold text-slate-900">{{ number_format($myToday['effective_hours'] ?? 0, 1) }} h</strong> <span class="text-slate-600">(Gross = full span, Effective = without breaks.)</span></p>
                    @if($myToday['early_out'])
                        <p class="border-t border-slate-100 px-6 py-3 text-sm text-amber-700">You left before the earliest exit time ({{ $myToday['shift']?->min_exit_time ? \Carbon\Carbon::parse($myToday['shift']->min_exit_time)->format('H:i') : '' }}) - this counts as an early out.</p>
                    @elseif($myToday['missing_out'])
                        <p class="border-t border-slate-100 px-6 py-3 text-sm text-slate-600">You are checked in - no check-out recorded yet today.</p>
                    @endif
                    @if($myMonth)
                        <div class="grid grid-cols-2 gap-3 border-t border-slate-100 px-6 py-5 sm:grid-cols-3 lg:grid-cols-7">
                            <div class="rounded-lg bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200"><p class="text-xs font-semibold uppercase tracking-wider text-slate-600">Present</p><p class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ $myMonth['present_days'] }}</p><p class="mt-1 text-sm text-slate-600">days this month</p></div>
                            <div class="rounded-lg bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200"><p class="text-xs font-semibold uppercase tracking-wider text-slate-600">Late</p><p class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ $myMonth['late_days'] }}</p><p class="mt-1 text-sm text-slate-600">days this month</p></div>
                            <div class="rounded-lg bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200"><p class="text-xs font-semibold uppercase tracking-wider text-slate-600">On leave</p><p class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ $myMonth['leave_days'] }}</p><p class="mt-1 text-sm text-slate-600">approved day(s)</p></div>
                            <div class="rounded-lg bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200"><p class="text-xs font-semibold uppercase tracking-wider text-slate-600">Absent</p><p class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ $myMonth['absent_days'] ?? 0 }}</p><p class="mt-1 text-sm text-slate-600">day(s) this month</p></div>
                            <div class="rounded-lg bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200"><p class="text-xs font-semibold uppercase tracking-wider text-slate-600">Early out</p><p class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ $myMonth['early_out_days'] ?? 0 }}</p><p class="mt-1 text-sm text-slate-600">day(s) this month</p></div>
                            <div class="rounded-lg bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200"><p class="text-xs font-semibold uppercase tracking-wider text-slate-600">Missing out</p><p class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ $myMonth['missing_out_days'] ?? 0 }}</p><p class="mt-1 text-sm text-slate-600">check-out(s) missing</p></div>
                            <div class="rounded-lg bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200"><p class="text-xs font-semibold uppercase tracking-wider text-slate-600">OT hours</p><p class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ $myMonth['ot_hours'] ?? 0 }}</p><p class="mt-1 text-sm text-slate-600">hours after shift end</p></div>
                        </div>

                    @endif
                    <p class="border-t border-slate-100 bg-sky-50 px-6 py-3 text-sm text-sky-900"><strong>Note:</strong> Last check-out of the day will be considered as today's check-out.</p>
                </section>
            @endif

            {{-- My Leave Balance - v10: moved up, directly after My Today
                 (v9 buried it after the calendar). Remaining + Approved per type.
                 Master Report 7 (Team 3 P1-7): gated on $myEmployee - an
                 unlinked login used to see 0/0/0 for every type, which
                 reads as "no leave left" instead of "no record linked". --}}
            @if($myEmployee)
            <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-5">
                    <h3 class="text-lg font-semibold text-slate-900">Leave Balance - {{ \Carbon\Carbon::now()->year }}</h3>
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
                                <p class="text-xs font-semibold text-sky-700">{{ $fmt($approved) }} days used</p>
                            </div>
                            <p class="mt-1 text-3xl font-bold tracking-tight text-slate-900">{{ $fmt($remaining) }} <span class="text-base font-semibold text-slate-600">days left</span></p>
                            <div class="mt-3 h-2 overflow-hidden rounded-full bg-slate-200" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="Remaining {{ $label }} leaves"><div class="h-full rounded-full bg-sky-600" style="width: {{ $pct }}%"></div></div>
                            {{-- Master Report 8 P2: the bar had no
                                 percentage text - the number is shown
                                 next to the entitled total. --}}
                            <p class="mt-2 text-sm text-slate-600">of {{ $fmt($entitled) }} entitled this year &middot; {{ $pct }}% remaining</p>
                        </div>
                    @endforeach
                </div>
            </section>
            @endif

            {{-- Round 4 (Market: attendance calendar grid) - the current
                 month as a Mon–Sun grid, one cell per day, using the same
                 per-day statuses as the Weekly Report below
                 (same controller data, no second derivation). Future days
                 are blank. Legend below the grid. --}}
            @if($myMonth && ! empty($myMonth['calendar']))
                <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-6 py-5">
                        <h3 class="text-lg font-semibold text-slate-900">My Month - calendar</h3>
                        <p class="mt-0.5 text-sm text-slate-600">{{ $myMonth['month_label'] ?? $today->format('F Y') }} &middot; one cell per day, same statuses as the Weekly Report</p>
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
                                <div class="min-h-16 rounded-lg border px-1.5 py-1 @if($cday['status'] === 'Future') border-slate-100 bg-slate-50 
                                @elseif($cday['status'] === 'Weekend' || $cday['status'] === 'Holiday') border-slate-100 bg-slate-50 
                                @else border-slate-200 bg-white 
                                @endif">
                                    <span class="block text-xs font-bold @if($cday['status'] === 'Future' || $cday['status'] === 'Weekend' || $cday['status'] === 'Holiday') text-slate-600 
                                    @else text-slate-900 
                                    @endif">{{ \Carbon\Carbon::parse($cday['date'])->format('j') }}</span>
                                    {{-- Item 33: at 390px each cell has only ~29px of text
                                         room, so the full words ("Present", "On leave",
                                         ...) spilled into the next cell. Cells now show
                                         only the coloured dot + a short code (P / L / Lv /
                                         A / H / W / –); the legend below carries the
                                         full words. --}}
                                    @if($cday['status'] === 'Present')
                                        <span class="mt-1 flex items-center gap-1 text-xs font-semibold text-emerald-700"><span class="h-2 w-2 shrink-0 rounded-full bg-emerald-600"></span>P</span>
                                    @elseif($cday['status'] === 'Late')
                                        <span class="mt-1 flex items-center gap-1 text-xs font-semibold text-amber-700"><span class="h-2 w-2 shrink-0 rounded-full bg-amber-600"></span>Lt</span>
                                    @elseif($cday['status'] === 'On leave')
                                        <span class="mt-1 flex items-center gap-1 text-xs font-semibold text-sky-700"><span class="h-2 w-2 shrink-0 rounded-full bg-sky-600"></span>Lv</span>
                                    @elseif($cday['status'] === 'Absent')
                                        <span class="mt-1 flex items-center gap-1 text-xs font-semibold text-slate-700"><span class="h-2 w-2 shrink-0 rounded-full bg-slate-300"></span>A</span>
                                    @elseif($cday['status'] === 'Holiday')
                                        <span class="mt-1 block text-xs font-semibold text-slate-600">H</span>
                                    @elseif($cday['status'] === 'Weekend')
                                        <span class="mt-1 block text-xs font-semibold text-slate-600">W</span>
                                    @elseif($cday['status'] === 'Not yet')
                                        <span class="mt-1 block text-xs font-semibold text-slate-600">–</span>
                                    @elseif($cday['status'] === '-')
                                        {{-- Round 5 fix (Team 3 P1-5): the controller's
                                             fallback status for a past/today day with
                                             no data at all is literally '-' (Item 29 -
                                             never invent an absence). No branch matched
                                             it, so the cell rendered with no code at
                                             all. It shows the same '–' code; the legend
                                             below says what it means. --}}
                                        <span class="mt-1 block text-xs font-semibold text-slate-600">–</span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                        <p class="mt-4 flex flex-wrap gap-x-3 gap-y-1 text-xs text-slate-600"><span class="mr-3"><span class="mr-1 inline-block h-2 w-2 rounded-full bg-emerald-600"></span>P = Present</span><span class="mr-3"><span class="mr-1 inline-block h-2 w-2 rounded-full bg-amber-600"></span>Lt = Late</span><span class="mr-3"><span class="mr-1 inline-block h-2 w-2 rounded-full bg-sky-600"></span>Lv = On leave</span><span class="mr-3"><span class="mr-1 inline-block h-2 w-2 rounded-full bg-slate-300"></span>A = Absent</span><span class="mr-3">H = Holiday</span><span class="mr-3">W = Weekend</span><span>– = no data yet. Future days are blank.</span></p>
                    </div>
                </section>
            @endif

            {{-- Quick actions - Apply Leave is in the header too, and here as well so it is not missed. --}}
            <div class="flex flex-wrap items-center gap-3">
                <span class="text-sm font-semibold text-slate-700">Quick actions:</span>
                @if($noLinkedEmployee ?? false)
                <span class="inline-flex items-center rounded-lg bg-slate-200 px-3.5 py-2 text-sm font-semibold text-slate-600 cursor-not-allowed" aria-disabled="true" title="Please ask an admin to link your account first">Apply Leave</span>
                @else
                <a href="{{ route('leaves.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">Apply Leave</a>
                @endif
                <a href="{{ route('punch-corrections.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">Request Correction</a>
                <a href="{{ route('shift-changes.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">Request Shift Change</a>
                <a href="{{ route('punches.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">My Punches</a>
                <a href="{{ route('leaves.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">My Leaves</a>
            </div>



            {{-- Weekly Report (ALMS-style).
                 Weekly Report derives from the SAME $myMonth['days'] rows as
                 the calendar - grouped by ISO week (Monday start).
                 Current week shown first; Previous / Next step through the
                 weeks of THIS month; search filters the visible week's rows.
                 Older weeks live on My Record - linked below the table. --}}
            @if($myMonth && ! empty($myMonth['days']))
                @php
                    $weeks = collect($myMonth['days'])->groupBy(fn ($d) => \Carbon\Carbon::parse($d['date'])->startOfWeek(\Carbon\Carbon::MONDAY)->toDateString());
                    $weekKeys = $weeks->keys()->sort()->values()->all();
                    $currentWeekKey = \Carbon\Carbon::parse($today)->startOfWeek(\Carbon\Carbon::MONDAY)->toDateString();
                    $weekIndex = array_search($currentWeekKey, $weekKeys);
                    if ($weekIndex === false) { $weekIndex = count($weekKeys) - 1; }
                    $currentWeekDays = $weeks[$weekKeys[$weekIndex]] ?? collect();
                    $currentWeekTotal = $currentWeekDays->sum(fn ($d) => $d['gross_hours'] ?? 0);
                    $currentWeekLabel = \Carbon\Carbon::parse($weekKeys[$weekIndex])->format('d M Y') . ' – ' . \Carbon\Carbon::parse($weekKeys[$weekIndex])->addDays(6)->format('d M Y');
                @endphp
                <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                        <div>
                            <h3 class="text-lg font-semibold text-slate-900">Weekly Report <span id="weekly-total">{{ rtrim(rtrim(number_format($currentWeekTotal, 1), '0'), '.') }} Hours</span></h3>
                            <p class="mt-0.5 text-sm text-slate-600"><span id="weekly-label">{{ $currentWeekLabel }} · Monday to Sunday</span></p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <input type="search" id="weekly-search" placeholder="Search this week…" aria-label="Search weekly report" class="w-full rounded-lg border-slate-400 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600 sm:w-44 min-h-11">
                            <x-secondary-button id="weekly-prev">&larr; Previous week</x-secondary-button>
                            <x-secondary-button id="weekly-next">Next week &rarr;</x-secondary-button>
                            <x-primary-button type="button" id="weekly-this" class="hidden">This week</x-primary-button>
                        </div>
                    </div>
                    {{-- Phone par secondary columns hidden md:table-cell se chhupte hain taake
                         table side-scroll na kare; un ki maloomat primary cell ki md:hidden
                         doosri line mein hai. Desktop par poori table hai. Ye sirf dikhawa
                         hai, koi data ya action phone par ghayab nahi hota. --}}
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-sm">
                            <thead class="bg-slate-50">
                                <tr>
                                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Date</th>
                                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Check-in Time</th>
                                    <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Check-in Status</th>
                                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Check-out Time</th>
                                    <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Check-out Status</th>
                                    <th scope="col" class="hidden md:table-cell px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Working Hours</th>
                                </tr>
                            </thead>
                            @foreach($weeks as $weekKey => $weekDays)
                                @php
                                    $weekStart = \Carbon\Carbon::parse($weekKey);
                                    $weekEnd = $weekStart->copy()->addDays(6);
                                    $weekTotal = $weekDays->sum(fn ($d) => $d['gross_hours'] ?? 0);
                                @endphp
                                <tbody class="weekly-week divide-y divide-slate-100 bg-white" data-week="{{ $weekKey }}" data-label="{{ $weekStart->format('d M Y') }} – {{ $weekEnd->format('d M Y') }}" data-total="{{ rtrim(rtrim(number_format($weekTotal, 1), '0'), '.') }} Hours" @if($weekKey !== $weekKeys[$weekIndex]) hidden 
                                @endif>
                                    @foreach($weekDays as $day)
                                        <tr class="weekly-row hover:bg-slate-50">
                                            <td class="px-4 py-3 font-medium text-slate-900">{{ \Carbon\Carbon::parse($day['date'])->format('D, d M Y') }}
                                    <span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">{{ $day['status'] }}{{ ($day['gross_hours'] ?? null) !== null ? ' - ' . number_format($day['gross_hours'], 1) . ' h' : '' }}{{ ($day['missing_out'] ?? false) ? ' - Missing out' : '' }}</span>
                                </td>
                                            <td class="px-4 py-3 text-slate-700">{{ $day['first_in'] ?? '-' }}</td>
                                            <td class="hidden md:table-cell px-4 py-3">
                                                @if($day['status'] === 'Late')<span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Late</span>
                                                @elseif($day['status'] === 'Present')<span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">On Time</span>
                                                @else
                                                 <span class="text-slate-600">-</span>@endif
                                            </td>
                                            <td class="px-4 py-3 text-slate-700">{{ $day['last_out'] ?? '-' }}@if($day['auto_checkout'] ?? false)
                                             <span class="inline-flex items-center rounded-full bg-sky-50 px-2 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/30">Auto check-out</span>@endif</td>
                                            <td class="hidden md:table-cell px-4 py-3">
                                                @if($day['missing_out'] ?? false)<span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Missing</span>
                                                @elseif(($day['ot_hours'] ?? 0) > 0)<span class="inline-flex items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/30">OT</span>
                                                @elseif($day['last_out'])<span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">On Time</span>
                                                @else
                                                 <span class="text-slate-600">-</span>@endif
                                            </td>
                                            <td class="hidden md:table-cell px-4 py-3 text-right tabular-nums text-slate-700">@if(($day['gross_hours'] ?? null) !== null){{ number_format($day['gross_hours'], 1) }} h 
                                            @else - 
                                            @endif</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            @endforeach
                        </table>
                    </div>
                    @if($myEmployee)
                        <p class="border-t border-slate-100 px-6 py-3 text-sm text-slate-600">Older weeks: <a href="{{ route('my-record') }}" class="font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">View full record &rarr;</a></p>
                    @endif
                </section>
            @endif

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                {{-- My Leaves (status badges - Panel Round 2, P5 #4 fix) --}}
                <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                        <h3 class="text-lg font-semibold text-slate-900">My Leaves</h3>
                        <a href="{{ route('leaves.index') }}" class="inline-flex min-h-11 shrink-0 items-center px-1 -mx-1 text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">View all &rarr;</a>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-sm">
                            <thead class="bg-slate-50">
                                <tr>
                                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Type</th>
                                    <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Dates</th>
                                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Status</th>
                                    <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Decision</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                @forelse($myLeaves as $l)
                                    <tr class="hover:bg-slate-50">
                                        <td class="px-4 py-4 text-slate-700">{{ ucfirst($l->type) }}@if($l->half_day)
                                         <span class="inline-flex items-center rounded-full bg-sky-50 px-2 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">Half Day{{ $l->half_period === 'first_half' ? ' - First half' : ($l->half_period === 'second_half' ? ' - Second half' : '') }}</span>@endif
                                    <span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">{{ \Carbon\Carbon::parse($l->from_date)->format('d M Y') }} - {{ \Carbon\Carbon::parse($l->to_date)->format('d M Y') }}</span>
                                </td>
                                        <td class="hidden md:table-cell px-4 py-4 text-slate-700">{{ \Carbon\Carbon::parse($l->from_date)->format('d M Y') }} &ndash; {{ \Carbon\Carbon::parse($l->to_date)->format('d M Y') }}</td>
                                        <td class="px-4 py-4">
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
                                        
                                    <span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">{{ $l->decision_note ?? ($l->decidedBy?->name ? 'by ' . $l->decidedBy->name : '') }}</span>
                                </td>
                                        <td class="hidden md:table-cell px-4 py-4 text-slate-700">
                                            @if($l->decision_note)
                                                {{ $l->decision_note }}@if($l->decidedBy)<br><span class="text-xs text-slate-600">by {{ $l->decidedBy->name }}</span>
                                                @endif
                                            @elseif($l->decidedBy)
                                                {{ $l->decidedBy->name }}
                                            @elseif($l->status === 'pending')
                                                <span class="italic text-slate-600">Awaiting decision</span>
                                            @else
                                                -
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="px-4 py-12 text-center">
                                            <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600">
                                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" /></svg>
                                            </span>
                                            <p class="mt-3 text-sm font-semibold text-slate-900">No leaves yet</p>
                                            <p class="mt-1 text-sm text-slate-600">Apply for leave - your requests will appear here.</p>
                                            @if($noLinkedEmployee ?? false)
                                                <span class="mt-4 inline-flex min-h-11 items-center justify-center rounded-lg bg-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-600 shadow-sm cursor-not-allowed" aria-disabled="true" title="Please ask an admin to link your account first">Apply Leave</span>
                                                <p class="mt-2 text-sm text-amber-700">Not linked to an employee record yet. Ask an admin to link it.</p>
                                            @else
                                                <a href="{{ route('leaves.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 mt-4">Apply Leave</a>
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
                        <h3 class="text-lg font-semibold text-slate-900">My Recent Punches</h3>
                        <a href="{{ route('punches.index') }}" class="inline-flex min-h-11 shrink-0 items-center px-1 -mx-1 text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">View all &rarr;</a>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-sm">
                            <thead class="bg-slate-50">
                                <tr>
                                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Punch Time</th>
                                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Type</th>
                                    <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Source</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                @forelse($myPunches as $p)
                                    <tr class="hover:bg-slate-50">
                                        <td class="px-4 py-4 text-slate-700">{{ $p->punch_time ? \Carbon\Carbon::parse($p->punch_time)->format('d M Y, h:i A') : '-' }}
                                    <span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">{{ $p->sourceLabel() }}</span>
                                </td>
                                        <td class="px-4 py-4">
                                            @if($p->punch_type === 'in')
                                                <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">In</span>
                                            @else
                                                <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Out</span>
                                            @endif
                                        </td>
                                        <td class="hidden md:table-cell px-4 py-4 text-slate-700">{{ $p->sourceLabel() }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" class="px-4 py-12 text-center">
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

            <p class="pb-1 text-center text-xs text-slate-600">Fingerprint templates stay on the device.</p>

        </div>
    </div>

    <script nonce="{{ $cspNonce ?? '' }}">
        // Live clock in the header - ticks from SERVER time (PKT), not the
        // browser's local time: the server renders its own wall-clock time
        // into data-server-time and the script only advances it by the
        // minutes elapsed since the page loaded. Ticks once a minute.
        (function () {
            var el = document.getElementById('live-clock');
            if (!el) return;
            var m = (el.getAttribute('data-server-time') || '').match(/T(\d{2}):(\d{2})/);
            if (!m) return;
            var baseMinutes = parseInt(m[1], 10) * 60 + parseInt(m[2], 10);
            var loadedAt = Date.now();
            function tick() {
                var mins = baseMinutes + Math.floor((Date.now() - loadedAt) / 60000);
                var h24 = Math.floor(mins / 60) % 24, min = mins % 60;
                var ap = h24 >= 12 ? 'PM' : 'AM';
                var h = h24 % 12 || 12;
                el.textContent = (h < 10 ? '0' + h : h) + ':' + (min < 10 ? '0' + min : min) + ' ' + ap;
            }
            tick(); setInterval(tick, 60000);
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
            // button hid itself there - the initial visible week is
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
