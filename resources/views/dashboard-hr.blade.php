{{--
    dashboard-hr.blade.php — v5 PROFESSIONAL (Senior team, 2026-12-03).
    HR dashboard. NEW file — the repo has no HR role and no HR view yet.

    Job (Haroon): attendance, leaves, reports/payroll view.
    HR sees: today's attendance summary, pending approvals (with
    approve/reject actions), who is on leave today, leave balances
    running low, the monthly report — plus their OWN today record.
    HR does NOT see: devices, backup/system health, departments/shifts
    management, employee create/edit/delete, other staff's private
    data beyond what approvals need. HR Fix (Team A): HR may now view
    the audit log read-only (Gate view-audit-log: admin or HR or IT).

    Same professional system as the admin dashboard: flat white cards,
    one sky-700 primary button, sky-700 text links, status colours only
    in badges, no gradients, no animations. Order follows the market:
    approvals first (Keka heads-up), then today's status (Zoho pie
    numbers), then who is off, then balances.
--}}
<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-sky-700">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
                {{-- Round 6 (Panel Round 5, Dept Manager note): the controller has
                     passed $isDepartmentManager / $managedDepartment since the
                     role was built, but this view never read them — a manager
                     saw a plain "HR Dashboard" with no sign it was scoped to
                     one department. Managers now see their department by name. --}}
                @if(($isDepartmentManager ?? false) && ($managedDepartment ?? null))
                <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">Department Dashboard</h2>
                <p class="mt-1 text-sm text-slate-500">{{ $today->format('l, d F Y') }} &middot; Your department: {{ $managedDepartment->name }} &middot; Attendance, leave approvals and reports</p>
                @else
                <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">HR Dashboard</h2>
                <p class="mt-1 text-sm text-slate-500">{{ $today->format('l, d F Y') }} &middot; Attendance, leave approvals and reports</p>
                @endif
            </div>
            @if(($isDepartmentManager ?? false) && ($managedDepartment ?? null))
            <span class="inline-flex items-center rounded-full bg-sky-50 px-3 py-1.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">Department Manager &middot; {{ $managedDepartment->name }}</span>
            @else
            <span class="inline-flex items-center rounded-full bg-sky-50 px-3 py-1.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">HR role</span>
            @endif
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            @if($noLinkedEmployee)
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                    Your account is not linked to any employee record yet — your own attendance will not show here. Ask an admin to link your account.
                </div>
            @endif

            {{-- Quick actions: one primary (the HR report), the rest secondary. --}}
            <div class="flex flex-wrap items-center gap-3">
                @can('view-reports')
                <a href="{{ route('reports.monthly', ['month' => $month]) }}" class="inline-flex items-center rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Monthly Report</a>
                @endcan
                <a href="{{ route('leaves.index') }}" class="inline-flex items-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">All Leaves</a>
                <a href="{{ route('punches.index') }}" class="inline-flex items-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Attendance</a>
                <a href="{{ route('leaves.create') }}" class="inline-flex items-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Apply Leave (own)</a>
                <a href="{{ route('punch-corrections.index') }}" class="inline-flex items-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Punch Corrections</a>
                @can('manage-leave-balances')
                <a href="{{ route('leave-balances.index') }}" class="inline-flex items-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Leave Entitlements</a>
                @endcan
                @can('manage-holidays')
                <a href="{{ route('holidays.index') }}" class="inline-flex items-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Holidays</a>
                @endcan
                @can('view-audit-log')
                <a href="{{ route('audit-logs.index') }}" class="inline-flex items-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Audit Log (read-only)</a>
                @endcan
            </div>

            {{-- 1. TODAY SUMMARY (same numbers as admin — one source of truth). --}}
            <section aria-label="Today's attendance summary">
                <div class="grid grid-cols-2 gap-4 lg:grid-cols-5">
                    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <p class="text-sm font-medium text-slate-500">Present today</p>
                        <p class="mt-1 text-3xl font-bold tracking-tight text-slate-900">{{ $todayStats['present'] }}</p>
                        <p class="mt-1 text-xs text-slate-500">of {{ $todayStats['total_active'] }} active staff</p>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <p class="text-sm font-medium text-slate-500">Late</p>
                        <p class="mt-1 text-3xl font-bold tracking-tight text-slate-900">{{ $todayStats['late_count'] }}</p>
                        <p class="mt-1 text-xs text-slate-500">after {{ $shift?->late_time ? \Carbon\Carbon::parse($shift->late_time)->format('H:i') : '—' }}</p>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <p class="text-sm font-medium text-slate-500">Early out</p>
                        <p class="mt-1 text-3xl font-bold tracking-tight text-slate-900">{{ $todayStats['early_out_count'] }}</p>
                        <p class="mt-1 text-xs text-slate-500">left before {{ $shift?->min_exit_time ? \Carbon\Carbon::parse($shift->min_exit_time)->format('H:i') : '—' }}</p>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <p class="text-sm font-medium text-slate-500">On leave</p>
                        <p class="mt-1 text-3xl font-bold tracking-tight text-slate-900">{{ $todayStats['on_leave'] }}</p>
                        <p class="mt-1 text-xs text-slate-500">approved leave today</p>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <p class="text-sm font-medium text-slate-500">Absent</p>
                        <p class="mt-1 text-3xl font-bold tracking-tight text-slate-900">{{ $todayStats['absent'] }}</p>
                        <p class="mt-1 text-xs text-slate-500">no punch, not on leave</p>
                    </div>
                </div>
            </section>

            {{-- My Today (HR person's own record — compact strip). --}}
            @if($myToday)
                <p class="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-slate-700">
                    <strong class="font-semibold text-slate-900">My today:</strong>
                    {{ $myToday['status'] }} &middot; First in {{ $myToday['first_in'] ? \Carbon\Carbon::parse($myToday['first_in'])->format('h:i A') : '—' }} &middot; Last out {{ $myToday['last_out'] ? \Carbon\Carbon::parse($myToday['last_out'])->format('h:i A') : '—' }}
                    @if($myMonth) &middot; This month: {{ $myMonth['present_days'] }} present, {{ $myMonth['late_days'] }} late, {{ $myMonth['leave_days'] }} leave day(s), {{ $myMonth['absent_days'] ?? 0 }} absent, {{ $myMonth['early_out_days'] ?? 0 }} early out, {{ $myMonth['missing_out_days'] ?? 0 }} missing check-out.@endif
                </p>
            @endif

            {{-- 2. PENDING APPROVALS (Keka heads-up: the most urgent thing first). --}}
            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                    <div>
                        <h3 class="text-base font-semibold text-slate-900">Pending approvals</h3>
                        <p class="mt-0.5 text-sm text-slate-500">{{ $pendingLeaveCount }} leave request(s) waiting for a decision</p>
                    </div>
                    <a href="{{ route('leaves.index', ['status' => 'pending']) }}" class="shrink-0 text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">All pending &rarr;</a>
                </div>
                <ul class="divide-y divide-slate-100">
                    @forelse($pendingLeaves as $l)
                        <li class="px-6 py-4">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-slate-900">{{ $l->employee?->name ?? '—' }} <span class="font-normal text-slate-500">({{ $l->employee?->employee_id ?? '—' }} &middot; {{ $l->employee?->department?->name ?? '—' }})</span></p>
                                    <p class="mt-0.5 text-sm text-slate-500">{{ ucfirst($l->type) }}@if($l->half_day) <span class="inline-flex items-center rounded-full bg-sky-50 px-2 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">Half Day</span>@endif &middot; {{ \Carbon\Carbon::parse($l->from_date)->format('d M Y') }} &ndash; {{ \Carbon\Carbon::parse($l->to_date)->format('d M Y') }}@if($l->reason) &middot; {{ $l->reason }}@endif</p>
                                </div>
                                <span class="inline-flex shrink-0 items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Pending</span>
                            </div>
                            {{-- Round 6: never show Approve/Reject on your own leave —
                                 blockSelfDecision() 403s it server-side, so the buttons
                                 only ever failed. The owner cancels instead. --}}
                            @if(auth()->user()->employee_id !== $l->employee_id)
                            <div class="mt-3 flex flex-wrap items-center gap-2">
                                <form method="POST" action="{{ route('leaves.approve', $l) }}" class="flex flex-wrap items-center gap-2">
                                    @csrf
                                    <input type="text" name="decision_note" placeholder="Note (optional)" aria-label="Approval note" class="w-56 rounded-lg border-slate-300 text-sm shadow-sm focus:border-sky-500 focus:ring-sky-500">
                                    <button type="submit" class="inline-flex items-center rounded-lg bg-sky-700 px-3.5 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Approve</button>
                                </form>
                                <form method="POST" action="{{ route('leaves.reject', $l) }}" class="flex flex-wrap items-center gap-2">
                                    @csrf
                                    <input type="text" name="decision_note" required placeholder="Rejection reason (required)" aria-label="Rejection reason" class="w-56 rounded-lg border-slate-300 text-sm shadow-sm focus:border-sky-500 focus:ring-sky-500">
                                    <button type="submit" class="inline-flex items-center rounded-lg bg-white px-3.5 py-2 text-sm font-semibold text-red-700 shadow-sm ring-1 ring-inset ring-red-300 hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Reject</button>
                                </form>
                            </div>
                            @endif
                        </li>
                    @empty
                        <li class="px-6 py-8 text-center">
                            <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-500">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12c0 1.268-.63 2.39-1.593 3.068a3.745 3.745 0 01-1.043 3.296 3.745 3.745 0 01-3.296 1.043A3.745 3.745 0 0112 21c-1.268 0-2.39-.63-3.068-1.593a3.746 3.746 0 01-3.296-1.043 3.745 3.745 0 01-1.043-3.296A3.745 3.745 0 013 12c0-1.268.63-2.39 1.593-3.068a3.745 3.745 0 011.043-3.296 3.746 3.746 0 013.296-1.043A3.746 3.746 0 0112 3c1.268 0 2.39.63 3.068 1.593a3.746 3.746 0 013.296 1.043 3.746 3.746 0 011.043 3.296A3.745 3.745 0 0121 12z" /></svg>
                            </span>
                            <p class="mt-3 text-sm font-semibold text-slate-900">No pending requests</p>
                            <p class="mt-1 text-sm text-slate-500">New leave requests will appear here for approval.</p>
                        </li>
                    @endforelse
                </ul>
                <p class="border-t border-slate-100 px-6 py-3 text-xs text-slate-500">You cannot approve your own leave — the system blocks self-approval on every route.</p>
            </section>

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                {{-- 3. ON LEAVE TODAY --}}
                <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-6 py-5">
                        <h3 class="text-base font-semibold text-slate-900">On leave today</h3>
                        <p class="mt-0.5 text-sm text-slate-500">{{ $onLeaveToday->count() }} staff on approved leave</p>
                    </div>
                    <ul class="divide-y divide-slate-100">
                        @forelse($onLeaveToday as $l)
                            <li class="flex items-center justify-between gap-3 px-6 py-3 text-sm">
                                <span class="min-w-0">
                                    <span class="block truncate font-semibold text-slate-900">{{ $l->employee?->name ?? '—' }}</span>
                                    <span class="block text-xs text-slate-500">{{ ucfirst($l->type) }} &middot; until {{ \Carbon\Carbon::parse($l->to_date)->format('d M Y') }}</span>
                                </span>
                                <span class="inline-flex shrink-0 items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700">{{ ucfirst($l->type) }}</span>
                            </li>
                        @empty
                            <li class="px-6 py-8 text-center">
                                <p class="text-sm font-semibold text-slate-900">Nobody on leave today</p>
                                <p class="mt-1 text-sm text-slate-500">Approved leave covering today will be listed here.</p>
                            </li>
                        @endforelse
                    </ul>
                </section>

                {{-- 4. BALANCES RUNNING LOW (Keka leave-balance pattern) --}}
                <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                        <div>
                            <h3 class="text-base font-semibold text-slate-900">Balances running low</h3>
                            <p class="mt-0.5 text-sm text-slate-500">Under 3 days left in any leave type ({{ $today->year }})</p>
                        </div>
                        @can('manage-leave-balances')
                        <a href="{{ route('leave-balances.index') }}" class="shrink-0 text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">All balances &rarr;</a>
                        @endcan
                    </div>
                    <ul class="divide-y divide-slate-100">
                        @forelse($lowBalances as $row)
                            <li class="flex items-center justify-between gap-3 px-6 py-3 text-sm">
                                <span class="min-w-0">
                                    <span class="block truncate font-semibold text-slate-900">{{ $row['employee']?->name ?? '—' }}</span>
                                    <span class="block text-xs text-slate-500">{{ ucfirst($row['type']) }} leave</span>
                                </span>
                                <span class="shrink-0 text-sm font-bold text-slate-900">{{ $row['remaining'] }} <span class="text-xs font-medium text-slate-500">of {{ $row['entitled'] }} left</span></span>
                            </li>
                        @empty
                            <li class="px-6 py-8 text-center">
                                <p class="text-sm font-semibold text-slate-900">No low balances</p>
                                <p class="mt-1 text-sm text-slate-500">Every employee has at least 3 days left in each leave type.</p>
                            </li>
                        @endforelse
                    </ul>
                </section>
            </div>

            {{-- 5. MY OWN BALANCE (HR person is also an employee). --}}
            <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-5">
                    <h3 class="text-base font-semibold text-slate-900">My leave balance — {{ $today->year }}</h3>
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

            @can('view-reports')
            <p class="pb-1 text-center text-xs text-slate-500">Monthly payroll figures: <a href="{{ route('reports.monthly', ['month' => $month]) }}" class="font-semibold text-sky-700 hover:text-sky-800">Monthly Report &rarr;</a> (present / late / early-out / absent / leave days per employee, CSV export available).</p>
            @endcan

        </div>
    </div>
</x-app-layout>
