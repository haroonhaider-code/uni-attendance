{{--
    dashboard-department-manager.blade.php - v7 PROFESSIONAL (Graphic Designer Expert, Senior team, 2026-12-03).
    Graphic v11.1 (2026-12-04, Haroon: look MORE): section headings text-lg (employee v10 standard),
    Graphic v11.2 (2026-12-05, dashboards audit vs My Record v11): bare "-" fallbacks replaced with italic "Not set" (record fields) / "Not yet" (punch times); My-leave-balance tiles are now actually white p-5 - same grey-on-grey gap as HR (bg-slate-50 px-4 py-4 despite the white-card claim).
    status dots on the Today tiles, My leave balance rebuilt as the employee-dashboard v10 tiles
    (progress bar + approved + % remaining).
    Department Manager dashboard. Added in v7 (Graphic v7, 2026-12-03) -
    before it, the controller (DashboardController::
    departmentManagerDashboard) reused the HR view, so a manager saw the
    title "HR Dashboard", the "HR role" pill and all-departments wording
    ("All Leaves", "of N active staff") even though every number was
    already scoped to their own department. This file gives the role its
    own identity.

    Job: one department only - its today's attendance, its pending
    leave approvals, who in it is on leave today, its low balances,
    plus the manager's OWN today record. No other department's
    employees, punches or leaves appear anywhere. An unlinked manager
    (no department assigned) sees an empty department, never all staff.

    ONE COLOUR SYSTEM (same as admin v6 - see dashboard.blade.php):
    white cards, border-slate-200, slate-900 / slate-700 / slate-600
    text (no slate-500 / slate-400 text anywhere), sky-700 primary button
    and links only, status colours only in badges, red ONLY for
    Rejected (Reject is a white button with red text, never filled red),
    #16498C eyebrow only, no #FF7A00 / #0B2A5B, no gradients,
    no animations, no indigo.

    CONTROLLER NOTE (verified 2026-12-03, HEAD c412c42b):
    DashboardController::departmentManagerDashboard() already returns
    view('dashboard-department-manager', [...]). No controller change:
    this file uses exactly the variables that method already passes:
    $today, $shift, $todayStats, $pendingLeaves, $pendingLeaveCount,
    $onLeaveToday, $lowBalances, $noLinkedEmployee, $myToday, $myMonth,
    $myBalances, $month, $managedDepartment, $isDepartmentManager.
    $isDepartmentManager is only used for the scope banner guard.
--}}

<x-app-layout>
    {{-- Dashboard polish (Haroon, 2026-12-08): neeche wali lambi lines chhoti ki gayin, koi card ya feature hataya nahi. Sirf dikhane ka text badla hai, hisaab aur route wahi hain. --}}
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
                <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">Department Dashboard</h1>
                <p class="mt-1 text-sm text-slate-600">{{ $today->format('l, d F Y') }} &middot; <span id="live-clock" data-server-time="{{ \Carbon\Carbon::now()->toIso8601String() }}">{{ \Carbon\Carbon::now()->format('h:i A') }}</span> PKT</p>
            </div>
            <span class="inline-flex items-center rounded-full bg-sky-50 px-3 py-1.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">Department Manager</span>
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            {{-- Birthday card (Haroon, 2026-12-07): only the logged-in person's own birthday, never anyone else's. --}}
            <x-birthday-card :employee="$birthdayEmployee ?? null" />

            {{-- Round 3 (Market: data-freshness stamp) - when this page was rendered and the newest punch on file. --}}
            <p class="text-sm text-slate-600">Data as of {{ isset($dataAsOf) && $dataAsOf ? \Carbon\Carbon::parse($dataAsOf)->format('d M, h:i A') : \Carbon\Carbon::now()->format('d M, h:i A') }} &middot; <a href="{{ request()->fullUrl() }}" class="font-semibold text-sky-700 hover:text-sky-800">Refresh</a> &middot; Latest punch @if(isset($latestPunchAt) && $latestPunchAt){{ \Carbon\Carbon::parse($latestPunchAt)->format('h:i A') }}
            @else<span class="italic">Not yet</span>
            @endif</p>

            @if($noLinkedEmployee ?? false)
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                    Your account is not linked to any employee record yet - your own attendance will not appear here. Please ask an admin to link your account first.
                </div>
            @endif

            {{-- Scope banner: the one thing that must never be ambiguous. --}}
            @if($isDepartmentManager ?? false)
                @if($managedDepartment)
                    <p class="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-slate-700">
                        <strong class="font-semibold text-slate-900">Showing {{ $managedDepartment->name }} only.</strong>
                    </p>
                @else
                    <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                        No department is assigned to your account yet - this dashboard is empty until an admin assigns your department.
                    </div>
                @endif
            @endif

            {{-- Quick actions: one primary (the monthly report), the rest secondary. --}}
            <div class="flex flex-wrap items-center gap-3">
                {{-- Item 32: the "Monthly Report" button was removed -
                     the view-reports gate is admin/HR only, so a manager
                     clicking it always got a 403 (and the gate wrapper
                     meant it never even rendered). Managers see their
                     department on this dashboard instead; the payroll
                     report stays admin/HR. --}}
                {{-- Graphic fix (Master Report 7): the Monthly Report
                     removal left this dashboard with NO primary button -
                     every other dashboard has exactly one sky-700 primary
                     ("one primary, rest secondary"). Leaves is the DM's
                     core workflow (the approval queue), so it is primary. --}}
                <a href="{{ route('leaves.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">Review Leaves</a>
                <a href="{{ route('punches.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">Attendance</a>
                <a href="{{ route('leaves.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">Apply Leave</a>
                <a href="{{ route('punch-corrections.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">Punch Corrections</a>
                {{-- Master Report 10: the Holidays quick action is gated
                     on view-holidays-nav now - the SAME gate as the nav
                     link - so this dashboard agrees with the navigation:
                     a Department Manager does not get a Holidays link
                     in either place (the calendar page itself stays
                     viewable by URL under view-holidays). The Leave
                     Entitlements link is gone: view-leave-balances is
                     admin/HR only, so it was dead for a DM. --}}
                @can('view-holidays-nav')
                <a href="{{ route('holidays.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">Holidays</a>
                @endcan
            </div>

            {{-- 1. TODAY SUMMARY - this department only (same numbers as the controller's scoped todayStats). --}}
            <section aria-label="Today's attendance summary for your department">
                <div class="grid grid-cols-2 gap-4 lg:grid-cols-5">
                    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <p class="flex items-center gap-2 text-sm font-medium text-slate-600"><span class="h-2 w-2 rounded-full bg-emerald-600"></span>Present today</p>
                        <p class="mt-1 text-3xl font-bold tracking-tight text-slate-900">{{ $todayStats['present'] }}</p>
                        <p class="mt-1 text-sm text-slate-600">of {{ $todayStats['total_active'] }} active in your department</p>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <p class="flex items-center gap-2 text-sm font-medium text-slate-600"><span class="h-2 w-2 rounded-full bg-amber-600"></span>Late</p>
                        <p class="mt-1 text-3xl font-bold tracking-tight text-slate-900">{{ $todayStats['late_count'] }}</p>
                        <p class="mt-1 text-sm text-slate-600">late threshold from each employee&rsquo;s own shift (+ grace)</p>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <p class="flex items-center gap-2 text-sm font-medium text-slate-600"><span class="h-2 w-2 shrink-0 rounded-full bg-white ring-2 ring-amber-600"></span>Early out</p>
                        <p class="mt-1 text-3xl font-bold tracking-tight text-slate-900">{{ $todayStats['early_out_count'] }}</p>
                        <p class="mt-1 text-sm text-slate-600">earliest exit from each employee&rsquo;s own shift</p>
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

            {{-- My Today (manager's own record - compact strip). --}}
            @if($myToday)
                <p class="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-slate-700">
                    <strong class="font-semibold text-slate-900">My today:</strong>
                    {{ $myToday['status'] }} &middot; First in @if($myToday['first_in']){{ \Carbon\Carbon::parse($myToday['first_in'])->format('h:i A') }}
                    @else<span class="italic text-slate-600">Not yet</span>
                    @endif &middot; Last out 
                    @if($myToday['last_out']){{ \Carbon\Carbon::parse($myToday['last_out'])->format('h:i A') }}
                    @else<span class="italic text-slate-600">Not yet</span>
                    @endif
                    @if($myMonth)
                     <br><span class="font-semibold text-slate-900">This month:</span> <span class="inline-flex items-center rounded-full bg-white px-2 py-0.5 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-200">{{ $myMonth['present_days'] }} present</span> <span class="inline-flex items-center rounded-full bg-white px-2 py-0.5 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-200">{{ $myMonth['late_days'] }} late</span> <span class="inline-flex items-center rounded-full bg-white px-2 py-0.5 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-200">{{ $myMonth['leave_days'] }} leave days</span> <span class="inline-flex items-center rounded-full bg-white px-2 py-0.5 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-200">{{ $myMonth['absent_days'] ?? 0 }} absent</span> <span class="inline-flex items-center rounded-full bg-white px-2 py-0.5 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-200">{{ $myMonth['early_out_days'] ?? 0 }} early out</span> <span class="inline-flex items-center rounded-full bg-white px-2 py-0.5 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-200">{{ $myMonth['missing_out_days'] ?? 0 }} missing check-out</span>@endif
                <br><a href="{{ route('punches.index') }}" class="font-semibold text-sky-700 hover:text-sky-800">My punches &rarr;</a>
                </p>
            @endif

            {{-- 2. PENDING APPROVALS - this department only. --}}
            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                    <div>
                        <h3 class="text-lg font-semibold text-slate-900">Pending approvals</h3>
                        <p class="mt-0.5 text-sm text-slate-600">{{ $pendingLeaveCount }} leave request(s) waiting for a decision</p>
                    </div>
                    <a href="{{ route('leaves.index', ['status' => 'pending']) }}" class="inline-flex min-h-11 shrink-0 items-center px-1 -mx-1 text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">All pending &rarr;</a>
                </div>
                <ul class="divide-y divide-slate-100">
                    @forelse($pendingLeaves as $l)
                        <li class="px-6 py-4">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-slate-900">{{ $l->employee?->name }}@if(! $l->employee?->name)<span class="font-normal italic text-slate-600">Not set</span>
                                    @endif
                                     <span class="font-normal text-slate-600">({{ $l->employee?->employee_id }}@if(! $l->employee?->employee_id)<span class="font-normal italic text-slate-600">Not set</span>
                                    @endif
                                     &middot; {{ $l->employee?->department?->name }}@if(! $l->employee?->department?->name)<span class="font-normal italic text-slate-600">Not set</span>
                                    @endif)</span></p>
                                    {{-- Round 7 (Panel Round 7, F-3): leave reason is health
                                         information (Item 17 policy) - shown only to
                                         admin/HR and to the leave owner; a department
                                         manager sees [redacted], exactly as on
                                         leaves/index.blade.php. --}}
                                    <p class="mt-0.5 text-sm text-slate-600">{{ ucfirst($l->type) }} @if($l->half_day)
                                     <span class="inline-flex items-center rounded-full bg-sky-50 px-2 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">Half Day{{ $l->half_period === 'first_half' ? ' - First half' : ($l->half_period === 'second_half' ? ' - Second half' : '') }}</span>@endif
                                     &middot; {{ \Carbon\Carbon::parse($l->from_date)->format('d M Y') }} &ndash; {{ \Carbon\Carbon::parse($l->to_date)->format('d M Y') }}@if($l->reason) &middot; 
                                    @if((auth()->user()->isAdmin() || auth()->user()->isHr()) || (int) ($actorEmployeeId ?? (auth()->user()->employee_id ?? 0)) === (int) $l->employee_id){{ $l->reason }}
                                    @else [redacted] 
                                    @endif 
                                    @endif</p>
                                </div>
                                <span class="inline-flex shrink-0 items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Pending</span>
                            </div>
                            {{-- Round 3 (Team 3 P1): the Approve/Reject buttons were
                                 shown on your OWN leave too - the server 403s a
                                 self-decision, so they only ever failed. Your own
                                 request shows a note instead; another approver
                                 decides it. --}}
                            {{-- Self-decision via $actorEmployeeId (controller: linked id, else email-matched employee) - the raw users.employee_id is 0 for an unlinked login, so an email-linked approver was shown Approve on their own leave. --}}
                            @if((int) ($actorEmployeeId ?? (auth()->user()->employee_id ?? 0)) === (int) $l->employee_id)
                            <p class="mt-3 text-sm text-slate-600">Your own request - another approver decides it.</p>
                            @else
                            {{-- Ek hi "Decision note" field dono buttons ke liye, admin/HR dashboard jaisa - pehle Approve aur Reject ke alag boxes thay, ek mein likha note doosra button dabane par kho jata tha. Yeh sirf note share karta hai, approval ka route ya server validation nahi badalta: Reject par note server par lazmi hai, is liye input par required nahi. --}}
                            <div class="mt-3">
                                <form method="POST" action="{{ route('leaves.approve', $l) }}" class="flex flex-wrap items-end gap-2">
                                    @csrf
                                    <div>
                                        <label for="decision-note-{{ $l->id }}" class="block text-xs font-semibold text-slate-700">Decision note</label>
                                        <input id="decision-note-{{ $l->id }}" type="text" name="decision_note" placeholder="Note (optional - required for rejection)" aria-label="Decision note" class="mt-1 w-full rounded-lg border-slate-400 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600 sm:w-56 min-h-11" @error('decision_note') aria-invalid="true" aria-describedby="decision-note-{{ $l->id }}-error" @enderror>
                                        <x-input-error id="decision-note-{{ $l->id }}-error" :messages="$errors->get('decision_note')" class="mt-1 w-full" />
                                    </div>
                                    <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">Approve</button>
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
                            <p class="mt-3 text-sm font-semibold text-slate-900">No pending requests</p>
                            <p class="mt-1 text-sm text-slate-600">New leave requests from your department will appear here for approval.</p>
                        </li>
                    @endforelse
                </ul>
            </section>

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                {{-- 3. ON LEAVE TODAY - this department only. --}}
                <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-6 py-5">
                        <h3 class="text-lg font-semibold text-slate-900">On leave today</h3>
                        <p class="mt-0.5 text-sm text-slate-600">{{ $onLeaveToday->count() }} staff on approved leave</p>
                    </div>
                    <ul class="divide-y divide-slate-100">
                        @forelse($onLeaveToday as $l)
                            <li class="flex items-center justify-between gap-3 px-6 py-3 text-sm">
                                <span class="min-w-0">
                                    <span class="block truncate font-semibold text-slate-900">{{ $l->employee?->name }}@if(! $l->employee?->name)<span class="font-normal italic text-slate-600">Not set</span>
                                    @endif</span>
                                    <span class="block text-xs text-slate-600">{{ ucfirst($l->type) }} @if($l->half_day)
                                     <span class="inline-flex items-center rounded-full bg-sky-50 px-2 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">Half Day{{ $l->half_period === 'first_half' ? ' - First half' : ($l->half_period === 'second_half' ? ' - Second half' : '') }}</span>@endif &middot; until {{ \Carbon\Carbon::parse($l->to_date)->format('d M Y') }}</span>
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

                {{-- 4. BALANCES RUNNING LOW - this department only. --}}
                <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                        <div>
                            <h3 class="text-lg font-semibold text-slate-900">Balances running low</h3>
                            <p class="mt-0.5 text-sm text-slate-600">Under 3 days left in any leave type ({{ $today->year }})</p>
                        </div>
                        {{-- Master Report 10: the "All balances" link was gated on view-leave-balances, which is admin/HR only - dead for a Department Manager, so it is removed here (the DM sees only their own balance in §5 below). --}}
                    </div>
                    <ul class="divide-y divide-slate-100">
                        @forelse($lowBalances as $row)
                            <li class="flex items-center justify-between gap-3 px-6 py-3 text-sm">
                                <span class="min-w-0">
                                    @if($row['employee'])
                                    <a href="{{ route('employees.show', $row['employee']) }}" class="block truncate font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">{{ $row['employee']->name }}</a>
                                    @else
                                    <span class="block truncate font-semibold text-slate-900"><span class="font-normal italic text-slate-600">Not set</span></span>
                                    @endif
                                    <span class="block text-xs text-slate-600">{{ ucfirst($row['type']) }} leave</span>
                                </span>
                                <span class="shrink-0 text-sm font-bold text-slate-900">{{ $row['remaining'] }} <span class="text-xs font-medium text-slate-600">days of {{ $row['entitled'] }} left</span></span>
                            </li>
                        @empty
                            <li class="px-6 py-8 text-center">
                                <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12c0 1.268-.63 2.39-1.593 3.068a3.745 3.745 0 01-1.043 3.296 3.745 3.745 0 01-3.296 1.043A3.745 3.745 0 0112 21c-1.268 0-2.39-.63-3.068-1.593a3.746 3.746 0 01-3.296-1.043 3.745 3.745 0 01-1.043-3.296A3.745 3.745 0 013 12c0-1.268.63-2.39 1.593-3.068a3.745 3.745 0 011.043-3.296 3.746 3.746 0 013.296-1.043A3.746 3.746 0 0112 3c1.268 0 2.39.63 3.068 1.593a3.746 3.746 0 013.296 1.043 3.746 3.746 0 011.043 3.296A3.745 3.745 0 0121 12z" /></svg>
                                </span>
                                <p class="mt-3 text-sm font-semibold text-slate-900">No low balances</p>
                                <p class="mt-1 text-sm text-slate-600">Everyone in your department has at least 3 days left in each leave type.</p>
                            </li>
                        @endforelse
                    </ul>
                </section>
            </div>

            {{-- 5. MY OWN BALANCE (manager is also an employee).
                 Master Report 7 (Team 3 P1-7): gated on $myEmployee - an
                 unlinked login used to see 0/0/0 for every type. --}}
            @if($myEmployee)
            <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-5">
                    <h3 class="text-lg font-semibold text-slate-900">My leave balance - {{ $today->year }}</h3>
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
                        <div class="rounded-xl bg-white px-5 py-5 ring-1 ring-inset ring-slate-200">
                            <div class="flex items-baseline justify-between gap-2">
                                <p class="text-xs font-semibold uppercase tracking-wider text-slate-600">{{ $label }} Leaves</p>
                                <p class="text-xs font-semibold text-sky-700">{{ $fmt($approved) }} days used</p>
                            </div>
                            <p class="mt-1 text-3xl font-bold tracking-tight text-slate-900">{{ $fmt($remaining) }} <span class="text-base font-semibold text-slate-600">days left</span></p>
                            <div class="mt-3 h-2 overflow-hidden rounded-full bg-slate-200" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="Remaining {{ $label }} leaves"><div class="h-full rounded-full bg-sky-600" style="width: {{ $pct }}%"></div></div>
                            <p class="mt-2 text-sm text-slate-600">of {{ $fmt($entitled) }} entitled this year &middot; {{ $pct }}% remaining</p>
                        </div>
                    @endforeach
                </div>
            </section>
            @endif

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
    </script>

</x-app-layout>
