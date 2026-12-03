{{--
    dashboard-it.blade.php — v5 PROFESSIONAL (Senior team, 2026-12-03).
    IT dashboard. NEW file — the repo has no IT role and no IT view yet.

    Job (Haroon): devices, backup, system health.
    IT sees: device inventory and status, backup state and history,
    database / timezone / PHP health — plus their OWN today record.
    IT does NOT see: other staff's attendance, leaves, leave reasons,
    reports/payroll, audit log, employee management.

    Same professional system as the admin dashboard: flat white cards,
    one sky-700 primary button, sky-700 text links, no gradients, no
    animations. Device "online" is never guessed: the list shows the
    recorded last-seen time and active flag; live reachability is a
    manual check on the Devices page until ADMS ingestion exists.
--}}
<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-sky-700">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
                <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">IT Dashboard</h2>
                <p class="mt-1 text-sm text-slate-500">{{ $today->format('l, d F Y') }} &middot; Devices, backup and system health</p>
            </div>
            <span class="inline-flex items-center rounded-full bg-sky-50 px-3 py-1.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">IT role</span>
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            @if($noLinkedEmployee)
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                    Aapka account abhi kisi employee record se linked nahi hai — aapki apni attendance yahan nahi dikhegi. Admin se apna account link karwayein.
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
                        <p class="text-sm font-medium text-slate-500">Devices</p>
                        <p class="mt-1 text-3xl font-bold tracking-tight text-slate-900">{{ $deviceCount }}</p>
                        <p class="mt-1 text-xs text-slate-500">{{ $activeDeviceCount }} active &middot; {{ $inactiveDeviceCount }} inactive</p>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <p class="text-sm font-medium text-slate-500">Last backup</p>
                        @if($lastBackup)
                            <p class="mt-1 text-xl font-bold tracking-tight text-slate-900">{{ $lastBackup['at']->format('d M, h:i A') }}</p>
                            <p class="mt-1 text-xs text-slate-500">{{ $lastBackup['name'] }} &middot; {{ $lastBackup['size_kb'] }} KB</p>
                        @else
                            <p class="mt-1 text-xl font-bold tracking-tight text-slate-900">Never</p>
                            <p class="mt-1 text-xs text-slate-500">No backup file found yet</p>
                        @endif
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <p class="text-sm font-medium text-slate-500">Database</p>
                        <p class="mt-1 text-xl font-bold tracking-tight text-slate-900">{{ strtoupper($dbDriver) }}</p>
                        <p class="mt-1 text-xs text-slate-500 truncate" title="{{ $dbName }}">{{ $dbName }}</p>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <p class="text-sm font-medium text-slate-500">System</p>
                        <p class="mt-1 text-xl font-bold tracking-tight text-slate-900">PHP {{ $phpVersion }}</p>
                        <p class="mt-1 text-xs text-slate-500">Timezone {{ $appTimezone }}</p>
                    </div>
                </div>
            </section>

            {{-- Backup status: calm statement, never a fake "OK". --}}
            @if($lastBackup && $lastBackup['at']->isToday())
                <p class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">Backup is current — last backup today at {{ $lastBackup['at']->format('h:i A') }} ({{ $backupCount }} backup(s) kept, retention: last 7).</p>
            @elseif($lastBackup)
                <p class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">Last backup was {{ $lastBackup['at']->diffForHumans() }} ({{ $lastBackup['at']->format('d M Y, h:i A') }}). Daily backup runs at 02:00 — check the scheduler if this is more than a day old. Run manually: <code class="rounded bg-white px-1 py-0.5 ring-1 ring-amber-200">php artisan backup:database</code></p>
            @else
                <p class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">No backup has been taken yet. Run <code class="rounded bg-white px-1 py-0.5 ring-1 ring-amber-200">php artisan backup:database</code> once now, then confirm the daily 02:00 schedule is running (see DEPLOY.md).</p>
            @endif

            {{-- My Today (IT person's own record — compact strip). --}}
            @if($myToday)
                <p class="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-slate-700">
                    <strong class="font-semibold text-slate-900">My today:</strong>
                    {{ $myToday['status'] }} &middot; First in {{ $myToday['first_in'] ? \Carbon\Carbon::parse($myToday['first_in'])->format('h:i A') : '—' }} &middot; Last out {{ $myToday['last_out'] ? \Carbon\Carbon::parse($myToday['last_out'])->format('h:i A') : '—' }}
                    @if($myMonth) &middot; This month: {{ $myMonth['present_days'] }} present, {{ $myMonth['late_days'] }} late, {{ $myMonth['leave_days'] }} leave day(s), {{ $myMonth['absent_days'] ?? 0 }} absent, {{ $myMonth['early_out_days'] ?? 0 }} early out, {{ $myMonth['missing_out_days'] ?? 0 }} missing check-out.@endif
                </p>
            @endif

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                {{-- 2. DEVICES --}}
                <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                        <div>
                            <h3 class="text-base font-semibold text-slate-900">Devices</h3>
                            <p class="mt-0.5 text-sm text-slate-500">Biometric machines on the LAN</p>
                        </div>
                        <a href="{{ route('devices.index') }}" class="shrink-0 text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Manage &rarr;</a>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-sm">
                            <thead class="bg-slate-50">
                                <tr>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Device</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Connection</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Last seen</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                @forelse($devices as $d)
                                    <tr class="hover:bg-slate-50">
                                        <td class="whitespace-nowrap px-6 py-4">
                                            <p class="font-semibold text-slate-900">{{ $d->name }}</p>
                                            <p class="text-xs text-slate-500">{{ $d->brand }} {{ $d->model ?? '' }} &middot; {{ $d->ip_address ?? 'no IP' }}:{{ $d->port ?? 4370 }}</p>
                                        </td>
                                        <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $d->connection_type }}</td>
                                        <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $d->last_seen_at ? \Carbon\Carbon::parse($d->last_seen_at)->diffForHumans() : 'Never' }}</td>
                                        <td class="whitespace-nowrap px-6 py-4">@if($d->is_active)<span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700">Active</span>@else<span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-500">Inactive</span>@endif</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="px-6 py-12 text-center">
                                            <p class="text-sm font-semibold text-slate-900">No devices yet</p>
                                            <p class="mt-1 text-sm text-slate-500">Add the ZKTeco K40 Pro (TCP 4370) to start tracking.</p>
                                            <a href="{{ route('devices.create') }}" class="mt-4 inline-flex items-center rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Add Device</a>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <p class="border-t border-slate-100 px-6 py-3 text-xs text-slate-500">By connection: @forelse($devicesByConnection as $type => $count){{ $type }} ({{ $count }})@if(!$loop->last), @endif@empty — @endforelse. ADMS live ingestion is not built yet — devices are records until then (DEPLOY.md §7).</p>
                </section>

                {{-- 3. BACKUP HISTORY --}}
                <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                        <div>
                            <h3 class="text-base font-semibold text-slate-900">Recent backups</h3>
                            <p class="mt-0.5 text-sm text-slate-500">storage/app/backups &middot; keeps the last 7</p>
                        </div>
                        <a href="{{ route('backups.index') }}" class="shrink-0 text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">All backups &rarr;</a>
                    </div>
                    <ul class="divide-y divide-slate-100">
                        @forelse($backupFiles as $f)
                            <li class="flex items-center justify-between gap-3 px-6 py-3 text-sm">
                                <span class="min-w-0">
                                    <span class="block truncate font-semibold text-slate-900">{{ $f['name'] }}</span>
                                    <span class="block text-xs text-slate-500">{{ $f['at']->format('d M Y, h:i A') }} ({{ $f['at']->diffForHumans() }})</span>
                                </span>
                                <span class="shrink-0 text-sm font-semibold text-slate-700">{{ $f['size_kb'] }} KB</span>
                            </li>
                        @empty
                            <li class="px-6 py-8 text-center">
                                <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-500">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>
                                </span>
                                <p class="mt-3 text-sm font-semibold text-slate-900">No backups yet</p>
                                <p class="mt-1 text-sm text-slate-500">Run <code class="rounded bg-slate-100 px-1 py-0.5">php artisan backup:database</code> to take the first backup, then test a restore before relying on it.</p>
                            </li>
                        @endforelse
                    </ul>
                    <p class="border-t border-slate-100 px-6 py-3 text-xs text-slate-500">A backup only counts once a restore has been tested. Off-server copy is still manual — see DEPLOY.md.</p>
                </section>
            </div>

            <p class="pb-1 text-center text-xs text-slate-500">Fingerprint templates stay on the device — the server stores ID + time only.</p>

        </div>
    </div>
</x-app-layout>
