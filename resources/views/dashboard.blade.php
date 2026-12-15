{{--
    dashboard.blade.php - v7 PROFESSIONAL (Graphic Designer Expert, Senior team, 2026-12-03).
    Graphic v11.1 (2026-12-04, Haroon: look MORE): section headings text-lg (employee v10 standard),
    Graphic v11.2 (2026-12-05, dashboards audit vs My Record v11): bare "-" fallbacks replaced with italic "Not set" (record fields) / "Not yet" (punch times); the two unringed slate fallback pills (Leaves table, Exceptions queue) now ringed like every other pill.
    status dots on the Today tiles, icon-circle empty states on Needs attention (all-clear) and
    Awaiting final approval, rings on the Employees-table pills.
    Admin / super_admin dashboard. Replaces v5 on GitHub (1028 lines).

    ONE COLOUR SYSTEM (locked for all 5 role dashboards):
    - Cards: white, border-slate-200, rounded-xl, shadow-sm.
    - Text: slate-900 headings, slate-700 body, slate-600 secondary.
      No slate-500 / slate-400 text anywhere (v5 used slate-500).
    - Primary: sky-700 button / sky-700 links only. No other button colour.
    - Status only: emerald = In / Approved / Present / Active,
      amber = Out / Pending / Late / Early-out, sky = On leave,
      slate = Absent / Inactive / Cancelled, red ONLY for Rejected.
    - FAST colours, sparingly: #16498C eyebrow text only. Status
      tokens (emerald / amber / sky) are the FAST green/blue family.
      No #FF7A00 / #0B2A5B anywhere.
    - No gradients (except the donut conic-gradient, whose 4 stops are
      the status tokens emerald-600 #059669, amber-600 #D97706,
      sky-600 #0284C7, slate-200 #E2E8F0), no animations, no indigo.
    - Donut and 7-day chart now mean the SAME thing: In = emerald,
      Out = amber (v5 chart used sky-300/sky-600, a second meaning).

    v6 fixes over v5 (see DESIGN-NOTES.txt):
    - Empty states unified: every empty state has the same icon circle
      + title + subtext (v5 mixed bare text and icon states).
    - Section headers unified: px-6 py-5, title + subtitle everywhere.
    - "My today" strip kept, secondary text raised to slate-600.
    - All variables/routes are the ones DashboardController::
      adminDashboard() already passes - nothing new, nothing dropped.
--}}

<x-app-layout>
    {{-- Dashboard polish (Haroon, 2026-12-08): neeche wali lambi lines chhoti ki gayin, koi card ya feature hataya nahi. Sirf dikhane ka text badla hai, hisaab aur route wahi hain. --}}
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
                <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">Attendance Dashboard</h1>
                <p class="mt-1 text-sm text-slate-600">{{ $today->format('l, d F Y') }} &middot; {{ ($shifts ?? collect())->count() }} shift(s) configured &middot; <span id="live-clock" data-server-time="{{ \Carbon\Carbon::now()->toIso8601String() }}">{{ \Carbon\Carbon::now()->format('h:i A') }}</span> PKT</p>
            </div>

            <span class="inline-flex items-center gap-2 rounded-full bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/20">
                Local on-premise &middot; {{ $activeEmployeeCount }} active staff
            </span>
        </div>
    </x-slot>

    @php
        // Donut segments are exclusive and sum to total_active (Zoho pie):
        // on-time present, late, on leave, absent.
        $onTime = max(0, $todayStats['present'] - $todayStats['late_count']);
        $total = max($todayStats['total_active'], 1);
        $segOnTime = round($onTime / $total * 100);
        $segLate = round($todayStats['late_count'] / $total * 100);
        $segLeave = round($todayStats['on_leave'] / $total * 100);
        $segAbsent = max(0, 100 - $segOnTime - $segLate - $segLeave);
        // Rounding guard: three round()s can sum to 101, which folds the
        // conic-gradient stops backwards. Trim the on-time segment so the
        // four segments always sum to exactly 100.
        if ($segOnTime + $segLate + $segLeave + $segAbsent > 100) {
            $segOnTime = max(0, $segOnTime - ($segOnTime + $segLate + $segLeave + $segAbsent - 100));
            $segAbsent = max(0, 100 - $segOnTime - $segLate - $segLeave);
        }
        $maxDay = max(collect($weekByDate)->map(fn ($d) => $d['total'])->max() ?: 0, 1);
        $maxDept = max($byDept->max() ?: 0, 1);
        $weekIn = collect($weekByDate)->sum('in');
        $weekOut = collect($weekByDate)->sum('out');
    @endphp

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            {{-- Birthday card (Haroon, 2026-12-07): only the logged-in person's own birthday, never anyone else's. --}}
            <x-birthday-card :employee="$birthdayEmployee ?? null" />

            {{-- Round 3 (Market: data-freshness stamp) - when this page was rendered and the newest punch on file. --}}
                        <p class="text-sm text-slate-600">Data as of {{ isset($dataAsOf) && $dataAsOf ? \Carbon\Carbon::parse($dataAsOf)->format('d M, h:i A') : \Carbon\Carbon::now()->format('d M, h:i A') }} &middot; <a href="{{ request()->fullUrl() }}" class="inline-flex min-h-6 items-center py-0.5 font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded">Refresh</a> &middot; Latest punch 
                @if(isset($latestPunchAt) && $latestPunchAt)
                {{ \Carbon\Carbon::parse($latestPunchAt)->format('h:i A') }}
                @else
                <span class="italic">Not yet</span>
                @endif
            </p>

            {{-- Round 3 (Team 3 P2): the admin dashboard never warned an
                 unlinked admin (every other dashboard does) - the admin's
                 own attendance simply never appeared, with no explanation. --}}
            @if($noLinkedEmployee ?? false)
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                    Not linked to an employee record yet. Your own attendance will not appear here.
                </div>
            @endif

            {{-- Quick actions: one primary, the rest secondary. --}}
            <div class="flex flex-wrap items-center gap-3">
                <a href="{{ route('employees.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">+ Add Employee</a>
                <a href="{{ route('devices.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">Add Device</a>
                <a href="{{ route('leaves.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">Apply Leave</a>
                <a href="{{ route('punches.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">Open Attendance</a>
                <a href="{{ route('reports.monthly', ['month' => $month]) }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">Monthly Report</a>
            </div>

            {{-- 1. TODAY SUMMARY (Zoho daily-status + BioTime exception graph) --}}
            <section aria-label="Today's attendance summary">
                <div class="grid grid-cols-2 gap-4 lg:grid-cols-5">
                    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <p class="flex items-center gap-2 text-sm font-medium text-slate-600"><span class="h-2 w-2 rounded-full bg-emerald-600"></span>Present today</p>
                        <p class="mt-1 text-3xl font-bold tracking-tight text-slate-900">{{ $todayStats['present'] }}</p>
                        <p class="mt-1 text-sm text-slate-600">of {{ $todayStats['total_active'] }} active staff</p>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <p class="flex items-center gap-2 text-sm font-medium text-slate-600"><span class="h-2 w-2 rounded-full bg-amber-600"></span>Late</p>
                        <p class="mt-1 text-3xl font-bold tracking-tight text-slate-900">{{ $todayStats['late_count'] }}</p>
                        <p class="mt-1 text-sm text-slate-600">per employee&rsquo;s own shift (+ grace)</p>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <p class="flex items-center gap-2 text-sm font-medium text-slate-600"><span class="h-2 w-2 shrink-0 rounded-full bg-white ring-2 ring-amber-600"></span>Early out</p>
                        <p class="mt-1 text-3xl font-bold tracking-tight text-slate-900">{{ $todayStats['early_out_count'] }}</p>
                        <p class="mt-1 text-sm text-slate-600">per employee&rsquo;s own shift</p>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <p class="flex items-center gap-2 text-sm font-medium text-slate-600"><span class="h-2 w-2 rounded-full bg-sky-600"></span>On leave</p>
                        <p class="mt-1 text-3xl font-bold tracking-tight text-slate-900">{{ $todayStats['on_leave'] }}</p>
                        <p class="mt-1 text-sm text-slate-600">approved leave today</p>
                    </div>
                    <div class="col-span-2 rounded-xl border border-slate-200 bg-white p-5 shadow-sm lg:col-span-1">
                        <p class="flex items-center gap-2 text-sm font-medium text-slate-600"><span class="h-2 w-2 rounded-full bg-slate-300"></span>Absent</p>
                        <p class="mt-1 text-3xl font-bold tracking-tight text-slate-900">{{ $todayStats['absent'] }}</p>
                        <p class="mt-1 text-sm text-slate-600">no punch, not on leave</p>
                    </div>
                </div>
            </section>

            {{-- My Today (admin's own record - compact, secondary to the team's numbers). --}}
            @if($myToday)
                <p class="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-slate-700">
                    <strong class="font-semibold text-slate-900">My today:</strong>
                                        {{ $myToday['status'] }} &middot; First in 
                        @if($myToday['first_in'])
                        {{ \Carbon\Carbon::parse($myToday['first_in'])->format('h:i A') }}
                        @else
                        <span class="italic text-slate-600">Not yet</span>
                        @endif
                         &middot; Last out 
                        @if($myToday['last_out'])
                        {{ \Carbon\Carbon::parse($myToday['last_out'])->format('h:i A') }}
                        @else
                        <span class="italic text-slate-600">Not yet</span>
                        @endif
                    @if($myMonth)
                         <br><span class="font-semibold text-slate-900">This month:</span> <span class="inline-flex items-center rounded-full bg-white px-2 py-0.5 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-200">{{ $myMonth['present_days'] }} present</span> <span class="inline-flex items-center rounded-full bg-white px-2 py-0.5 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-200">{{ $myMonth['late_days'] }} late</span> <span class="inline-flex items-center rounded-full bg-white px-2 py-0.5 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-200">{{ $myMonth['leave_days'] }} leave days</span> <span class="inline-flex items-center rounded-full bg-white px-2 py-0.5 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-200">{{ $myMonth['absent_days'] ?? 0 }} absent</span> <span class="inline-flex items-center rounded-full bg-white px-2 py-0.5 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-200">{{ $myMonth['early_out_days'] ?? 0 }} early out</span> <span class="inline-flex items-center rounded-full bg-white px-2 py-0.5 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-200">{{ $myMonth['missing_out_days'] ?? 0 }} missing check-out</span>
                        @endif
                    <br><a href="{{ route('punches.index') }}" class="inline-flex min-h-6 items-center py-0.5 font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded">My punches &rarr;</a>
                </p>
            @endif

            {{-- 2. STATUS PIE + SHIFT + PENDING REQUESTS (Zoho + BioTime) --}}
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-6 py-5">
                        <h3 class="text-lg font-semibold text-slate-900">Today&rsquo;s status</h3>
                        <p class="mt-0.5 text-sm text-slate-600">{{ $today->format('d F Y') }} &middot; {{ $todayStats['total_active'] }} active staff</p>
                    </div>
                    <div class="flex items-center gap-5 px-6 py-5">
                        <div class="relative h-28 w-28 shrink-0 rounded-full" style="background: conic-gradient(#059669 0 {{ $segOnTime }}%, #D97706 {{ $segOnTime }}% {{ $segOnTime + $segLate }}%, #0284C7 {{ $segOnTime + $segLate }}% {{ $segOnTime + $segLate + $segLeave }}%, #E2E8F0 {{ $segOnTime + $segLate + $segLeave }}% 100%)" role="img" aria-label="Present on time {{ $segOnTime }} percent, late {{ $segLate }} percent, on leave {{ $segLeave }} percent, absent {{ $segAbsent }} percent">
                            <div class="absolute inset-4 flex flex-col items-center justify-center rounded-full bg-white">
                                <span class="text-xl font-bold text-slate-900">{{ $todayStats['present'] }}</span>
                                <span class="text-center text-xs font-semibold text-slate-600">Present (incl. late)</span>
                            </div>
                        </div>
                        <ul class="space-y-2 text-sm">
                            <li class="flex items-center gap-2"><span class="h-3 w-3 rounded-full bg-emerald-600"></span><span class="text-slate-700">On time</span><strong class="ml-auto pl-4 text-slate-900">{{ $onTime }}</strong></li>
                            <li class="flex items-center gap-2"><span class="h-3 w-3 rounded-full bg-amber-600"></span><span class="text-slate-700">Late</span><strong class="ml-auto pl-4 text-slate-900">{{ $todayStats['late_count'] }}</strong></li>
                            <li class="flex items-center gap-2"><span class="h-3 w-3 rounded-full bg-sky-600"></span><span class="text-slate-700">On leave</span><strong class="ml-auto pl-4 text-slate-900">{{ $todayStats['on_leave'] }}</strong></li>
                            <li class="flex items-center gap-2"><span class="h-3 w-3 rounded-full bg-slate-300"></span><span class="text-slate-700">Absent</span><strong class="ml-auto pl-4 text-slate-900">{{ $todayStats['absent'] }}</strong></li>
                        </ul>
                    </div>
                    <p class="border-t border-slate-100 px-6 py-3 text-xs text-slate-600">Biometric {{ $todayStats['biometric'] }} &middot; Mobile {{ $todayStats['mobile'] }} &middot; CSV {{ $todayStats['csv'] }} &middot; Manual {{ $todayStats['manual'] ?? 0 }} &middot; Correction {{ $todayStats['correction'] ?? 0 }} punches today.</p>
                </section>

                {{-- P2-12: "Shifts on campus" - ALL shifts, not one
                     arbitrary first shift presented as "the" shift.
                     Late/early-out for each employee use that
                     employee's own shift (see todayStats/mySummary),
                     never a campus default. --}}
                <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-6 py-5">
                        <h3 class="text-lg font-semibold text-slate-900">Shifts on campus</h3>
                        <p class="mt-0.5 text-sm text-slate-600">{{ ($shifts ?? collect())->count() }} shift(s) configured</p>
                    </div>
                    @if(($shifts ?? collect())->isNotEmpty())
                        <dl class="space-y-4 px-6 py-5 text-sm">
                            @foreach($shifts as $s)
                            <div class="border-b border-slate-100 pb-3 last:border-b-0 last:pb-0">
                                <div class="flex justify-between gap-4"><dt class="font-semibold text-slate-900">{{ $s->name }}</dt><dd class="font-semibold text-slate-900">{{ \Carbon\Carbon::parse($s->start_time)->format('H:i') }} &ndash; {{ \Carbon\Carbon::parse($s->end_time)->format('H:i') }}</dd></div>
                                <div class="mt-1 flex justify-between gap-4"><dt class="text-slate-600">Late after</dt><dd class="font-semibold text-slate-900">
                                    @if($s->late_time)
                                        {{ \Carbon\Carbon::parse($s->late_time)->format('H:i') }}
                                    @else
                                        <span class="italic font-normal text-slate-600">-</span>
                                    @endif
                                    @if($s->grace_minutes)
                                        (+{{ $s->grace_minutes }} min grace)
                                    @endif
                                </dd></div>
                                <div class="flex justify-between gap-4"><dt class="text-slate-600">Earliest exit</dt><dd class="font-semibold text-slate-900">
                                    @if($s->min_exit_time)
                                        {{ \Carbon\Carbon::parse($s->min_exit_time)->format('H:i') }}
                                    @else
                                        <span class="italic font-normal text-slate-600">-</span>
                                    @endif
                                </dd></div>
                                <div class="flex justify-between gap-4"><dt class="text-slate-600">Night shift</dt><dd class="font-semibold text-slate-900">{{ $s->is_night_shift ? 'Yes' : 'No' }}</dd></div>
                            </div>
                            @endforeach
                        </dl>
                    @else
                        <div class="px-6 py-8 text-center">
                            <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                            </span>
                            <p class="mt-3 text-sm font-semibold text-slate-900">No shift configured yet</p>
                            <p class="mt-1 text-sm text-slate-600">Add a shift so late and early-out can be calculated.</p>
                            <a href="{{ route('shifts.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 mt-3">Add Shift</a>
                        </div>
                    @endif
                </section>

                <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                        <div>
                            <h3 class="text-lg font-semibold text-slate-900">Leave requests</h3>
                            <p class="mt-0.5 text-sm text-slate-600">{{ $pendingLeaveCount }} pending approval</p>
                        </div>
                        <a href="{{ route('leaves.index') }}" class="inline-flex min-h-11 shrink-0 items-center px-1 -mx-1 text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Review all &rarr;</a>
                    </div>
                    <ul class="divide-y divide-slate-100">
                        @forelse($pendingLeaves->take(5) as $l)
                            <li class="flex items-center justify-between gap-3 px-6 py-3 text-sm">
                                <span class="min-w-0">
                                                                        <span class="block truncate font-semibold text-slate-900">{{ $l->employee?->name }}
                                        @if(! $l->employee?->name)
                                        <span class="font-normal italic text-slate-600">Not set</span>
                                        @endif
                                    </span>
                                                                        <span class="block text-xs text-slate-600">{{ ucfirst($l->type) }} 
                                        @if($l->half_day)
                                         <span class="inline-flex items-center rounded-full bg-sky-50 px-2 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">Half Day{{ $l->half_period === 'first_half' ? ' - First half' : ($l->half_period === 'second_half' ? ' - Second half' : '') }}</span>
                                        @endif
                                         &middot; {{ \Carbon\Carbon::parse($l->from_date)->format('d M') }} &ndash; {{ \Carbon\Carbon::parse($l->to_date)->format('d M Y') }}</span>
                                </span>
                                <span class="inline-flex shrink-0 items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Pending</span>
                            </li>
                        @empty
                            <li class="px-6 py-8 text-center">
                                <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12c0 1.268-.63 2.39-1.593 3.068a3.745 3.745 0 01-1.043 3.296 3.745 3.745 0 01-3.296 1.043A3.745 3.745 0 0112 21c-1.268 0-2.39-.63-3.068-1.593a3.746 3.746 0 01-3.296-1.043 3.745 3.745 0 01-1.043-3.296A3.745 3.745 0 013 12c0-1.268.63-2.39 1.593-3.068a3.745 3.745 0 011.043-3.296 3.746 3.746 0 013.296-1.043A3.746 3.746 0 0112 3c1.268 0 2.39.63 3.068 1.593a3.746 3.746 0 013.296 1.043 3.746 3.746 0 011.043 3.296A3.745 3.745 0 0121 12z" /></svg>
                                </span>
                                <p class="mt-3 text-sm font-semibold text-slate-900">No pending requests</p>
                                <p class="mt-1 text-sm text-slate-600">New leave requests will appear here.</p>
                            </li>
                        @endforelse
                    </ul>
                    @if($pendingLeaveCount > 5)
                    <p class="border-t border-slate-100 px-6 py-3 text-xs text-slate-600">Showing 5 of {{ $pendingLeaveCount }} pending.</p>
                    @endif
                    <p class="border-t border-slate-100 px-6 py-3 text-xs text-slate-600">{{ $onLeaveToday->count() }} staff on approved leave today.</p>
                </section>
            </div>

            {{-- 3. NEEDS ATTENTION (Keka heads-up pattern) --}}
            @if($pendingLeaveCount > 0 || $noPunchToday->count() > 0)
                <section class="rounded-xl border border-slate-200 border-l-4 border-l-amber-500 bg-white px-6 py-5 shadow-sm">
                    <h3 class="text-lg font-semibold text-slate-900">Needs attention</h3>
                    <ul class="mt-2 space-y-1 text-sm text-slate-700">
                        @if($pendingLeaveCount > 0)
                            <li><strong>{{ $pendingLeaveCount }}</strong> leave request(s) waiting for approval - <a href="{{ route('leaves.index') }}" class="inline-flex min-h-6 items-center py-0.5 font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded">Review leaves &rarr;</a></li>
                        @endif
                        @if($noPunchToday->count() > 0)
                                                        <li><strong>{{ $noPunchToday->count() }}</strong> employee(s) have no punch today and are not on leave: {{ $noPunchToday->take(5)->map(fn ($e) => $e->name)->join(', ') }}
                                @if($noPunchToday->count() > 5)
                                 and {{ $noPunchToday->count() - 5 }} more.
                                @endif
                                 - <a href="{{ route('employees.index') }}" class="inline-flex min-h-6 items-center py-0.5 font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded">View employees &rarr;</a></li>
                        @endif
                    </ul>
                </section>
            @else
                <section class="rounded-xl border border-slate-200 bg-white px-6 py-5 shadow-sm">
                    <div class="flex items-start gap-4">
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/20">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" /></svg>
                        </span>
                        <div>
                            <h3 class="text-lg font-semibold text-slate-900">Needs attention</h3>
                            <p class="mt-1 text-sm text-slate-600">All clear - no pending leave requests and no unexplained missing punches today.</p>
                        </div>
                    </div>
                </section>
            @endif

            {{-- 3a-1. AWAITING FINAL APPROVAL (two-step approval, 2026-12-04,
                 P0-2): leaves the Department Head already approved. A
                 SEPARATE queue, never mixed into the pending Leave
                 requests above. Final Approve consumes the balance days;
                 Reject is final and consumes nothing. --}}
            <section class="overflow-hidden rounded-xl border border-sky-200 bg-white shadow-sm">
                <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                    <div>
                        <h3 class="text-lg font-semibold text-slate-900">Awaiting final approval</h3>
                        <p class="mt-0.5 text-sm text-slate-600">{{ $headApprovedLeaveCount ?? 0 }} leave request(s) already approved by the Department Head</p>
                    </div>
                    <a href="{{ route('leaves.index', ['status' => 'head_approved']) }}" class="inline-flex min-h-11 shrink-0 items-center px-1 -mx-1 text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">All awaiting &rarr;</a>
                </div>
                <ul class="divide-y divide-slate-100">
                    @forelse($headApprovedLeaves ?? [] as $l)
                        <li class="px-6 py-4">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div class="min-w-0">
                                                                        <p class="text-sm font-semibold text-slate-900">{{ $l->employee?->name }}
                                        @if(! $l->employee?->name)
                                        <span class="font-normal italic text-slate-600">Not set</span>
                                        @endif
                                         <span class="font-normal text-slate-600">({{ $l->employee?->employee_id }}
                                        @if(! $l->employee?->employee_id)
                                        <span class="font-normal italic text-slate-600">Not set</span>
                                        @endif
                                         &middot; {{ $l->employee?->department?->name }}
                                        @if(! $l->employee?->department?->name)
                                        <span class="font-normal italic text-slate-600">Not set</span>
                                        @endif
                                        )</span></p>
                                                                        <p class="mt-0.5 text-sm text-slate-600">{{ ucfirst($l->type) }} 
                                        @if($l->half_day)
                                         <span class="inline-flex items-center rounded-full bg-sky-50 px-2 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">Half Day{{ $l->half_period === 'first_half' ? ' - First half' : ($l->half_period === 'second_half' ? ' - Second half' : '') }}</span>
                                        @endif
                                         &middot; {{ \Carbon\Carbon::parse($l->from_date)->format('d M Y') }} &ndash; {{ \Carbon\Carbon::parse($l->to_date)->format('d M Y') }} &middot; Head approved by {{ $l->decidedBy?->name }}
                                        @if(! $l->decidedBy?->name)
                                        <span class="italic text-slate-600">Not set</span>
                                        @endif
                                        @if($l->decided_at)
                                         {{ \Carbon\Carbon::parse($l->decided_at)->format('d M Y, h:i A') }}
                                        @endif
                                    </p>
                                </div>
                                <span class="inline-flex shrink-0 items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">Head approved - awaiting HR</span>
                            </div>
                            {{-- Self-decision via $actorEmployeeId (controller: linked id, else email-matched employee) - the raw users.employee_id is 0 for an unlinked login, so an email-linked approver was shown Final Approve on their own leave. --}}
                            @if((int) ($actorEmployeeId ?? (auth()->user()->employee_id ?? 0)) === (int) $l->employee_id)
                            <p class="mt-3 text-sm text-slate-600">Your own request - another approver decides it.</p>
                            @else
                            {{-- B6: ek hi "Decision note" field dono buttons ke liye - pehle Approve aur Reject ke alag-alag boxes thay, ek mein likha note doosra button dabane par kho jata tha. Ab ek form hai: Approve dabao to final-approve route, Reject dabao to reject route (formaction). Reject ke liye note server par lazmi hai, is liye input par required nahi - Approve khaali note se bhi chal jata hai. --}}
                            <div class="mt-3">
                                <form method="POST" action="{{ route('leaves.final-approve', $l) }}" class="flex flex-wrap items-end gap-2">
                                    @csrf
                                    <div>
                                        <label for="decision-note-{{ $l->id }}" class="block text-xs font-semibold text-slate-700">Decision note</label>
                                        <input id="decision-note-{{ $l->id }}" type="text" name="decision_note" placeholder="Note (optional - required for rejection)" aria-label="Decision note" class="mt-1 w-full rounded-lg border-slate-400 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600 sm:w-56 min-h-11" @error('decision_note') aria-invalid="true" aria-describedby="decision-note-{{ $l->id }}-error" @enderror>
                                        <x-input-error id="decision-note-{{ $l->id }}-error" :messages="$errors->get('decision_note')" class="mt-1 w-full" />
                                    </div>
                                    <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">Final Approve</button>
                                    <x-danger-button formaction="{{ route('leaves.reject', $l) }}">Reject</x-danger-button>
                                </form>
                            </div>
                            @endif
                        </li>
                    @empty
                        <li class="px-6 py-8 text-center">
                            <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12c0 1.268-.63 2.39-1.593 3.068a3.745 3.745 0 01-1.043 3.296 3.745 3.745 0 01-3.296 1.043A3.745 3.745 0 0112 21c-1.268 0-2.39-.63-3.068-1.593a3.746 3.746 0 01-3.296-1.043 3.745 3.745 0 01-1.043-3.296A3.745 3.745 0 013 12c0-1.268.63-2.39 1.593-3.068a3.745 3.745 0 011.043-3.296 3.746 3.746 0 013.296-1.043A3.746 3.746 0 0112 3c1.268 0 2.39.63 3.068 1.593a3.746 3.746 0 013.296 1.043 3.746 3.746 0 011.043 3.296A3.745 3.745 0 0121 12z" /></svg>
                            </span>
                            <p class="mt-3 text-sm font-semibold text-slate-900">No leaves awaiting final approval</p>
                            <p class="mt-1 text-sm text-slate-600">Head-approved leaves will appear here.</p>
                        </li>
                    @endforelse
                </ul>
                <p class="border-t border-slate-100 px-6 py-3 text-xs text-slate-600">Final approval uses the balance days.</p>
            </section>

            {{-- 3a. EXCEPTIONS QUEUE (Round 4, Market gaps - Admin + HR
                 only; department managers never see this view. Every row
                 is built from records already on file - no invented
                 numbers - and links to the record it came from. --}}
            @php $exceptions = $exceptions ?? ['items' => collect(), 'total' => 0]; @endphp
            <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                    <div>
                        <h3 class="text-lg font-semibold text-slate-900">Exceptions queue - today</h3>
                                                <p class="mt-0.5 text-sm text-slate-600">
                            @if($exceptions['total'] > 0)
                            {{ $exceptions['total'] }} item(s) need attention today.
                            @else
                             Nothing exceptional today.
                            @endif
                        </p>
                    </div>
                    <a href="{{ route('punches.index', ['date' => $today->toDateString()]) }}" class="inline-flex min-h-11 shrink-0 items-center px-1 -mx-1 text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Today&rsquo;s punches &rarr;</a>
                </div>
                <ul class="divide-y divide-slate-100">
                    @forelse($exceptions['items'] as $ex)
                        <li class="flex items-center justify-between gap-3 px-6 py-3 text-sm">
                            <span class="min-w-0">
                                                                <span class="block truncate font-semibold text-slate-900">{{ $ex['employee']?->name }}
                                    @if(! $ex['employee']?->name)
                                    <span class="font-normal italic text-slate-600">Not set</span>
                                    @endif
                                     <span class="font-normal text-slate-600">({{ $ex['employee']?->employee_id }}
                                    @if(! $ex['employee']?->employee_id)
                                    <span class="italic text-slate-600">Not set</span>
                                    @endif
                                    )</span></span>
                                <span class="block text-xs text-slate-600">{{ $ex['detail'] }}</span>
                            </span>
                            <span class="flex shrink-0 items-center gap-2">
                                @if(in_array($ex['type'], ['Late', 'Missing Out', 'Pending leave', 'Low balance'], true))
                                    <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">{{ $ex['type'] }}</span>
                                    @elseif($ex['type'] === 'Punch correction')
                                    <span class="inline-flex items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">{{ $ex['type'] }}</span>
                                    @else
                                    <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-300">{{ $ex['type'] }}</span>
                                    @endif
                                <a href="{{ $ex['url'] }}" class="inline-flex min-h-11 items-center px-1 -mx-1 font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">View &rarr;</a>
                            </span>
                        </li>
                    @empty
                        <li class="px-6 py-8 text-center">
                            <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12c0 1.268-.63 2.39-1.593 3.068a3.745 3.745 0 01-1.043 3.296 3.745 3.745 0 01-3.296 1.043A3.745 3.745 0 0112 21c-1.268 0-2.39-.63-3.068-1.593a3.746 3.746 0 01-3.296-1.043 3.745 3.745 0 01-1.043-3.296A3.745 3.745 0 013 12c0-1.268.63-2.39 1.593-3.068a3.745 3.745 0 011.043-3.296 3.746 3.746 0 013.296-1.043A3.746 3.746 0 0112 3c1.268 0 2.39.63 3.068 1.593a3.746 3.746 0 013.296 1.043 3.746 3.746 0 011.043 3.296A3.745 3.745 0 0121 12z" /></svg>
                            </span>
                            <p class="mt-3 text-sm font-semibold text-slate-900">No exceptions today</p>
                            <p class="mt-1 text-sm text-slate-600">Nobody is late, missing a check-out, or waiting on a decision.</p>
                        </li>
                    @endforelse
                </ul>
                @if($exceptions['total'] > $exceptions['items']->count())
                    <p class="border-t border-slate-100 px-6 py-3 text-xs text-slate-600">Showing the first {{ $exceptions['items']->count() }} of {{ $exceptions['total'] }} exceptions.</p>
                @endif
            </section>

            {{-- 3b. ON LEAVE TODAY (Round 3, Market: the HR dashboard's
                 "On leave today" block, copied onto the admin dashboard
                 - the admin page only showed the count, never the names.
                 Same $onLeaveToday the controller already passes.) --}}
            <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-5">
                    <h3 class="text-lg font-semibold text-slate-900">On leave today</h3>
                    <p class="mt-0.5 text-sm text-slate-600">{{ $onLeaveToday->count() }} staff on approved leave</p>
                </div>
                <ul class="divide-y divide-slate-100">
                    @forelse($onLeaveToday as $l)
                        <li class="flex items-center justify-between gap-3 px-6 py-3 text-sm">
                            <span class="min-w-0">
                                                                <span class="block truncate font-semibold text-slate-900">{{ $l->employee?->name }}
                                    @if(! $l->employee?->name)
                                    <span class="font-normal italic text-slate-600">Not set</span>
                                    @endif
                                </span>
                                                                <span class="block text-xs text-slate-600">{{ ucfirst($l->type) }} 
                                    @if($l->half_day)
                                     <span class="inline-flex items-center rounded-full bg-sky-50 px-2 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">Half Day{{ $l->half_period === 'first_half' ? ' - First half' : ($l->half_period === 'second_half' ? ' - Second half' : '') }}</span>
                                    @endif
                                     &middot; until {{ \Carbon\Carbon::parse($l->to_date)->format('d M Y') }}</span>
                            </span>
                            <span class="inline-flex shrink-0 items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">On leave</span>
                        </li>
                    @empty
                        <li class="px-6 py-8 text-center">
                            <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" /></svg>
                            </span>
                            <p class="mt-3 text-sm font-semibold text-slate-900">Nobody on leave today</p>
                            <p class="mt-1 text-sm text-slate-600">Approved leave covering today will be listed here.</p>
                        </li>
                    @endforelse
                </ul>
            </section>

            {{-- 4. WHO IS IN NOW + LATEST PUNCHES (BioTime real-time pattern) --}}
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                        <div>
                            <h3 class="text-lg font-semibold text-slate-900">Who is in now</h3>
                            <p class="mt-0.5 text-sm text-slate-600">{{ $inNow->count() }} in the building, from today&rsquo;s punches</p>
                        </div>
                        <a href="{{ route('punches.index') }}" class="inline-flex min-h-11 shrink-0 items-center px-1 -mx-1 text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">All punches &rarr;</a>
                    </div>
                    <ul class="divide-y divide-slate-100">
                        @forelse($inNow as $pp)
                            <li class="flex items-center gap-3 px-6 py-3">
                                <x-profile-photo :photo="$pp->employee?->photoUrl()" :name="$pp->employee?->name ?? $pp->employee_id" size="h-9 w-9" />
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-semibold text-slate-900">{{ $pp->employee?->name ?? ('ID ' . $pp->employee_id) }}</span>
                                                                        <span class="block truncate text-xs text-slate-600">{{ $pp->employee?->department?->name }}
                                        @if(! $pp->employee?->department?->name)
                                        <span class="italic text-slate-600">Not set</span>
                                        @endif
                                    </span>
                                </span>
                                <span class="shrink-0 text-right">
                                                                        <span class="block text-sm font-semibold text-slate-900">
                                        @if($pp->punch_time)
                                        In {{ \Carbon\Carbon::parse($pp->punch_time)->format('h:i A') }}
                                        @else
                                        <span class="font-normal italic text-slate-600">Not yet</span>
                                        @endif
                                    </span>
                                    <span class="block text-xs text-slate-600">{{ $pp->punch_time ? \Carbon\Carbon::parse($pp->punch_time)->diffForHumans() : '' }}</span>
                                </span>
                            </li>
                        @empty
                            <li class="px-6 py-8 text-center">
                                <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" /></svg>
                                </span>
                                <p class="mt-3 text-sm font-semibold text-slate-900">Nobody is in yet</p>
                                <p class="mt-1 text-sm text-slate-600">The first check-in of the day will appear here.</p>
                            </li>
                        @endforelse
                    </ul>
                </section>

                <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                        <div>
                            <h3 class="text-lg font-semibold text-slate-900">Latest punches</h3>
                            <p class="mt-0.5 text-sm text-slate-600">Most recent check-ins and check-outs</p>
                        </div>
                        <a href="{{ route('punches.index') }}" class="inline-flex min-h-11 shrink-0 items-center px-1 -mx-1 text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">View all &rarr;</a>
                    </div>
                    <ul class="divide-y divide-slate-100">
                        @forelse($punches as $p)
                            <li class="flex items-center gap-3 px-6 py-3 text-sm">
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate font-semibold text-slate-900">{{ $p->employee?->name ?? ('ID ' . $p->employee_id) }}</span>
                                                                        <span class="block text-xs text-slate-600">
                                        @if($p->punch_time)
                                        {{ \Carbon\Carbon::parse($p->punch_time)->format('d M Y, h:i A') }}
                                        @else
                                        <span class="italic text-slate-600">Not yet</span>
                                        @endif
                                         &middot; {{ $p->sourceLabel() }}</span>
                                </span>
                                @if($p->punch_type === 'in')
                                    <span class="inline-flex shrink-0 items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">In</span>
                                @else
                                    <span class="inline-flex shrink-0 items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Out</span>
                                @endif
                            </li>
                        @empty
                            <li class="px-6 py-8 text-center">
                                <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                </span>
                                <p class="mt-3 text-sm font-semibold text-slate-900">No punches yet</p>
                                <p class="mt-1 text-sm text-slate-600">Punches from the biometric device will appear here.</p>
                                <a href="{{ route('punches.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 mt-3">Open Attendance</a>
                            </li>
                        @endforelse
                    </ul>
                </section>
            </div>

            {{-- 5. TREND + DEPARTMENTS (BambooHR pattern) --}}
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-6 py-5">
                        <h3 class="text-lg font-semibold text-slate-900">Last 7 days</h3>
                        <p class="mt-0.5 text-sm text-slate-600">Punches per day</p>
                    </div>
                    <div class="flex items-end gap-3 px-6 pb-2 pt-6" style="height: 170px">
                        @foreach($weekByDate as $date => $day)
                            @php
                                $isToday = $date === $today->toDateString();
                                $barH = $day['total'] ? max(8, round($day['total'] / $maxDay * 110)) : 0;
                                $inH = round($barH * ($day['total'] ? $day['in'] / $day['total'] : 0));
                                $outH = $barH - $inH;
                            @endphp
                            <div class="flex flex-1 flex-col items-center gap-1.5">
                                <span class="text-xs font-bold {{ $isToday ? 'text-sky-700' : 'text-slate-700' }}">{{ $day['total'] }}</span>
                                <div class="flex w-full max-w-10 flex-col justify-end overflow-hidden rounded-t-md" style="height: {{ $barH }}px" title="In: {{ $day['in'] }}, Out: {{ $day['out'] }}">
                                    <div class="w-full bg-amber-600" style="height: {{ $outH }}px"></div>
                                    <div class="w-full bg-emerald-600" style="height: {{ $inH }}px"></div>
                                </div>
                                <span class="text-xs font-semibold {{ $isToday ? 'text-sky-700' : 'text-slate-600' }}">{{ $isToday ? 'Today' : \Carbon\Carbon::parse($date)->format('d M') }}</span>
                                <span class="text-xs text-slate-600">In {{ $day['in'] }} &middot; Out {{ $day['out'] }}</span>
                            </div>
                        @endforeach
                    </div>
                    <p class="px-6 pb-5 text-xs text-slate-600">This week: {{ $weekIn }} In &middot; {{ $weekOut }} Out punches.</p>
                </section>

                <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-6 py-5">
                        <h3 class="text-lg font-semibold text-slate-900">Employees by department</h3>
                        <p class="mt-0.5 text-sm text-slate-600">{{ $employeeCount }} active employees in total</p>
                    </div>
                    <div class="space-y-4 px-6 py-5">
                        @forelse($byDept as $deptName => $count)
                            <div>
                                <div class="flex justify-between text-sm"><span class="font-semibold text-slate-700">{{ $deptName }}</span><span class="font-bold text-slate-900">{{ $count }} ({{ round($count / max($employeeCount, 1) * 100) }}%)</span></div>
                                <div class="mt-1.5 h-2.5 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-sky-600" style="width: {{ round($count / $maxDept * 100) }}%"></div></div>
                            </div>
                        @empty
                            <div class="py-8 text-center">
                                <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" /></svg>
                                </span>
                                <p class="mt-3 text-sm font-semibold text-slate-900">No employees yet</p>
                                <p class="mt-1 text-sm text-slate-600">Add your first employee to see the department breakdown.</p>
                                <a href="{{ route('employees.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 mt-3">Add Employee</a>
                            </div>
                        @endforelse
                        <a href="{{ route('departments.index') }}" class="mt-1 inline-flex min-h-6 items-center py-0.5 text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded">Manage departments &rarr;</a>
                    </div>
                </section>
            </div>

            {{-- 6. RECENT TABLES --}}
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                        <div>
                            <h3 class="text-lg font-semibold text-slate-900">Employees</h3>
                            <p class="mt-0.5 text-sm text-slate-600">Most recent employees</p>
                        </div>
                        <a href="{{ route('employees.index') }}" class="inline-flex min-h-11 shrink-0 items-center px-1 -mx-1 text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">View all &rarr;</a>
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
                                    <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Department</th>
                                    <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Shift</th>
                                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                @forelse($employees as $e)
                                    <tr class="hover:bg-slate-50">
                                        <td class="px-4 py-4">
                                            <div class="flex items-center gap-3">
                                                <x-profile-photo :photo="$e->photoUrl()" :name="$e->name" size="h-9 w-9" />
                                                <div>
                                                    <p class="font-semibold text-slate-900">{{ $e->name }}</p>
                                                                                                        <p class="text-xs text-slate-600">ID {{ $e->employee_id }} &middot; {{ $e->designation }}
                                                        @if(! $e->designation)
                                                        <span class="italic text-slate-600">Not set</span>
                                                        @endif
                                                    </p>
                                                </div>
                                            </div>
                                        
                                    <span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">{{ $e->department?->name ?? 'No department' }} &middot; {{ $e->shift?->name ?? 'No shift' }}</span>
                                </td>
                                                                                <td class="hidden md:table-cell px-4 py-4">
                                            @if($e->department?->name)
                                            <span class="inline-flex items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">{{ $e->department->name }}</span>
                                            @else
                                            <span class="italic text-slate-600">Not set</span>
                                            @endif
                                        </td>
                                                                                <td class="hidden md:table-cell px-4 py-4 text-slate-700">
                                            @if($e->shift?->name)
                                            {{ $e->shift->name }}
                                            @else
                                            <span class="italic text-slate-600">Not set</span>
                                            @endif
                                        </td>
                                                                                <td class="px-4 py-4">
                                            @if($e->is_active)
                                            <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">Active</span>
                                            @else
                                            <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">Inactive</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="px-4 py-12 text-center">
                                            <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600">
                                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" /></svg>
                                            </span>
                                            <p class="mt-3 text-sm font-semibold text-slate-900">No employees yet</p>
                                            <p class="mt-1 text-sm text-slate-600">Add your first employee to start tracking attendance.</p>
                                            <a href="{{ route('employees.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 mt-4">Add Employee</a>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                        <div>
                            <h3 class="text-lg font-semibold text-slate-900">Leaves</h3>
                            <p class="mt-0.5 text-sm text-slate-600">Most recent leave requests</p>
                        </div>
                        <a href="{{ route('leaves.index') }}" class="inline-flex min-h-11 shrink-0 items-center px-1 -mx-1 text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">View all &rarr;</a>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-sm">
                            <thead class="bg-slate-50">
                                <tr>
                                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Employee</th>
                                    <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Type</th>
                                    <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Dates</th>
                                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                @forelse($leaves as $l)
                                    <tr class="hover:bg-slate-50">
                                        <td class="px-4 py-4">
                                                                                        <p class="font-semibold text-slate-900">{{ $l->employee?->name }}
                                                @if(! $l->employee?->name)
                                                <span class="font-normal italic text-slate-600">Not set</span>
                                                @endif
                                            </p>
                                                                                        <p class="text-xs text-slate-600">ID {{ $l->employee?->employee_id }}
                                                @if(! $l->employee?->employee_id)
                                                <span class="italic text-slate-600">Not set</span>
                                                @endif
                                            </p>
                                        
                                    <span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">{{ ucfirst($l->type) }} &middot; {{ \Carbon\Carbon::parse($l->from_date)->format('d M Y') }} - {{ \Carbon\Carbon::parse($l->to_date)->format('d M Y') }}</span>
                                </td>
                                                                                <td class="hidden md:table-cell px-4 py-4 text-slate-700">{{ ucfirst($l->type) }} 
                                            @if($l->half_day)
                                             <span class="inline-flex items-center rounded-full bg-sky-50 px-2 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">Half Day{{ $l->half_period === 'first_half' ? ' - First half' : ($l->half_period === 'second_half' ? ' - Second half' : '') }}</span>
                                            @endif
                                        </td>
                                        <td class="hidden md:table-cell px-4 py-4 text-slate-700">{{ \Carbon\Carbon::parse($l->from_date)->format('d M Y') }} &ndash; {{ \Carbon\Carbon::parse($l->to_date)->format('d M Y') }}</td>
                                        <td class="px-4 py-4">
                                            @if($l->status === 'pending')
                                                <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Pending</span>
                                            @elseif($l->status === 'approved')
                                                <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">Approved</span>
                                            @elseif($l->status === 'rejected')
                                                <span class="inline-flex items-center rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-700 ring-1 ring-inset ring-red-600/30">Rejected</span>
                                            @else
                                                <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-300">{{ ucfirst($l->status) }}</span>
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
                                            <p class="mt-1 text-sm text-slate-600">Leave requests will appear here once submitted.</p>
                                            <a href="{{ route('leaves.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 mt-4">Apply Leave</a>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            {{-- 7. FIRST-IN / LAST-OUT TODAY (HikCentral pattern) --}}
            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-5">
                    <h3 class="text-lg font-semibold text-slate-900">First-In / Last-Out - today</h3>
                    <p class="mt-0.5 text-sm text-slate-600">Per employee, today</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Employee</th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">First In</th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Last Out</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @forelse($firstLast as $row)
                                <tr class="hover:bg-slate-50">
                                                                        <td class="px-4 py-4 font-semibold text-slate-900">{{ $row['employee']?->name }}
                                        @if(! $row['employee']?->name)
                                        <span class="font-normal italic text-slate-600">Not set</span>
                                        @endif
                                         <span class="font-normal text-slate-600">({{ $row['employee']?->employee_id }}
                                        @if(! $row['employee']?->employee_id)
                                        <span class="italic text-slate-600">Not set</span>
                                        @endif
                                        )</span></td>
                                                                        <td class="px-4 py-4 text-slate-700">
                                        @if($row['first_in'])
                                        {{ \Carbon\Carbon::parse($row['first_in'])->format('h:i A') }}
                                        @else
                                        <span class="italic text-slate-600">Not yet</span>
                                        @endif
                                    </td>
                                                                        <td class="px-4 py-4 text-slate-700">
                                        @if($row['last_out'])
                                        {{ \Carbon\Carbon::parse($row['last_out'])->format('h:i A') }}
                                        @else
                                        <span class="italic text-slate-600">Not yet</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="px-4 py-12 text-center">
                                    <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600">
                                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                    </span>
                                    <p class="mt-3 text-sm font-semibold text-slate-900">No punches today yet</p>
                                    <p class="mt-1 text-sm text-slate-600">First check-ins will fill this table through the day.</p>
                                </td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            {{-- 8. DEVICES (BioTime device-status pattern - honest, no faked online state) --}}
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-5 py-4 shadow-sm">
                                <p class="text-sm text-slate-700"><strong class="font-semibold text-slate-900">{{ $deviceCount }}</strong> device(s) registered &middot; <strong class="font-semibold text-slate-900">{{ $activeDeviceCount }}</strong> active 
                    @if(($offlineDeviceCount ?? 0) > 0)
                     &middot; <strong class="font-semibold text-red-700">{{ $offlineDeviceCount }} offline</strong> 
                    @endif
                     - Live status: see the Devices page.</p>
                <a href="{{ route('devices.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">View devices &rarr;</a>
            </div>
            @if(($offlineDeviceCount ?? 0) > 0)
                <div class="rounded-xl border border-red-200 bg-red-50 px-5 py-4 shadow-sm">
                    <p class="text-sm font-semibold text-red-700">Offline right now (Admin + IT alerted once per device):</p>
                    <ul class="mt-2 list-disc pl-5 text-sm text-slate-700">
                        @foreach(($offlineDevices ?? []) as $od)
                            <li><strong class="font-semibold text-slate-900">{{ $od->name }}</strong> - last seen {{ $od->last_seen_at ? $od->last_seen_at->format('d M Y, h:i A').' ('.$od->last_seen_at->diffForHumans().')' : 'never' }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Scheduler and queue health (M-15, review 2026-12-07): existing data only - jobs table count, last backup file, last device ingestion. --}}
            <p class="rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm text-slate-700 shadow-sm">Queue: <strong class="font-semibold text-slate-900">{{ $schedulerHealth['queue_depth'] ?? 0 }} job(s) waiting</strong> - last backup {{ isset($schedulerHealth['last_backup_at']) && $schedulerHealth['last_backup_at'] ? $schedulerHealth['last_backup_at']->format('d M, h:i A') : 'never' }} - last device data {{ isset($schedulerHealth['last_ingestion_at']) && $schedulerHealth['last_ingestion_at'] ? $schedulerHealth['last_ingestion_at']->format('d M, h:i A') : 'never' }}.</p>

            <p class="pb-1 text-center text-xs text-slate-600">Figures are for today, {{ $today->format('d F Y') }}. Fingerprint templates stay on the device.</p>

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
    </script>

</x-app-layout>
