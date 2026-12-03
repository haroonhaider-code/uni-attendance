<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-sky-600">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
                <h2 class="mt-1 font-semibold text-2xl text-slate-900 leading-tight">Uni Attendance Dashboard</h2>
            </div>
            <span class="inline-flex items-center gap-2 rounded-full bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/20">
                <span class="relative flex h-2 w-2"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"></span><span class="relative inline-flex h-2 w-2 rounded-full bg-emerald-500"></span></span>
                Live &middot; Local on-premise
            </span>
        </div>
    </x-slot>

    @php
        // --- v4 derived data: ONLY from the records already passed to this view. ---
        // No new queries, no invented numbers. Labels below say "from records shown".
        $now = \Carbon\Carbon::now();
        $hour = (int) $now->format('H');
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
        $firstName = strtok(auth()->user()?->name ?? 'Haroon', ' ');
        $todayKey = $now->format('Y-m-d');
        $latestByEmployee = [];
        foreach ($punches as $pp) { if (!isset($latestByEmployee[$pp->employee_id])) { $latestByEmployee[$pp->employee_id] = $pp; } }
        $inNow = collect($latestByEmployee)->filter(fn($pp) => $pp->punch_type === 'in');
        $inCount = $punches->where('punch_type', 'in')->count();
        $outCount = $punches->where('punch_type', 'out')->count();
        $bioCount = $punches->where('source', 'biometric')->count();
        $mobCount = $punches->where('source', 'mobile')->count();
        $csvCount = $punches->where('source', 'csv_import')->count();
        $pendingLeaves = $leaves->where('status', 'pending');
        $approvedLeaves = $leaves->where('status', 'approved');
        $rejectedLeaves = $leaves->where('status', 'rejected');
        $punchedIds = collect($latestByEmployee)->keys()->all();
        $noPunchYet = $employees->filter(fn($e) => !in_array($e->employee_id, $punchedIds));
        $empById = $employees->keyBy('employee_id');
        $byDept = $employees->groupBy(fn($e) => $e->department?->name ?? 'No department');
        $maxDept = $byDept->map->count()->max() ?: 1;
        $byDate = $punches->groupBy(fn($pp) => \Carbon\Carbon::parse($pp->punch_time)->format('Y-m-d'))->sortKeys();
        $maxDay = $byDate->map->count()->max() ?: 1;
        $last7 = $byDate->take(-7);
        $todayPunches = $punches->filter(fn($pp) => \Carbon\Carbon::parse($pp->punch_time)->format('Y-m-d') === $todayKey);
        $todayIn = $todayPunches->where('punch_type', 'in')->count();
        $todayOut = $todayPunches->where('punch_type', 'out')->count();
        $firstLast = [];
        foreach ($punches as $pp) {
            $k = $pp->employee_id;
            if (!isset($firstLast[$k])) { $firstLast[$k] = ['in' => null, 'out' => null]; }
            if ($pp->punch_type === 'in' && !$firstLast[$k]['in']) { $firstLast[$k]['in'] = $pp->punch_time; }
            if ($pp->punch_type === 'out') { $firstLast[$k]['out'] = $pp->punch_time; }
        }
        $totalShown = max($punches->count(), 1);
        $inPct = round($inCount / $totalShown * 100);
        $outPct = round($outCount / $totalShown * 100);
        // Shift progress: Faculty Shift 09:00 (540) -> 17:00 (1020).
        $nowMinutes = $hour * 60 + (int) $now->format('i');
        $shiftPct = max(0, min(100, round(($nowMinutes - 540) / 480 * 100)));
        $shiftStatus = $nowMinutes < 540 ? 'Shift starts at 09:00 — good time for a coffee.' : ($nowMinutes < 600 ? 'On-time window — check-ins before 10:00 are on time.' : ($nowMinutes < 840 ? 'Late window — check-ins now count as late.' : ($nowMinutes < 1020 ? 'Minimum exit passed — staff can check out from 14:00.' : 'Shift ended at 17:00 — see you tomorrow.')));
    @endphp

    <style>
        @keyframes fadeUp { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        @keyframes floaty { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-6px); } }
        @keyframes shimmer { 0% { background-position: 0% 50%; } 50% { background-position: 100% 50%; } 100% { background-position: 0% 50%; } }
        .fade-up { animation: fadeUp .5s ease both; }
        .fade-up-1 { animation: fadeUp .5s .08s ease both; }
        .fade-up-2 { animation: fadeUp .5s .16s ease both; }
        .fade-up-3 { animation: fadeUp .5s .24s ease both; }
        .floaty { animation: floaty 4s ease-in-out infinite; }
        .hero-gradient { background: linear-gradient(120deg, #0093DD, #0284C7 35%, #16498C 80%, #0E3A6E 100%); background-size: 200% 200%; animation: shimmer 12s ease infinite; }
        .kpi-card { transition: transform .2s ease, box-shadow .2s ease, border-color .2s ease; }
        .kpi-card:hover { transform: translateY(-4px); box-shadow: 0 16px 32px -12px rgba(2, 132, 199, .35); border-color: #7DD3FC; }
        .chart-bar { transition: height .4s ease, filter .2s ease; }
        .chart-bar:hover { filter: brightness(1.15); }
    </style>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            {{-- HERO: greeting strip --}}
            <section class="hero-gradient relative overflow-hidden rounded-3xl px-6 py-7 text-white shadow-lg sm:px-8 fade-up">
                <div class="pointer-events-none absolute -right-10 -top-16 h-56 w-56 rounded-full bg-white/10"></div>
                <div class="pointer-events-none absolute -bottom-20 right-32 h-48 w-48 rounded-full bg-[#F2B705]/20"></div>
                <div class="relative flex flex-wrap items-center gap-5">
                    <img src="{{ asset('images/fast-nuces-logo.png') }}" alt="FAST NUCES logo" width="72" height="72" style="width:72px;height:72px;object-fit:contain;display:block;flex-shrink:0" class="floaty h-[72px] w-[72px] rounded-full bg-white/95 p-1.5 shadow-md" />
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-bold uppercase tracking-[0.2em] text-sky-100">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
                        <h1 class="mt-1 text-2xl font-extrabold tracking-tight sm:text-3xl">{{ $greeting }}, {{ $firstName }}!</h1>
                        <p class="mt-1 text-sm text-sky-100">{{ $now->format('l, d F Y') }} &middot; Computing Labs &middot; Faculty Shift 09:00 &ndash; 17:00</p>
                    </div>
                    <div class="rounded-2xl bg-white/10 px-4 py-3 text-center ring-1 ring-white/20 backdrop-blur">
                        <p class="text-[11px] font-semibold uppercase tracking-widest text-sky-100">Right now</p>
                        <p class="text-2xl font-bold tabular-nums"><span id="live-clock">{{ $now->format('h:i:s A') }}</span></p>
                        <p class="text-xs text-sky-100">Pakistan Time &middot; Asia/Karachi</p>
                    </div>
                </div>
                <div class="relative mt-5 flex flex-wrap gap-2">
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3 py-1.5 text-xs font-semibold ring-1 ring-white/25"><span class="h-2 w-2 rounded-full bg-emerald-400"></span>{{ $inNow->count() }} in now (from latest punches shown)</span>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3 py-1.5 text-xs font-semibold ring-1 ring-white/25">{{ $todayIn }} check-ins today &middot; {{ $todayOut }} check-outs (records shown)</span>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-[#F2B705]/25 px-3 py-1.5 text-xs font-semibold ring-1 ring-white/25">{{ $pendingLeaves->count() }} leave(s) waiting for approval</span>
                </div>
            </section>

            {{-- Quick actions: big friendly buttons --}}
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 fade-up-1">
                <a href="{{ route('employees.create') }}" class="group flex items-center gap-3 rounded-2xl bg-gradient-to-br from-sky-500 to-[#16498C] px-4 py-4 text-white shadow-md transition hover:-translate-y-0.5 hover:shadow-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">
                    <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white/20 text-lg font-bold">+</span>
                    <span><span class="block text-sm font-bold">Add Employee</span><span class="block text-xs text-sky-100">New staff &amp; faculty</span></span>
                </a>
                <a href="{{ route('devices.create') }}" class="group flex items-center gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-4 shadow-sm transition hover:-translate-y-0.5 hover:border-sky-300 hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">
                    <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-lg font-bold text-slate-700">+</span>
                    <span><span class="block text-sm font-bold text-slate-900">Add Device</span><span class="block text-xs text-slate-500">ZKTeco / Hikvision / more</span></span>
                </a>
                <a href="{{ route('leaves.create') }}" class="group flex items-center gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-4 shadow-sm transition hover:-translate-y-0.5 hover:border-sky-300 hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">
                    <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-lg font-bold text-amber-700">&#10003;</span>
                    <span><span class="block text-sm font-bold text-slate-900">Apply Leave</span><span class="block text-xs text-slate-500">Casual, earned or sick</span></span>
                </a>
                <a href="{{ route('punches.index') }}" class="group flex items-center gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-4 shadow-sm transition hover:-translate-y-0.5 hover:border-sky-300 hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">
                    <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-100 text-lg font-bold text-emerald-700">&#8635;</span>
                    <span><span class="block text-sm font-bold text-slate-900">Open Attendance</span><span class="block text-xs text-slate-500">Punches &amp; corrections</span></span>
                </a>
            </div>

            {{-- KPI cards that feel alive --}}
            <div class="grid grid-cols-2 gap-4 lg:grid-cols-3 fade-up-2">
                <a href="{{ route('employees.index') }}" aria-label="View all employees" class="kpi-card group block rounded-2xl border border-slate-200 bg-white p-5 shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">
                    <div class="flex items-start justify-between gap-3">
                        <span class="inline-flex h-11 w-11 items-center justify-center rounded-xl bg-gradient-to-br from-sky-500 to-[#16498C] text-white shadow-sm">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" /></svg>
                        </span>
                        <span class="rounded-full bg-sky-50 px-2.5 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-sky-700">Total</span>
                    </div>
                    <p class="mt-4 text-4xl font-extrabold tracking-tight text-slate-900">{{ $employeeCount }}</p>
                    <p class="mt-1 text-sm font-semibold text-slate-700">Employees</p>
                    <p class="mt-0.5 text-xs text-slate-500">Staff &amp; faculty on record</p>
                    <div class="mt-3 flex items-end gap-1" style="height: 28px" aria-hidden="true">
                        @foreach($byDept as $deptEmployees)
                            <div class="w-full max-w-8 rounded-t bg-gradient-to-t from-sky-600 to-sky-300" style="height: {{ max(6, round($deptEmployees->count() / $maxDept * 26)) }}px"></div>
                        @endforeach
                    </div>
                    <p class="mt-1 text-[11px] text-slate-400">Bars: employees per department (records shown)</p>
                    <p class="mt-2 inline-flex items-center text-sm font-semibold text-sky-600 group-hover:text-sky-700">View all <span aria-hidden="true" class="ml-1 transition group-hover:translate-x-0.5">&rarr;</span></p>
                </a>
                <a href="{{ route('departments.index') }}" aria-label="View all departments" class="kpi-card group block rounded-2xl border border-slate-200 bg-white p-5 shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">
                    <div class="flex items-start justify-between gap-3">
                        <span class="inline-flex h-11 w-11 items-center justify-center rounded-xl bg-gradient-to-br from-[#0093DD] to-[#16498C] text-white shadow-sm">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21M6.75 6.75h.75m-.75 3h.75m-.75 3h.75m3-6h.75m-.75 3h.75m-.75 3h.75M6.75 21v-3.375c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21M3 3h12m-.75 4.5H21m-3.75 3.75h.008v.008h-.008v-.008zm0 3h.008v.008h-.008v-.008zm0 3h.008v.008h-.008v-.008z" /></svg>
                        </span>
                        <span class="rounded-full bg-sky-50 px-2.5 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-sky-700">Total</span>
                    </div>
                    <p class="mt-4 text-4xl font-extrabold tracking-tight text-slate-900">{{ $departmentCount }}</p>
                    <p class="mt-1 text-sm font-semibold text-slate-700">Departments</p>
                    <p class="mt-0.5 text-xs text-slate-500">Add, edit or remove any time</p>
                    <div class="mt-3 flex items-end gap-1" style="height: 28px" aria-hidden="true">
                        @foreach($byDept as $deptEmployees)
                            <div class="w-full max-w-8 rounded-t bg-gradient-to-t from-[#16498C] to-[#0093DD]" style="height: {{ max(6, round($deptEmployees->count() / $maxDept * 26)) }}px"></div>
                        @endforeach
                    </div>
                    <p class="mt-1 text-[11px] text-slate-400">Bars: employees per department (records shown)</p>
                    <p class="mt-2 inline-flex items-center text-sm font-semibold text-sky-600 group-hover:text-sky-700">Manage <span aria-hidden="true" class="ml-1 transition group-hover:translate-x-0.5">&rarr;</span></p>
                </a>
                <a href="{{ route('shifts.index') }}" aria-label="View all shifts" class="kpi-card group block rounded-2xl border border-slate-200 bg-white p-5 shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">
                    <div class="flex items-start justify-between gap-3">
                        <span class="inline-flex h-11 w-11 items-center justify-center rounded-xl bg-gradient-to-br from-amber-400 to-amber-600 text-white shadow-sm">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                        </span>
                        <span class="rounded-full bg-amber-50 px-2.5 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-amber-700">Total</span>
                    </div>
                    <p class="mt-4 text-4xl font-extrabold tracking-tight text-slate-900">{{ $shiftCount }}</p>
                    <p class="mt-1 text-sm font-semibold text-slate-700">Shifts</p>
                    <p class="mt-0.5 text-xs text-slate-500">Faculty Shift 09:00 &ndash; 17:00</p>
                    <div class="mt-3 flex items-end gap-1" style="height: 28px" aria-hidden="true">
                        @foreach($last7 as $dayPunches)
                            <div class="w-full max-w-8 rounded-t bg-gradient-to-t from-amber-500 to-amber-300" style="height: {{ max(6, round($dayPunches->count() / $maxDay * 26)) }}px"></div>
                        @endforeach
                    </div>
                    <p class="mt-1 text-[11px] text-slate-400">Bars: punches per day, last days shown</p>
                    <p class="mt-2 inline-flex items-center text-sm font-semibold text-sky-600 group-hover:text-sky-700">Manage <span aria-hidden="true" class="ml-1 transition group-hover:translate-x-0.5">&rarr;</span></p>
                </a>
                <a href="{{ route('devices.index') }}" aria-label="View all devices" class="kpi-card group block rounded-2xl border border-slate-200 bg-white p-5 shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">
                    <div class="flex items-start justify-between gap-3">
                        <span class="inline-flex h-11 w-11 items-center justify-center rounded-xl bg-gradient-to-br from-slate-600 to-slate-900 text-white shadow-sm">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17.25v1.007a3 3 0 01-.879 2.122L7.5 21h9l-.621-.621A3 3 0 0115 18.257V17.25m6-12V15a2.25 2.25 0 01-2.25 2.25H5.25A2.25 2.25 0 013 15V5.25m18 0A2.25 2.25 0 0018.75 3H5.25A2.25 2.25 0 003 5.25m18 0V12a2.25 2.25 0 01-2.25 2.25H5.25A2.25 2.25 0 013 12V5.25" /></svg>
                        </span>
                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-slate-500">Total</span>
                    </div>
                    <p class="mt-4 text-4xl font-extrabold tracking-tight text-slate-900">{{ $deviceCount }}</p>
                    <p class="mt-1 text-sm font-semibold text-slate-700">Devices</p>
                    <p class="mt-0.5 text-xs text-slate-500">Biometric machines on LAN</p>
                    <div class="mt-3 flex items-end gap-1" style="height: 28px" aria-hidden="true">
                        @foreach($last7 as $dayPunches)
                            <div class="w-full max-w-8 rounded-t bg-gradient-to-t from-slate-700 to-slate-400" style="height: {{ max(6, round($dayPunches->count() / $maxDay * 26)) }}px"></div>
                        @endforeach
                    </div>
                    <p class="mt-1 text-[11px] text-slate-400">Bars: punches per day, last days shown</p>
                    <p class="mt-2 inline-flex items-center text-sm font-semibold text-sky-600 group-hover:text-sky-700">View all <span aria-hidden="true" class="ml-1 transition group-hover:translate-x-0.5">&rarr;</span></p>
                </a>
                <a href="{{ route('punches.index') }}" aria-label="View all punches" class="kpi-card group block rounded-2xl border border-slate-200 bg-white p-5 shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">
                    <div class="flex items-start justify-between gap-3">
                        <span class="inline-flex h-11 w-11 items-center justify-center rounded-xl bg-gradient-to-br from-emerald-500 to-[#048C34] text-white shadow-sm">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12c0 1.268-.63 2.39-1.593 3.068a3.745 3.745 0 01-1.043 3.296 3.745 3.745 0 01-3.296 1.043A3.745 3.745 0 0112 21c-1.268 0-2.39-.63-3.068-1.593a3.746 3.746 0 01-3.296-1.043 3.745 3.745 0 01-1.043-3.296A3.745 3.745 0 013 12c0-1.268.63-2.39 1.593-3.068a3.745 3.745 0 011.043-3.296 3.746 3.746 0 013.296-1.043A3.746 3.746 0 0112 3c1.268 0 2.39.63 3.068 1.593a3.746 3.746 0 013.296 1.043 3.746 3.746 0 011.043 3.296A3.745 3.745 0 0121 12z" /></svg>
                        </span>
                        <span class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-emerald-700">{{ $inCount }} in &middot; {{ $outCount }} out</span>
                    </div>
                    <p class="mt-4 text-4xl font-extrabold tracking-tight text-slate-900">{{ $punchCount }}</p>
                    <p class="mt-1 text-sm font-semibold text-slate-700">Punches</p>
                    <p class="mt-0.5 text-xs text-slate-500">Check-ins &amp; check-outs recorded</p>
                    <div class="mt-3 flex h-7 overflow-hidden rounded-full bg-slate-100" aria-hidden="true">
                        <div class="bg-emerald-500" style="width: {{ $inPct }}%"></div>
                        <div class="bg-amber-400" style="width: {{ $outPct }}%"></div>
                    </div>
                    <p class="mt-1 text-[11px] text-slate-400">Green = In {{ $inPct }}% &middot; Amber = Out {{ $outPct }}% (records shown)</p>
                    <p class="mt-2 inline-flex items-center text-sm font-semibold text-sky-600 group-hover:text-sky-700">View all <span aria-hidden="true" class="ml-1 transition group-hover:translate-x-0.5">&rarr;</span></p>
                </a>
                <a href="{{ route('leaves.index') }}" aria-label="View all leaves" class="kpi-card group block rounded-2xl border border-slate-200 bg-white p-5 shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">
                    <div class="flex items-start justify-between gap-3">
                        <span class="inline-flex h-11 w-11 items-center justify-center rounded-xl bg-gradient-to-br from-sky-400 to-sky-600 text-white shadow-sm">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" /></svg>
                        </span>
                        <span class="rounded-full bg-amber-50 px-2.5 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-amber-700">{{ $pendingLeaves->count() }} pending</span>
                    </div>
                    <p class="mt-4 text-4xl font-extrabold tracking-tight text-slate-900">{{ $leaveCount }}</p>
                    <p class="mt-1 text-sm font-semibold text-slate-700">Leaves</p>
                    <p class="mt-0.5 text-xs text-slate-500">Requests on record</p>
                    <div class="mt-3 flex items-end gap-1" style="height: 28px" aria-hidden="true">
                        <div class="w-full max-w-8 rounded-t bg-amber-400" style="height: {{ max(6, round($pendingLeaves->count() / max($leaveCount, 1) * 26)) }}px"></div>
                        <div class="w-full max-w-8 rounded-t bg-emerald-500" style="height: {{ max(6, round($approvedLeaves->count() / max($leaveCount, 1) * 26)) }}px"></div>
                        <div class="w-full max-w-8 rounded-t bg-red-400" style="height: {{ max(6, round($rejectedLeaves->count() / max($leaveCount, 1) * 26)) }}px"></div>
                    </div>
                    <p class="mt-1 text-[11px] text-slate-400">Bars: pending / approved / rejected (records shown)</p>
                    <p class="mt-2 inline-flex items-center text-sm font-semibold text-sky-600 group-hover:text-sky-700">View all <span aria-hidden="true" class="ml-1 transition group-hover:translate-x-0.5">&rarr;</span></p>
                </a>
            </div>

            {{-- Live Wall + Today snapshot + Shift timeline --}}
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-3 fade-up-3">
                {{-- Live Wall: people cards --}}
                <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-6 py-5">
                        <h3 class="flex items-center gap-2 text-base font-semibold text-slate-900"><span class="relative flex h-2.5 w-2.5"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"></span><span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-emerald-500"></span></span>Live Wall &mdash; Who is in now</h3>
                        <p class="mt-0.5 text-sm text-slate-500">{{ $inNow->count() }} in now, from latest punches shown</p>
                    </div>
                    <div class="grid grid-cols-1 gap-3 px-6 py-5 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                        @forelse($inNow as $pp)
                            @php $wallEmp = $empById->get($pp->employee_id); @endphp
                            <div class="flex items-center gap-3 rounded-xl bg-emerald-50/60 p-3 ring-1 ring-inset ring-emerald-100">
                                <span class="relative inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-emerald-500 to-[#048C34] text-xs font-bold text-white">{{ $wallEmp ? strtoupper(substr($wallEmp->name, 0, 1)) . strtoupper(substr(strstr($wallEmp->name, ' ') ?: '', 1, 1)) : strtoupper(substr($pp->employee_id, 0, 2)) }}<span class="absolute -bottom-0.5 -right-0.5 h-3 w-3 rounded-full border-2 border-white bg-emerald-500"></span></span>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-bold text-slate-900">{{ $wallEmp?->name ?? ('ID ' . $pp->employee_id) }}</span>
                                    <span class="block truncate text-xs text-slate-500">{{ $wallEmp?->department?->name ?? 'ID ' . $pp->employee_id }} &middot; In {{ $pp->punch_time ? \Carbon\Carbon::parse($pp->punch_time)->format('h:i A') : '—' }}</span>
                                    <span class="block text-[11px] font-semibold text-emerald-700">{{ $pp->punch_time ? \Carbon\Carbon::parse($pp->punch_time)->diffForHumans() : '' }} &middot; IN NOW</span>
                                </span>
                            </div>
                        @empty
                            <p class="py-6 text-center text-sm text-slate-500 sm:col-span-2">Nobody is in right now — first check-in of the day will light this up.</p>
                        @endforelse
                    </div>
                </section>

                {{-- Today snapshot: donut --}}
                <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-6 py-5">
                        <h3 class="text-base font-semibold text-slate-900">Today&rsquo;s snapshot</h3>
                        <p class="mt-0.5 text-sm text-slate-500">From punches shown on this page</p>
                    </div>
                    <div class="flex items-center gap-5 px-6 py-5">
                        <div class="relative h-28 w-28 shrink-0 rounded-full" style="background: conic-gradient(#10B981 0 {{ $inPct }}%, #FBBF24 {{ $inPct }}% {{ $inPct + $outPct }}%, #E2E8F0 {{ $inPct + $outPct }}% 100%)" role="img" aria-label="In {{ $inPct }} percent, Out {{ $outPct }} percent of punches shown">
                            <div class="absolute inset-4 flex flex-col items-center justify-center rounded-full bg-white">
                                <span class="text-xl font-extrabold text-slate-900">{{ $todayIn + $todayOut }}</span>
                                <span class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">today (shown)</span>
                            </div>
                        </div>
                        <ul class="space-y-2 text-sm">
                            <li class="flex items-center gap-2"><span class="h-3 w-3 rounded-full bg-emerald-500"></span><span class="text-slate-600">Check-ins today</span><strong class="ml-auto text-slate-900">{{ $todayIn }}</strong></li>
                            <li class="flex items-center gap-2"><span class="h-3 w-3 rounded-full bg-amber-400"></span><span class="text-slate-600">Check-outs today</span><strong class="ml-auto text-slate-900">{{ $todayOut }}</strong></li>
                            <li class="flex items-center gap-2"><span class="h-3 w-3 rounded-full bg-sky-500"></span><span class="text-slate-600">Biometric punches</span><strong class="ml-auto text-slate-900">{{ $bioCount }}</strong></li>
                            <li class="flex items-center gap-2"><span class="h-3 w-3 rounded-full bg-slate-400"></span><span class="text-slate-600">Mobile / CSV</span><strong class="ml-auto text-slate-900">{{ $mobCount + $csvCount }}</strong></li>
                        </ul>
                    </div>
                    <p class="border-t border-slate-100 px-6 py-3 text-xs text-slate-400">True today totals need a date filter in the controller — a Phase 2 item, not faked here.</p>
                </section>

                {{-- Shift timeline: visual progress with NOW marker --}}
                <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-6 py-5">
                        <h3 class="text-base font-semibold text-slate-900">Faculty Shift timeline</h3>
                        <p class="mt-0.5 text-sm text-slate-500">09:00 &ndash; 17:00, Computing Labs &middot; now {{ $now->format('h:i A') }}</p>
                    </div>
                    <div class="px-6 py-5">
                        <div class="relative h-3 rounded-full bg-slate-100">
                            <div class="absolute inset-y-0 left-0 rounded-full bg-gradient-to-r from-sky-500 via-[#0093DD] to-[#16498C]" style="width: {{ $shiftPct }}%"></div>
                            <span class="absolute -top-1.5 h-6 w-6 -translate-x-1/2 rounded-full border-[3px] border-white bg-[#F2B705] shadow-md" style="left: {{ $shiftPct }}%"></span>
                            <span class="absolute -top-8 -translate-x-1/2 rounded-md bg-slate-900 px-2 py-0.5 text-[10px] font-bold text-white" style="left: {{ $shiftPct }}%">NOW</span>
                            <span class="absolute -top-1 h-5 w-1 -translate-x-1/2 rounded bg-amber-500" style="left: 12.5%" title="Late after 10:00"></span>
                            <span class="absolute -top-1 h-5 w-1 -translate-x-1/2 rounded bg-slate-400" style="left: 62.5%" title="Minimum exit 14:00"></span>
                        </div>
                        <div class="mt-4 grid grid-cols-4 gap-2 text-center text-xs">
                            <div><p class="font-bold text-slate-900">09:00</p><p class="text-slate-500">Start</p></div>
                            <div><p class="font-bold text-amber-600">10:00</p><p class="text-slate-500">Late after</p></div>
                            <div><p class="font-bold text-slate-900">14:00</p><p class="text-slate-500">Min exit</p></div>
                            <div><p class="font-bold text-slate-900">17:00</p><p class="text-slate-500">End</p></div>
                        </div>
                        <p class="mt-4 rounded-xl bg-sky-50 px-3 py-2.5 text-xs font-medium text-sky-700">{{ $shiftStatus }}</p>
                    </div>
                </section>
            </div>

            {{-- Needs attention --}}
            @if($pendingLeaves->count() > 0 || $noPunchYet->count() > 0)
            <section class="rounded-2xl border border-amber-200 border-l-4 border-l-amber-500 bg-gradient-to-r from-amber-50 to-white px-6 py-5 shadow-sm">
                <h3 class="text-base font-semibold text-slate-900">Needs attention</h3>
                <ul class="mt-2 space-y-1 text-sm text-slate-700">
                    @if($pendingLeaves->count() > 0)
                        <li><strong>{{ $pendingLeaves->count() }}</strong> leave request(s) waiting for approval — <a href="{{ route('leaves.index') }}" class="font-semibold text-sky-600 hover:text-sky-700">Review leaves &rarr;</a></li>
                    @endif
                    @if($noPunchYet->count() > 0)
                        <li><strong>{{ $noPunchYet->count() }}</strong> employee(s) in this list have no punch yet — <a href="{{ route('employees.index') }}" class="font-semibold text-sky-600 hover:text-sky-700">View employees &rarr;</a></li>
                    @endif
                </ul>
            </section>
            @endif

            {{-- 7-day activity chart + department comparison --}}
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                        <div>
                            <h3 class="text-base font-semibold text-slate-900">Last 7 days &mdash; punch activity</h3>
                            <p class="mt-0.5 text-sm text-slate-500">Green = In, amber = Out, from punches shown</p>
                        </div>
                        <span class="rounded-full bg-sky-50 px-3 py-1 text-xs font-bold text-sky-700">{{ $punches->count() }} total shown</span>
                    </div>
                    <div class="flex items-end gap-2 px-6 pb-2 pt-6" style="height: 170px">
                        @forelse($last7 as $date => $dayPunches)
                            @php
                                $dIn = $dayPunches->where('punch_type', 'in')->count();
                                $dOut = $dayPunches->where('punch_type', 'out')->count();
                                $dTotal = $dayPunches->count();
                                $barH = max(10, round($dTotal / $maxDay * 110));
                                $inH = round($barH * ($dTotal ? $dIn / $dTotal : 0));
                                $outH = $barH - $inH;
                                $isToday = $date === $todayKey;
                            @endphp
                            <div class="flex flex-1 flex-col items-center gap-1.5">
                                <span class="text-xs font-bold {{ $isToday ? 'text-sky-600' : 'text-slate-700' }}">{{ $dTotal }}</span>
                                <div class="flex w-full max-w-10 flex-col justify-end overflow-hidden rounded-t-lg" style="height: {{ $barH }}px">
                                    <div class="chart-bar w-full bg-amber-400" style="height: {{ $outH }}px" title="Out: {{ $dOut }}"></div>
                                    <div class="chart-bar w-full bg-gradient-to-t from-emerald-600 to-emerald-400" style="height: {{ $inH }}px" title="In: {{ $dIn }}"></div>
                                </div>
                                <span class="text-[11px] font-semibold {{ $isToday ? 'text-sky-600' : 'text-slate-500' }}">{{ $isToday ? 'Today' : \Carbon\Carbon::parse($date)->format('d M') }}</span>
                            </div>
                        @empty
                            <p class="w-full py-8 text-center text-sm text-slate-500">No punches yet — your first week of activity will grow here, bar by bar.</p>
                        @endforelse
                    </div>
                    <p class="px-6 pb-5 text-xs text-slate-400">Hover a bar to see its In / Out split. Bars grow from your real punches only.</p>
                </section>
                <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-6 py-5">
                        <h3 class="text-base font-semibold text-slate-900">Employees by department</h3>
                        <p class="mt-0.5 text-sm text-slate-500">From employees shown on this page</p>
                    </div>
                    <div class="space-y-4 px-6 py-5">
                        @forelse($byDept as $deptName => $deptEmployees)
                            <div>
                                <div class="flex justify-between text-sm"><span class="font-semibold text-slate-700">{{ $deptName }}</span><span class="font-bold text-slate-900">{{ $deptEmployees->count() }}</span></div>
                                <div class="mt-1.5 h-3 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-gradient-to-r from-[#0093DD] to-[#16498C] transition-all duration-500" style="width: {{ round($deptEmployees->count() / $maxDept * 100) }}%"></div></div>
                            </div>
                        @empty
                            <p class="py-4 text-center text-sm text-slate-500">No employees yet.</p>
                        @endforelse
                        <a href="{{ route('departments.index') }}" class="mt-1 inline-flex items-center text-sm font-semibold text-sky-600 hover:text-sky-700">Manage departments &rarr;</a>
                    </div>
                </section>
            </div>

            {{-- Device status strip --}}
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-gradient-to-r from-white to-sky-50 px-5 py-4 shadow-sm">
                <p class="text-sm text-slate-600"><strong class="font-semibold text-slate-900">{{ $deviceCount }}</strong> device(s) registered — ZKTeco K40 Pro (TCP 4370) and other brands. Online status is checked on the Devices page, never guessed here.</p>
                <a href="{{ route('devices.index') }}" class="inline-flex items-center rounded-lg bg-sky-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-700">Check device status &rarr;</a>
            </div>

            {{-- Main content: Employees + Leaves --}}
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
                        <a href="{{ route('employees.index') }}" class="shrink-0 rounded text-sm font-semibold text-sky-600 hover:text-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">View all <span aria-hidden="true">&rarr;</span></a>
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
                                                <span class="text-slate-400">—</span>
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
                        <a href="{{ route('leaves.index') }}" class="shrink-0 rounded text-sm font-semibold text-sky-600 hover:text-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">View all <span aria-hidden="true">&rarr;</span></a>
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

                {{-- Recent Punches --}}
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
                        <a href="{{ route('punches.index') }}" class="shrink-0 rounded text-sm font-semibold text-sky-600 hover:text-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">View all <span aria-hidden="true">&rarr;</span></a>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-sm">
                            <thead class="bg-slate-50">
                                <tr>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Employee ID</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Type</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Punch Time</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Source</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Device Serial</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                @forelse($punches as $p)
                                    <tr class="transition hover:bg-sky-50/50">
                                        <td class="whitespace-nowrap px-6 py-4 font-semibold text-slate-900">{{ $p->employee_id }}</td>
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

            {{-- First-In / Last-Out --}}
            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-5">
                    <h3 class="text-base font-semibold text-slate-900">First-In / Last-Out</h3>
                    <p class="mt-0.5 text-sm text-slate-500">Per employee, from punches shown — first In and last Out of the day</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Employee ID</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">First In</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Last Out</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @forelse($firstLast as $empId => $fl)
                                <tr class="transition hover:bg-sky-50/50">
                                    <td class="whitespace-nowrap px-6 py-4 font-semibold text-slate-900">{{ $empId }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $fl['in'] ? \Carbon\Carbon::parse($fl['in'])->format('d M Y, h:i A') : '—' }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $fl['out'] ? \Carbon\Carbon::parse($fl['out'])->format('d M Y, h:i A') : '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="px-6 py-8 text-center text-sm text-slate-500">No punches yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <p class="pb-1 text-center text-xs text-slate-400">Each section shows up to 10 recent records. Open a section to see the full list.</p>
            <p class="pb-2 text-center text-xs text-slate-400">Fingerprint template stays on the device &mdash; the server stores ID + time only.</p>

        </div>
    </div>

    <script>
        // Live clock in the hero (client-side only, no data involved).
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
