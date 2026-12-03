<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-sky-600">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
                <h2 class="mt-1 font-semibold text-2xl text-slate-900 leading-tight">
                    Uni Attendance Dashboard
                </h2>
                <p class="mt-1 text-sm text-slate-500">Live biometric check-in &amp; check-out for staff and faculty &mdash; Computing Labs, CFD Campus.</p>
            </div>
            <a href="{{ route('punches.index') }}" class="inline-flex items-center gap-2 rounded-xl bg-sky-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-700 hover:shadow focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12c0 1.268-.63 2.39-1.593 3.068a3.745 3.745 0 01-1.043 3.296 3.745 3.745 0 01-3.296 1.043A3.745 3.745 0 0112 21c-1.268 0-2.39-.63-3.068-1.593a3.746 3.746 0 01-3.296-1.043 3.745 3.745 0 01-1.043-3.296A3.745 3.745 0 013 12c0-1.268.63-2.39 1.593-3.068a3.745 3.745 0 011.043-3.296 3.746 3.746 0 013.296-1.043A3.746 3.746 0 0112 3c1.268 0 2.39.63 3.068 1.593a3.746 3.746 0 013.296 1.043 3.746 3.746 0 011.043 3.296A3.745 3.745 0 0121 12z" /></svg>
                Open Attendance
            </a>
        </div>
    </x-slot>

    @php
        // --- Derived data: Live Wall / snapshot use TODAY's punches only
        // ($todayPunches, date-scoped in the controller over ALL employees),
        // and the counts come from $todayStats — no take(10) derivation.
        $latestByEmployee = [];
        foreach ($todayPunches as $pp) { if (!isset($latestByEmployee[$pp->employee_id])) { $latestByEmployee[$pp->employee_id] = $pp; } }
        $inNow = collect($latestByEmployee)->filter(fn($pp) => $pp->punch_type === 'in');
        $inCount = $todayStats['in_count'];
        $outCount = $todayStats['out_count'];
        $bioCount = $todayStats['biometric'];
        $mobCount = $todayStats['mobile'];
        $csvCount = $todayStats['csv'];
        $pendingLeaves = $leaves->where('status', 'pending');
        $noPunchYet = $noPunchToday;
        $byDept = $employees->groupBy(fn($e) => $e->department?->name ?? 'No department');
        $maxDept = $byDept->map->count()->max() ?: 1;
        $byDate = $weekPunches->groupBy(fn($pp) => \Carbon\Carbon::parse($pp->punch_time)->format('Y-m-d'))->sortKeys();
        $maxDay = $byDate->map->count()->max() ?: 1;
        $firstLast = [];
        foreach ($todayPunches as $pp) {
            $k = $pp->employee_id;
            if (!isset($firstLast[$k])) { $firstLast[$k] = ['in' => null, 'out' => null, 'name' => $pp->employee?->name]; }
            if ($pp->punch_type === 'in' && !$firstLast[$k]['in']) { $firstLast[$k]['in'] = $pp->punch_time; }
            if ($pp->punch_type === 'out') { $firstLast[$k]['out'] = $pp->punch_time; }
        }
        $totalShown = max($inCount + $outCount, 1);
        // Shift timeline: from the Shift record, falling back to the
        // seeded Faculty Shift times only if no shift exists.
        $tlStart = $shifts?->start_time ?? '09:00';
        $tlLate = $shifts?->late_time ?? '10:00';
        $tlMinExit = $shifts?->min_exit_time ?? '14:00';
        $tlEnd = $shifts?->end_time ?? '17:00';
        $tlShiftName = $shifts?->name ?? 'Faculty Shift';
        $tlLatePct = 12.5;
        try {
            $sMin = \Carbon\Carbon::parse($tlStart)->hour * 60 + \Carbon\Carbon::parse($tlStart)->minute;
            $eMin = \Carbon\Carbon::parse($tlEnd)->hour * 60 + \Carbon\Carbon::parse($tlEnd)->minute;
            $lMin = \Carbon\Carbon::parse($tlLate)->hour * 60 + \Carbon\Carbon::parse($tlLate)->minute;
            if ($eMin > $sMin) { $tlLatePct = round(($lMin - $sMin) / ($eMin - $sMin) * 100, 1); }
        } catch (\Exception $e) { $tlLatePct = 12.5; }
    @endphp

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            @if (session('status'))
                <div class="bg-sky-50 border border-sky-200 text-sky-700 px-4 py-3 rounded-xl">
                    {{ session('status') }}
                </div>
            @endif

            @if (session('success'))
                <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl">
                    {{ session('success') }}
                </div>
            @endif

            @if (session('error'))
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl">
                    {{ session('error') }}
                </div>
            @endif

            {{-- Today at a glance --}}
            <div class="flex flex-wrap items-center gap-x-6 gap-y-2 rounded-xl border border-sky-100 bg-gradient-to-r from-sky-50 via-white to-sky-50 px-5 py-3.5 shadow-sm">
                <span class="inline-flex items-center gap-2 text-sm font-semibold text-slate-900">
                    <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-sky-600 text-white">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" /></svg>
                    </span>
                    Today at a glance
                </span>
                <span class="text-sm text-slate-600">{{ \Carbon\Carbon::now()->format('l, d F Y') }}</span>
                <span class="hidden h-4 w-px bg-slate-200 sm:block"></span>
                <span class="text-sm text-slate-600"><strong class="font-semibold text-slate-900">{{ $employeeCount }}</strong> employees</span>
                <span class="text-sm text-slate-600"><strong class="font-semibold text-slate-900">{{ $deviceCount }}</strong> devices</span>
                <span class="text-sm text-slate-600"><strong class="font-semibold text-slate-900">{{ $punchCount }}</strong> punches recorded</span>
                <span class="text-sm text-slate-600"><strong class="font-semibold text-slate-900">{{ $leaveCount }}</strong> leave requests</span>
            </div>

            {{-- My Today (Panel Round 1, P3 #1): the logged-in user's own record first. --}}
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
                    <p class="mt-2 text-sm text-slate-600">This month: <strong class="text-slate-900">{{ $myMonth['present_days'] }}</strong> present day(s), <strong class="text-slate-900">{{ $myMonth['late_days'] }}</strong> late day(s).</p>
                    <a href="{{ route('punches.index') }}" class="mt-3 inline-flex items-center text-sm font-semibold text-sky-600 hover:text-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">My punches &rarr;</a>
                </section>
            @endif

            {{-- Quick actions (v3, market idea: greytHR self-service hub / Keka heads-up actions) --}}
            <div class="flex flex-wrap items-center gap-3">
                <span class="text-sm font-semibold text-slate-700">Quick actions:</span>
                <a href="{{ route('employees.create') }}" class="inline-flex items-center gap-1.5 rounded-lg bg-sky-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">+ Add Employee</a>
                <a href="{{ route('devices.create') }}" class="inline-flex items-center gap-1.5 rounded-lg bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">+ Add Device</a>
                <a href="{{ route('leaves.create') }}" class="inline-flex items-center gap-1.5 rounded-lg bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Apply Leave</a>
                <a href="{{ route('punches.index') }}" class="inline-flex items-center gap-1.5 rounded-lg bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Open Attendance</a>
            </div>

            {{-- KPI cards (v2, unchanged) --}}
            <div class="grid grid-cols-2 gap-4 lg:grid-cols-3">
                <a href="{{ route('employees.index') }}" aria-label="View all employees" class="group block rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition duration-200 hover:-translate-y-0.5 hover:border-sky-300 hover:shadow-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">
                    <div class="flex items-start justify-between gap-3">
                        <span class="inline-flex h-11 w-11 items-center justify-center rounded-xl bg-gradient-to-br from-sky-500 to-[#16498C] text-white shadow-sm">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" /></svg>
                        </span>
                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-slate-500">Total</span>
                    </div>
                    <p class="mt-4 text-4xl font-bold tracking-tight text-slate-900">{{ $employeeCount }}</p>
                    <p class="mt-1 text-sm font-semibold text-slate-700">Employees</p>
                    <p class="mt-0.5 text-xs text-slate-500">Staff &amp; faculty on record</p>
                    <p class="mt-3 inline-flex items-center text-sm font-semibold text-sky-600 group-hover:text-sky-700">View all <span aria-hidden="true" class="ml-1 transition group-hover:translate-x-0.5">&rarr;</span></p>
                </a>
                <a href="{{ route('departments.index') }}" aria-label="View all departments" class="group block rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition duration-200 hover:-translate-y-0.5 hover:border-sky-300 hover:shadow-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">
                    <div class="flex items-start justify-between gap-3">
                        <span class="inline-flex h-11 w-11 items-center justify-center rounded-xl bg-gradient-to-br from-[#0093DD] to-[#16498C] text-white shadow-sm">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21M6.75 6.75h.75m-.75 3h.75m-.75 3h.75m3-6h.75m-.75 3h.75m-.75 3h.75M6.75 21v-3.375c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21M3 3h12m-.75 4.5H21m-3.75 3.75h.008v.008h-.008v-.008zm0 3h.008v.008h-.008v-.008zm0 3h.008v.008h-.008v-.008z" /></svg>
                        </span>
                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-slate-500">Total</span>
                    </div>
                    <p class="mt-4 text-4xl font-bold tracking-tight text-slate-900">{{ $departmentCount }}</p>
                    <p class="mt-1 text-sm font-semibold text-slate-700">Departments</p>
                    <p class="mt-0.5 text-xs text-slate-500">Active departments</p>
                    <p class="mt-3 inline-flex items-center text-sm font-semibold text-sky-600 group-hover:text-sky-700">View all <span aria-hidden="true" class="ml-1 transition group-hover:translate-x-0.5">&rarr;</span></p>
                </a>
                <a href="{{ route('shifts.index') }}" aria-label="View all shifts" class="group block rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition duration-200 hover:-translate-y-0.5 hover:border-sky-300 hover:shadow-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">
                    <div class="flex items-start justify-between gap-3">
                        <span class="inline-flex h-11 w-11 items-center justify-center rounded-xl bg-gradient-to-br from-amber-400 to-amber-600 text-white shadow-sm">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                        </span>
                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-slate-500">Total</span>
                    </div>
                    <p class="mt-4 text-4xl font-bold tracking-tight text-slate-900">{{ $shiftCount }}</p>
                    <p class="mt-1 text-sm font-semibold text-slate-700">Shifts</p>
                    <p class="mt-0.5 text-xs text-slate-500">Faculty Shift 09:00 &ndash; 17:00</p>
                    <p class="mt-3 inline-flex items-center text-sm font-semibold text-sky-600 group-hover:text-sky-700">View all <span aria-hidden="true" class="ml-1 transition group-hover:translate-x-0.5">&rarr;</span></p>
                </a>
                <a href="{{ route('devices.index') }}" aria-label="View all devices" class="group block rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition duration-200 hover:-translate-y-0.5 hover:border-sky-300 hover:shadow-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">
                    <div class="flex items-start justify-between gap-3">
                        <span class="inline-flex h-11 w-11 items-center justify-center rounded-xl bg-gradient-to-br from-slate-600 to-slate-900 text-white shadow-sm">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17.25v1.007a3 3 0 01-.879 2.122L7.5 21h9l-.621-.621A3 3 0 0115 18.257V17.25m6-12V15a2.25 2.25 0 01-2.25 2.25H5.25A2.25 2.25 0 013 15V5.25m18 0A2.25 2.25 0 0018.75 3H5.25A2.25 2.25 0 003 5.25m18 0V12a2.25 2.25 0 01-2.25 2.25H5.25A2.25 2.25 0 013 12V5.25" /></svg>
                        </span>
                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-slate-500">Total</span>
                    </div>
                    <p class="mt-4 text-4xl font-bold tracking-tight text-slate-900">{{ $deviceCount }}</p>
                    <p class="mt-1 text-sm font-semibold text-slate-700">Devices</p>
                    <p class="mt-0.5 text-xs text-slate-500">Biometric machines on LAN</p>
                    <p class="mt-3 inline-flex items-center text-sm font-semibold text-sky-600 group-hover:text-sky-700">View all <span aria-hidden="true" class="ml-1 transition group-hover:translate-x-0.5">&rarr;</span></p>
                </a>
                <a href="{{ route('punches.index') }}" aria-label="View all punches" class="group block rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition duration-200 hover:-translate-y-0.5 hover:border-sky-300 hover:shadow-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">
                    <div class="flex items-start justify-between gap-3">
                        <span class="inline-flex h-11 w-11 items-center justify-center rounded-xl bg-gradient-to-br from-emerald-500 to-[#048C34] text-white shadow-sm">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12c0 1.268-.63 2.39-1.593 3.068a3.745 3.745 0 01-1.043 3.296 3.745 3.745 0 01-3.296 1.043A3.745 3.745 0 0112 21c-1.268 0-2.39-.63-3.068-1.593a3.746 3.746 0 01-3.296-1.043 3.745 3.745 0 01-1.043-3.296A3.745 3.745 0 013 12c0-1.268.63-2.39 1.593-3.068a3.745 3.745 0 011.043-3.296 3.746 3.746 0 013.296-1.043A3.746 3.746 0 0112 3c1.268 0 2.39.63 3.068 1.593a3.746 3.746 0 013.296 1.043 3.746 3.746 0 011.043 3.296A3.745 3.745 0 0121 12z" /></svg>
                        </span>
                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-slate-500">Total</span>
                    </div>
                    <p class="mt-4 text-4xl font-bold tracking-tight text-slate-900">{{ $punchCount }}</p>
                    <p class="mt-1 text-sm font-semibold text-slate-700">Punches</p>
                    <p class="mt-0.5 text-xs text-slate-500">Check-ins &amp; check-outs recorded</p>
                    <p class="mt-3 inline-flex items-center text-sm font-semibold text-sky-600 group-hover:text-sky-700">View all <span aria-hidden="true" class="ml-1 transition group-hover:translate-x-0.5">&rarr;</span></p>
                </a>
                <a href="{{ route('leaves.index') }}" aria-label="View all leaves" class="group block rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition duration-200 hover:-translate-y-0.5 hover:border-sky-300 hover:shadow-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">
                    <div class="flex items-start justify-between gap-3">
                        <span class="inline-flex h-11 w-11 items-center justify-center rounded-xl bg-gradient-to-br from-sky-400 to-sky-600 text-white shadow-sm">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" /></svg>
                        </span>
                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-slate-500">Total</span>
                    </div>
                    <p class="mt-4 text-4xl font-bold tracking-tight text-slate-900">{{ $leaveCount }}</p>
                    <p class="mt-1 text-sm font-semibold text-slate-700">Leaves</p>
                    <p class="mt-0.5 text-xs text-slate-500">Requests on record</p>
                    <p class="mt-3 inline-flex items-center text-sm font-semibold text-sky-600 group-hover:text-sky-700">View all <span aria-hidden="true" class="ml-1 transition group-hover:translate-x-0.5">&rarr;</span></p>
                </a>
            </div>

            {{-- v3: Live Wall + Today snapshot + Shift timeline (market: BioTime live punches, Zoho daily status pie, BioTime shift) --}}
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                {{-- Live Wall: who is in now, from latest punch per employee --}}
                <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-6 py-5">
                        <h3 class="flex items-center gap-2 text-base font-semibold text-slate-900"><span class="relative flex h-2.5 w-2.5"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"></span><span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-emerald-500"></span></span>Live Wall &mdash; Who is in now</h3>
                        <p class="mt-0.5 text-sm text-slate-500">{{ $inNow->count() }} in now, today</p>
                    </div>
                    <div class="space-y-3 px-6 py-5">
                        @forelse($inNow as $pp)
                            <div class="flex items-center gap-3">
                                <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-emerald-500 to-[#048C34] text-xs font-bold text-white">{{ strtoupper(substr($pp->employee?->name ?? $pp->employee_id, 0, 1)) }}{{ strtoupper(substr(strstr($pp->employee?->name ?? '', ' ') ?: '', 1, 1)) }}</span>
                                <span class="min-w-0 flex-1">
                                    <p class="truncate font-semibold text-slate-900">{{ $pp->employee?->name ?? 'ID ' . $pp->employee_id }}</p>
                                    <p class="text-xs text-slate-600">ID {{ $pp->employee_id }} · In at {{ $pp->punch_time ? \Carbon\Carbon::parse($pp->punch_time)->format('h:i A') : '—' }}</p>
                                </span>
                                <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700">In</span>
                            </div>
                        @empty
                            <div class="py-6 text-center">
                                <p class="text-sm font-semibold text-slate-900">Nobody is in right now</p>
                                <p class="mt-1 text-sm text-slate-600">No one has punched in today yet. Punches appear here as the day starts.</p>
                            </div>
                        @endforelse
                    </div>
                </section>

                {{-- Today snapshot: In vs Out + biometric vs mobile --}}
                <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-6 py-5">
                        <h3 class="text-base font-semibold text-slate-900">Today&rsquo;s snapshot</h3>
                        <p class="mt-0.5 text-sm text-slate-500">Today — all employees ({{ $todayStats['present'] }} present, {{ $todayStats['late_count'] }} late, {{ $todayStats['on_leave'] }} on leave, {{ $todayStats['absent'] }} absent)</p>
                    </div>
                    <div class="space-y-4 px-6 py-5">
                        <div>
                            <div class="flex justify-between text-sm"><span class="font-semibold text-emerald-700">In &middot; {{ $inCount }}</span><span class="font-semibold text-amber-700">Out &middot; {{ $outCount }}</span></div>
                            <div class="mt-2 flex h-3 overflow-hidden rounded-full bg-slate-100" role="img" aria-label="In {{ $inCount }}, Out {{ $outCount }} today" title="In {{ $inCount }} · Out {{ $outCount }}">
                                <div class="bg-emerald-500" style="width: {{ round($inCount / $totalShown * 100) }}%" title="In: {{ $inCount }}"></div>
                                <div class="bg-amber-400" style="width: {{ round($outCount / $totalShown * 100) }}%" title="Out: {{ $outCount }}"></div>
                            </div>
                        </div>
                        <div class="space-y-2 text-sm">
                            <p class="flex justify-between"><span class="text-slate-600">Present today</span><strong class="text-slate-900">{{ $todayStats['present'] }}</strong></p>
                            <p class="flex justify-between"><span class="text-slate-600">Late today</span><strong class="text-slate-900">{{ $todayStats['late_count'] }}</strong></p>
                            <p class="flex justify-between"><span class="text-slate-600">On leave today</span><strong class="text-slate-900">{{ $todayStats['on_leave'] }}</strong></p>
                            <p class="flex justify-between"><span class="text-slate-600">Absent today</span><strong class="text-slate-900">{{ $todayStats['absent'] }}</strong></p>
                            <p class="flex justify-between"><span class="text-slate-600">Biometric punches</span><strong class="text-slate-900">{{ $bioCount }}</strong></p>
                            <p class="flex justify-between"><span class="text-slate-600">Mobile punches</span><strong class="text-slate-900">{{ $mobCount }}</strong></p>
                            <p class="flex justify-between"><span class="text-slate-600">CSV import</span><strong class="text-slate-900">{{ $csvCount }}</strong></p>
                        </div>
                    </div>
                </section>

                {{-- Shift timeline: Faculty Shift --}}
                <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-6 py-5">
                        <h3 class="text-base font-semibold text-slate-900">{{ $tlShiftName }} timeline</h3>
                        <p class="mt-0.5 text-sm text-slate-500">{{ $tlStart }} &ndash; {{ $tlEnd }}, Computing Labs</p>
                    </div>
                    <div class="px-6 py-5">
                        <div class="relative h-2 rounded-full bg-slate-100" role="img" aria-label="Shift {{ $tlStart }} to {{ $tlEnd }}, late after {{ $tlLate }}" title="Late after {{ $tlLate }}">
                            <div class="absolute inset-y-0 left-0 rounded-full bg-gradient-to-r from-sky-500 to-[#16498C]" style="width: 100%"></div>
                            <span class="absolute -top-1 h-4 w-4 -translate-x-1/2 rounded-full border-2 border-white bg-amber-500 shadow" style="left: {{ $tlLatePct }}%" title="Late after {{ $tlLate }}"></span>
                        </div>
                        <div class="mt-3 grid grid-cols-4 gap-2 text-center text-xs">
                            <div><p class="font-bold text-slate-900">{{ $tlStart }}</p><p class="text-slate-600">Start</p></div>
                            <div><p class="font-bold text-amber-600">{{ $tlLate }}</p><p class="text-slate-600">Late after</p></div>
                            <div><p class="font-bold text-slate-900">{{ $tlMinExit }}</p><p class="text-slate-600">Min exit</p></div>
                            <div><p class="font-bold text-slate-900">{{ $tlEnd }}</p><p class="text-slate-600">End</p></div>
                        </div>
                        <p class="mt-4 rounded-lg bg-sky-50 px-3 py-2 text-xs text-sky-700">Late after {{ $tlLate }}, minimum exit {{ $tlMinExit }}. Grace + late rules are set per shift.</p>
                    </div>
                </section>
            </div>

            {{-- v3: Needs attention (market: Keka heads-ups, BioTime pending requests) --}}
            @if($pendingLeaves->count() > 0 || $noPunchYet->count() > 0)
            <section class="rounded-2xl border border-amber-200 border-l-4 border-l-amber-500 bg-amber-50/60 px-6 py-5 shadow-sm">
                <h3 class="text-base font-semibold text-slate-900">Needs attention</h3>
                <ul class="mt-2 space-y-1 text-sm text-slate-700">
                    @if($pendingLeaves->count() > 0)
                        <li><strong>{{ $pendingLeaves->count() }}</strong> leave request(s) waiting for approval — <a href="{{ route('leaves.index') }}" class="font-semibold text-sky-600 hover:text-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Review leaves &rarr;</a></li>
                    @endif
                    @if($noPunchYet->count() > 0)
                        <li><strong>{{ $noPunchYet->count() }}</strong> employee(s) in this list have no punch yet — <a href="{{ route('employees.index') }}" class="font-semibold text-sky-600 hover:text-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">View employees &rarr;</a></li>
                    @endif
                </ul>
            </section>
            @endif

            {{-- v3: 7-day activity + department comparison (market: BambooHR trends) --}}
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-6 py-5">
                        <h3 class="text-base font-semibold text-slate-900">Punch activity</h3>
                        <p class="mt-0.5 text-sm text-slate-500">Punches per day, last 7 days</p>
                    </div>
                    <div class="flex items-end gap-2 px-6 py-5" style="height: 140px">
                        @forelse($byDate as $date => $dayPunches)
                            <div class="flex flex-1 flex-col items-center gap-1">
                                <span class="text-xs font-semibold text-slate-700">{{ $dayPunches->count() }}</span>
                                <div class="w-full max-w-10 rounded-t-md bg-gradient-to-t from-sky-600 to-sky-400" style="height: {{ max(8, round($dayPunches->count() / $maxDay * 90)) }}px"></div>
                                <span class="text-[11px] text-slate-500">{{ \Carbon\Carbon::parse($date)->format('d M') }}</span>
                            </div>
                        @empty
                            <div class="py-8 text-center">
                                <p class="text-sm font-semibold text-slate-900">No punches in the last 7 days</p>
                                <p class="mt-1 text-sm text-slate-600">Activity will appear here once punches are recorded.</p>
                            </div>
                        @endforelse
                    </div>
                </section>
                <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-6 py-5">
                        <h3 class="text-base font-semibold text-slate-900">Employees by department</h3>
                        <p class="mt-0.5 text-sm text-slate-500">From employees shown on this page</p>
                    </div>
                    <div class="space-y-3 px-6 py-5">
                        @forelse($byDept as $deptName => $deptEmployees)
                            <div>
                                <div class="flex justify-between text-sm"><span class="font-semibold text-slate-700">{{ $deptName }}</span><span class="text-slate-500">{{ $deptEmployees->count() }}</span></div>
                                <div class="mt-1 h-2.5 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-gradient-to-r from-[#0093DD] to-[#16498C]" style="width: {{ round($deptEmployees->count() / $maxDept * 100) }}%"></div></div>
                            </div>
                        @empty
                            <div class="py-6 text-center">
                                <p class="text-sm font-semibold text-slate-900">No employees yet</p>
                                <p class="mt-1 text-sm text-slate-600">Add your first employee to start tracking attendance.</p>
                                <a href="{{ route('employees.create') }}" class="mt-4 inline-flex items-center rounded-lg bg-sky-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Add Employee</a>
                            </div>
                        @endforelse
                    </div>
                </section>
            </div>

            {{-- Device status strip (honest: no fake online/offline — market: BioTime/HikCentral device status) --}}
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-5 py-3.5 shadow-sm">
                <p class="text-sm text-slate-600"><strong class="font-semibold text-slate-900">{{ $deviceCount }}</strong> device(s) registered — ZKTeco K40 Pro (TCP 4370) and other brands.</p>
                <a href="{{ route('devices.index') }}" class="text-sm font-semibold text-sky-600 hover:text-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Check device status &rarr;</a>
            </div>

            {{-- Main content: Employees + Leaves (v2, unchanged) --}}
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                        <div class="flex items-center gap-3">
                            <span class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-sky-50 text-sky-600">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" /></svg>
                            </span>
                            <div>
                                <h3 class="text-base font-semibold text-slate-900">Employees</h3>
                                <p class="mt-0.5 text-sm text-slate-500">Most recent employees</p>
                            </div>
                        </div>
                        <a href="{{ route('employees.index') }}" class="shrink-0 text-sm font-semibold text-sky-600 hover:text-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">View all <span aria-hidden="true">&rarr;</span></a>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-sm">
                            <thead class="bg-slate-50">
                                <tr>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Employee</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Designation</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Department</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Shift</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Campus</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                @forelse($employees as $e)
                                    <tr class="transition hover:bg-sky-50/50">
                                        <td class="whitespace-nowrap px-6 py-4">
                                            <div class="flex items-center gap-3">
                                                <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-sky-500 to-[#16498C] text-xs font-bold text-white">{{ strtoupper(substr($e->name, 0, 1)) }}{{ strtoupper(substr(strstr($e->name, ' ') ?: '', 1, 1)) }}</span>
                                                <span>
                                                    <p class="font-semibold text-slate-900">{{ $e->name }}</p>
                                                    <p class="text-xs text-slate-500">ID {{ $e->employee_id }}
                                                        @if($e->is_active)
                                                            <span class="ml-1 inline-flex items-center rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700">Active</span>
                                                        @else
                                                            <span class="ml-1 inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-500">Inactive</span>
                                                        @endif
                                                    </p>
                                                </span>
                                            </div>
                                        </td>
                                        <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $e->designation ?? '—' }}</td>
                                        <td class="whitespace-nowrap px-6 py-4">
                                            @if($e->department?->name)
                                                <span class="inline-flex items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700">{{ $e->department->name }}</span>
                                            @else
                                                <span class="text-slate-600">—</span>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $e->shift?->name ?? '—' }}</td>
                                        <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $e->campus }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="px-6 py-12 text-center">
                                            <p class="mt-3 text-sm font-semibold text-slate-900">No employees yet</p>
                                            <p class="mt-1 text-sm text-slate-500">Add your first employee to start tracking attendance.</p>
                                            <a href="{{ route('employees.create') }}" class="mt-4 inline-flex items-center rounded-lg bg-sky-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Add Employee</a>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                        <div class="flex items-center gap-3">
                            <span class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-sky-50 text-sky-600">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" /></svg>
                            </span>
                            <div>
                                <h3 class="text-base font-semibold text-slate-900">Leaves</h3>
                                <p class="mt-0.5 text-sm text-slate-500">Most recent leave requests</p>
                            </div>
                        </div>
                        <a href="{{ route('leaves.index') }}" class="shrink-0 text-sm font-semibold text-sky-600 hover:text-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">View all <span aria-hidden="true">&rarr;</span></a>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-sm">
                            <thead class="bg-slate-50">
                                <tr>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Employee</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Type</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Dates</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                @forelse($leaves as $l)
                                    <tr class="transition hover:bg-sky-50/50">
                                        <td class="whitespace-nowrap px-6 py-4">
                                            <p class="font-semibold text-slate-900">{{ $l->employee?->name ?? '—' }}</p>
                                            <p class="text-xs text-slate-500">ID {{ $l->employee?->employee_id ?? '—' }}</p>
                                        </td>
                                        <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ ucfirst($l->type) }}</td>
                                        <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ \Carbon\Carbon::parse($l->from_date)->format('d M Y') }} &ndash; {{ \Carbon\Carbon::parse($l->to_date)->format('d M Y') }}</td>
                                        <td class="whitespace-nowrap px-6 py-4">
                                            @if($l->status === 'pending')
                                                <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30"><span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>Pending</span>
                                            @elseif($l->status === 'approved')
                                                <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30"><span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>Approved</span>
                                            @elseif($l->status === 'rejected')
                                                <span class="inline-flex items-center gap-1.5 rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-700 ring-1 ring-inset ring-red-600/30"><span class="h-1.5 w-1.5 rounded-full bg-red-500"></span>Rejected</span>
                                            @else
                                                <span class="text-slate-600">{{ $l->status }}</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="px-6 py-12 text-center">
                                            <p class="mt-3 text-sm font-semibold text-slate-900">No leaves yet</p>
                                            <p class="mt-1 text-sm text-slate-500">Leave requests will appear here once submitted.</p>
                                            <a href="{{ route('leaves.create') }}" class="mt-4 inline-flex items-center rounded-lg bg-sky-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Apply Leave</a>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>

                {{-- Recent Punches (v2, unchanged) --}}
                <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm lg:col-span-2">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                        <div class="flex items-center gap-3">
                            <span class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12c0 1.268-.63 2.39-1.593 3.068a3.745 3.745 0 01-1.043 3.296 3.745 3.745 0 01-3.296 1.043A3.745 3.745 0 0112 21c-1.268 0-2.39-.63-3.068-1.593a3.746 3.746 0 01-3.296-1.043 3.745 3.745 0 01-1.043-3.296A3.745 3.745 0 013 12c0-1.268.63-2.39 1.593-3.068a3.745 3.745 0 011.043-3.296 3.746 3.746 0 013.296-1.043A3.746 3.746 0 0112 3c1.268 0 2.39.63 3.068 1.593a3.746 3.746 0 013.296 1.043 3.746 3.746 0 011.043 3.296A3.745 3.745 0 0121 12z" /></svg>
                            </span>
                            <div>
                                <h3 class="text-base font-semibold text-slate-900">Recent Punches</h3>
                                <p class="mt-0.5 text-sm text-slate-500">Latest check-ins &amp; check-outs from biometric devices</p>
                            </div>
                        </div>
                        <a href="{{ route('punches.index') }}" class="shrink-0 text-sm font-semibold text-sky-600 hover:text-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">View all <span aria-hidden="true">&rarr;</span></a>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-sm">
                            <thead class="bg-slate-50">
                                <tr>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Employee</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Type</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Punch Time</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Source</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Device Serial</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                @forelse($punches as $p)
                                    <tr class="transition hover:bg-sky-50/50">
                                        <td class="whitespace-nowrap px-6 py-4">
                                            <p class="font-semibold text-slate-900">{{ $p->employee?->name ?? '—' }}</p>
                                            <p class="text-xs text-slate-600">ID {{ $p->employee_id }}</p>
                                        </td>
                                        <td class="whitespace-nowrap px-6 py-4">
                                            @if($p->punch_type === 'in')
                                                <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30"><span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>In</span>
                                            @elseif($p->punch_type === 'out')
                                                <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30"><span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>Out</span>
                                            @else
                                                <span class="text-slate-600">{{ $p->punch_type }}</span>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $p->punch_time ? \Carbon\Carbon::parse($p->punch_time)->format('d M Y, h:i A') : '—' }}</td>
                                        <td class="whitespace-nowrap px-6 py-4">
                                            @if($p->source === 'biometric')
                                                <span class="inline-flex items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700">Biometric</span>
                                            @elseif($p->source === 'mobile')
                                                <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">Mobile</span>
                                            @elseif($p->source === 'csv_import')
                                                <span class="inline-flex items-center rounded-full bg-white px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-200">CSV Import</span>
                                            @else
                                                <span class="text-slate-600">{{ $p->source }}</span>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $p->device_serial ?? '—' }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="px-6 py-12 text-center">
                                            <p class="mt-3 text-sm font-semibold text-slate-900">No punches yet</p>
                                            <p class="mt-1 text-sm text-slate-500">Machine se punch aate hi yahan dikhega.</p>
                                            <a href="{{ route('punches.index') }}" class="mt-4 inline-flex items-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Open Attendance</a>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            {{-- v3: First-In / Last-Out per employee (market: HikCentral First & Last Access) --}}
            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-5">
                    <h3 class="text-base font-semibold text-slate-900">First-In / Last-Out</h3>
                    <p class="mt-0.5 text-sm text-slate-500">Per employee, from punches shown — first In and last Out of the day</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Employee</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">First In</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Last Out</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @forelse($firstLast as $empId => $fl)
                                <tr class="transition hover:bg-sky-50/50">
                                    <td class="whitespace-nowrap px-6 py-4">
                                        <p class="font-semibold text-slate-900">{{ $fl['name'] ?? '—' }}</p>
                                        <p class="text-xs text-slate-600">ID {{ $empId }}</p>
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $fl['in'] ? \Carbon\Carbon::parse($fl['in'])->format('d M Y, h:i A') : '—' }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $fl['out'] ? \Carbon\Carbon::parse($fl['out'])->format('d M Y, h:i A') : '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="px-6 py-12 text-center">
                                    <p class="text-sm font-semibold text-slate-900">No punches today yet</p>
                                    <p class="mt-1 text-sm text-slate-600">First-in / last-out times will appear here once punches are recorded today.</p>
                                </td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <p class="pb-2 text-center text-xs text-slate-600">Each section shows up to 10 recent records. Open a section to see the full list.</p>
            <p class="pb-2 text-center text-xs text-slate-600">Fingerprint template stays on the device &mdash; the server stores ID + time only.</p>

        </div>
    </div>
</x-app-layout>
