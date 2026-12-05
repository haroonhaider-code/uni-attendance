{{--
    dashboard-it.blade.php — v7 PROFESSIONAL (Graphic Designer Expert, Senior team, 2026-12-03).
    Graphic v11.1 (2026-12-04, Haroon: look MORE): section headings text-lg (employee v10 standard),
    Graphic v11.2 (2026-12-05, dashboards audit vs My Record v11): bare "—" fallbacks replaced with italic "Not set" / "Not yet"; System-health values unified to text-xl (Devices was text-3xl against three text-xl tiles); "By connection" empty state is now words, not a dash; My-leave-balance tiles now actually white p-5.
    My leave balance rebuilt as the employee-dashboard v10 tiles (progress bar + approved +
    % remaining), rings on the Devices-table Active/Inactive pills.
    IT dashboard. Replaces v5 on GitHub.

    Job (Haroon): devices, backup, system health.
    IT sees: device inventory and status, backup state and history,
    database / timezone / PHP health — plus their OWN today record.
    IT does NOT see: other staff's attendance, leaves, leave reasons,
    reports/payroll, audit log, employee management.

    ONE COLOUR SYSTEM (same as admin v6 — see dashboard.blade.php):
    white cards, border-slate-200, slate-900 / slate-700 / slate-600
    text (no slate-500 / slate-400 text anywhere), sky-700 primary button
    and links only, status colours only in badges, red ONLY for
    Rejected, #16498C eyebrow only, no #FF7A00 / #0B2A5B, no gradients,
    no animations, no indigo. Device "online" is never guessed: the
    list shows the recorded last-seen time and active flag; live
    reachability is a manual check on the Devices page until ADMS
    ingestion exists.

    v6 fixes over v5 (see DESIGN-NOTES.txt):
    - Mixed-language UI fixed: the Roman Urdu "Aapka account..." banner
      is now English, like the rest of the UI.
    - Unverified claims removed: v5 said "retention: last 7" and
      "Daily backup runs at 02:00" — neither comes from the controller,
      so both are gone. The backup strip now only states what the
      passed $lastBackup / $backupCount prove.
    - Stale devices were invisible: an Active device unseen for weeks
      looked healthy. A device with no last-seen, or none in 7 days,
      now shows an amber "Stale — no recent sync" badge (derived only
      from the passed $devices records, no new query).
    - "Run Backup Now" added (existing POST route backups.run) in the
      Recent backups header, so the action sits where its result is.
    - Header now matches the other dashboards: FAST eyebrow, live clock.
    - Stale header comment removed (v5 said "the repo has no IT role").
    - All variables/routes are the ones DashboardController::
      itDashboard() already passes — myEmployee / myBalances were
      added by Role Testing Round 8 (F-IT-1), same as HR.
--}}

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
                <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">IT Dashboard</h2>
                <p class="mt-1 text-sm text-slate-600">{{ $today->format('l, d F Y') }} &middot; <span id="live-clock">{{ \Carbon\Carbon::now()->format('h:i:s A') }}</span> PKT &middot; Devices, backup and system health</p>
            </div>
            <span class="inline-flex items-center rounded-full bg-sky-50 px-3 py-1.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">IT role</span>
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            {{-- Round 3 (Market: data-freshness stamp) — when this page was rendered and the newest punch on file. --}}
            <p class="text-xs text-slate-600">Data as of {{ $dataAsOf ?? \Carbon\Carbon::now()->format('H:i') }} &middot; Latest punch @if(isset($latestPunchAt) && $latestPunchAt){{ \Carbon\Carbon::parse($latestPunchAt)->format('h:i A') }}
            @else<span class="italic">Not yet</span>
            @endif</p>

            @if($noLinkedEmployee ?? false)
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                    Your account is not linked to any employee record yet — your own attendance will not appear here. Please ask an admin to link your account first.
                </div>
            @endif

            {{-- Quick actions: one primary, the rest secondary. --}}
            <div class="flex flex-wrap items-center gap-3">
                <a href="{{ route('devices.create') }}" class="inline-flex items-center rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">+ Add Device</a>
                <a href="{{ route('devices.index') }}" class="inline-flex items-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">All Devices</a>
                <a href="{{ route('punches.index') }}" class="inline-flex items-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">My Punches</a>
            </div>

            {{-- 1. SYSTEM HEALTH (BioTime "device status" + runbook pattern). --}}
            <section aria-label="System health">
                <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <p class="text-sm font-medium text-slate-600">Devices</p>
                        <p class="mt-1 text-xl font-bold tracking-tight text-slate-900">{{ $deviceCount }}</p>
                        <p class="mt-1 text-xs text-slate-600">{{ $activeDeviceCount }} active &middot; {{ $inactiveDeviceCount }} inactive</p>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <p class="text-sm font-medium text-slate-600">Last backup</p>
                        @if($lastBackup)
                            <p class="mt-1 text-xl font-bold tracking-tight text-slate-900">{{ $lastBackup['at']->format('d M, h:i A') }}</p>
                            <p class="mt-1 text-xs text-slate-600">{{ $lastBackup['name'] }} &middot; {{ $lastBackup['size_kb'] }} KB</p>
                        @else
                            <p class="mt-1 text-xl font-bold tracking-tight text-slate-900">Never</p>
                            <p class="mt-1 text-xs text-slate-600">No backup file found yet</p>
                        @endif
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <p class="text-sm font-medium text-slate-600">Database</p>
                        <p class="mt-1 text-xl font-bold tracking-tight text-slate-900">{{ strtoupper($dbDriver) }}</p>
                        <p class="mt-1 text-xs text-slate-600 truncate" title="{{ $dbName }}">{{ $dbName }}</p>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <p class="text-sm font-medium text-slate-600">System</p>
                        <p class="mt-1 text-xl font-bold tracking-tight text-slate-900">PHP {{ $phpVersion }}</p>
                        <p class="mt-1 text-xs text-slate-600">Timezone {{ $appTimezone }}</p>
                    </div>
                </div>
            </section>

            {{-- Backup status: calm statement, only what the passed backup proves. --}}
            @if($lastBackup && $lastBackup['at']->isToday())
                <p class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">Backup is current — last backup today at {{ $lastBackup['at']->format('h:i A') }} ({{ $backupCount }} backup(s) kept).</p>
            @elseif($lastBackup)
                <p class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">Last backup was {{ $lastBackup['at']->diffForHumans() }} ({{ $lastBackup['at']->format('d M Y, h:i A') }}). If backups are more than a day old, check the scheduler. Run manually: <code class="rounded bg-white px-1 py-0.5 ring-1 ring-amber-200">php artisan backup:database</code></p>
            @else
                <p class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">No backup has been taken yet. Run <code class="rounded bg-white px-1 py-0.5 ring-1 ring-amber-200">php artisan backup:database</code> once now, then confirm the daily schedule is running (see DEPLOY.md).</p>
            @endif

            {{-- My Today (IT person's own record — compact strip). --}}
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
                     &middot; This month: {{ $myMonth['present_days'] }} present, {{ $myMonth['late_days'] }} late, {{ $myMonth['leave_days'] }} leave day(s), {{ $myMonth['absent_days'] ?? 0 }} absent, {{ $myMonth['early_out_days'] ?? 0 }} early out, {{ $myMonth['missing_out_days'] ?? 0 }} missing check-out.@endif
                </p>
            @endif

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                {{-- 2. DEVICES --}}
                <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                        <div>
                            <h3 class="text-lg font-semibold text-slate-900">Devices</h3>
                            <p class="mt-0.5 text-sm text-slate-600">Biometric machines on the LAN</p>
                        </div>
                        <a href="{{ route('devices.index') }}" class="shrink-0 text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Manage &rarr;</a>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-sm">
                            <thead class="bg-slate-50">
                                <tr>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Device</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Connection</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Last seen</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                @forelse($devices as $d)
                                    @php $stale = ! $d->last_seen_at || \Carbon\Carbon::parse($d->last_seen_at)->lt(\Carbon\Carbon::now()->subDays(7)); @endphp
                                    <tr class="hover:bg-slate-50">
                                        <td class="whitespace-nowrap px-6 py-4">
                                            <p class="font-semibold text-slate-900">{{ $d->name }}</p>
                                            <p class="text-xs text-slate-600">{{ $d->brand }} {{ $d->model ?? '' }} &middot; {{ $d->ip_address ?? 'no IP' }}:{{ $d->port ?? 4370 }}</p>
                                        </td>
                                        <td class="whitespace-nowrap px-6 py-4 text-slate-700">{{ $d->connection_type }}</td>
                                        <td class="whitespace-nowrap px-6 py-4 text-slate-700">{{ $d->last_seen_at ? \Carbon\Carbon::parse($d->last_seen_at)->diffForHumans() : 'Never' }}</td>
                                        <td class="whitespace-nowrap px-6 py-4">
                                            @if($d->is_active)
                                                <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">Active</span>
                                            @else
                                                <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-300">Inactive</span>
                                            @endif
                                            @if($stale)
                                                <span class="ml-1 inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Stale — no recent sync</span>
                                            @endif
                                            {{-- Device Offline Alert (2026-12-04): OFFLINE
                                                 means no contact for longer than the
                                                 device's threshold (default 15 min) —
                                                 decided from last_seen_at only, never
                                                 a ping. --}}
                                            @if($d->offlineStatus() === 'offline')
                                                <span class="ml-1 inline-flex items-center rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-700 ring-1 ring-inset ring-red-600/30">OFFLINE</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="px-6 py-12 text-center">
                                            <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600">
                                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17.25v1.007a3 3 0 01-.879 2.122L7.5 21h9l-.621-.621A3 3 0 0115 18.257V17.25m6-12V15a2.25 2.25 0 01-2.25 2.25H5.25A2.25 2.25 0 013 15V5.25m18 0A2.25 2.25 0 0018.75 3H5.25A2.25 2.25 0 003 5.25m18 0V12a2.25 2.25 0 01-2.25 2.25H5.25A2.25 2.25 0 013 12V5.25" /></svg>
                                            </span>
                                            <p class="mt-3 text-sm font-semibold text-slate-900">No devices yet</p>
                                            <p class="mt-1 text-sm text-slate-600">Add the ZKTeco K40 Pro (TCP 4370) to start tracking.</p>
                                            <a href="{{ route('devices.create') }}" class="mt-4 inline-flex items-center rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Add Device</a>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <p class="border-t border-slate-100 px-6 py-3 text-xs text-slate-600">By connection: 
                    @forelse($devicesByConnection as $type => $count)
                    {{ $type }} ({{ $count }})@if(!$loop->last), 
                    @endif
                    @empty No devices recorded 
                    @endforelse. ADMS live ingestion is not built yet — devices are records until then (DEPLOY.md §7).</p>
                </section>

                {{-- 3. BACKUP HISTORY --}}
                <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                        <div>
                            <h3 class="text-lg font-semibold text-slate-900">Recent backups</h3>
                            <p class="mt-0.5 text-sm text-slate-600">storage/app/backups</p>
                        </div>
                        <div class="flex shrink-0 items-center gap-3">
                            <form method="POST" action="{{ route('backups.run') }}">
                                @csrf
                                <button type="submit" class="inline-flex items-center rounded-lg bg-sky-700 px-3.5 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Run Backup Now</button>
                            </form>
                            <a href="{{ route('backups.index') }}" class="shrink-0 text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">All backups &rarr;</a>
                        </div>
                    </div>
                    <ul class="divide-y divide-slate-100">
                        @forelse($backupFiles as $f)
                            <li class="flex items-center justify-between gap-3 px-6 py-3 text-sm">
                                <span class="min-w-0">
                                    <span class="block truncate font-semibold text-slate-900">{{ $f['name'] }}</span>
                                    <span class="block text-xs text-slate-600">{{ $f['at']->format('d M Y, h:i A') }} ({{ $f['at']->diffForHumans() }})</span>
                                </span>
                                <span class="shrink-0 text-sm font-semibold text-slate-700">{{ $f['size_kb'] }} KB</span>
                            </li>
                        @empty
                            <li class="px-6 py-8 text-center">
                                <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>
                                </span>
                                <p class="mt-3 text-sm font-semibold text-slate-900">No backups yet</p>
                                <p class="mt-1 text-sm text-slate-600">Run <code class="rounded bg-slate-100 px-1 py-0.5">php artisan backup:database</code> to take the first backup, then test a restore before relying on it.</p>
                            </li>
                        @endforelse
                    </ul>
                    <p class="border-t border-slate-100 px-6 py-3 text-xs text-slate-600">A backup only counts once a restore has been tested. An off-server copy is made only when BACKUP_SECONDARY_PATH is set — see DEPLOY.md.</p>
                </section>
            </div>

            {{-- 4. MY OWN LEAVE BALANCE (IT person is also an employee).
                 Role Testing Round 8 (F-IT-1): same section as the HR
                 dashboard, gated on $myEmployee — an unlinked login
                 used to see nothing here at all. --}}
            @if($myEmployee ?? false)
            <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-5">
                    <h3 class="text-lg font-semibold text-slate-900">My leave balance — {{ $today->year }}</h3>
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
                                <p class="text-xs font-semibold text-sky-700">{{ $fmt($approved) }} approved</p>
                            </div>
                            <p class="mt-1 text-3xl font-bold tracking-tight text-slate-900">{{ $fmt($remaining) }} <span class="text-base font-semibold text-slate-600">left</span></p>
                            <div class="mt-3 h-2 overflow-hidden rounded-full bg-slate-200" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="Remaining {{ $label }} leaves"><div class="h-full rounded-full bg-sky-600" style="width: {{ $pct }}%"></div></div>
                            <p class="mt-2 text-xs text-slate-600">of {{ $fmt($entitled) }} entitled this year &middot; {{ $pct }}% remaining</p>
                        </div>
                    @endforeach
                </div>
            </section>
            @endif

            <p class="pb-1 text-center text-xs text-slate-600">Fingerprint templates stay on the device — the server stores ID + time only.</p>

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
