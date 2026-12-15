<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">&larr; Back to Dashboard</a>
        <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Devices
        </h1>
        <p class="mt-1 text-sm text-slate-600">Biometric devices that send punches - status is decided from Last Seen only.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            {{-- Flash messages come from the global slot in layouts/app - no per-page slot here (Panel Round 3: no duplicates). --}}

            @if ($errors->any())
                <div class="bg-red-50 border border-red-200 text-red-700 px-3 py-3 sm:px-4 rounded-xl" role="alert">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-4">
                    <form method="GET" action="{{ route('devices.index') }}" class="flex flex-wrap gap-2">
                        <label for="search" class="sr-only">Search devices by name, brand or serial</label>
                        <input id="search" type="text" name="search" value="{{ $search }}" placeholder="Search by name, brand or serial..." aria-label="Search devices by name, brand or serial" class="border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm w-full sm:w-64 min-h-11">
                        <x-primary-button>Filter</x-primary-button>
                        @if ($search)
                            <a href="{{ route('devices.index') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline self-center focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Clear</a>
                        @endif
                    </form>
                    {{-- Round 3 (Team 3 P2): Add/Edit/Delete are manage
                         actions - hidden from anyone without the gate
                         instead of showing controls that only 403. --}}
                    @can('manage-devices')
                    <a href="{{ route('device-settings.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">Device Settings</a>
                    <a href="{{ route('devices.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">+ Add Device</a>
                    @endcan
                </div>

                <p class="mb-4 text-xs text-slate-600">Config check only - it never means a device is online.</p>

                {{-- Phone par secondary columns hidden md:table-cell se chhupte hain taake
                     table side-scroll na kare; un ki maloomat primary cell ki md:hidden
                     doosri line mein hai. Desktop par poori table hai. Ye sirf dikhawa
                     hai, koi data ya action phone par ghayab nahi hota. --}}
                <div class="overflow-x-auto">
                <table class="min-w-full max-md:table-fixed max-md:[&_td]:[overflow-wrap:anywhere] max-md:[&_td_.rounded-full]:[overflow-wrap:normal] divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="px-3 py-3 sm:px-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Device</th>
                            <th scope="col" class="hidden md:table-cell px-3 py-3 sm:px-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Network</th>
                            <th scope="col" class="hidden md:table-cell px-3 py-3 sm:px-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Verification</th>
                            <th scope="col" class="px-3 py-3 sm:px-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Status</th>
                            <th scope="col" class="hidden md:table-cell px-3 py-3 sm:px-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Last Seen</th>
                            <th scope="col" class="px-3 py-3 sm:px-4 text-right text-xs font-semibold uppercase tracking-wider text-slate-600"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse($devices as $d)
                            <tr class="transition hover:bg-sky-50/50">
                                <td class="px-3 py-4 sm:px-4">
                                    <p class="font-semibold text-slate-900">{{ $d->name }}</p>
                                    <p class="text-xs text-slate-600">{{ $d->brand }}@if($d->model) &middot; {{ $d->model }}@endif</p>
                                    @if(count($d->admsSecurityIssues()) > 0)
                                        <p class="mt-1 text-xs font-semibold text-red-600">ADMS insecure - open the device to fix it</p>
                                    @endif
                                
                                    <span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">{{ $d->ip_address ?? 'No IP' }}:{{ $d->port ?? 4370 }} &middot; {{ $d->verificationModeLabel() }} &middot; Last seen {{ $d->last_seen_at ? $d->last_seen_at->diffForHumans() : 'Never' }}</span>
                                </td>
                                <td class="hidden md:table-cell px-3 py-4 sm:px-4">
                                    <p class="{{ $d->serial ? 'text-slate-600' : 'italic text-slate-500' }}">{{ $d->serial ?? 'Not set' }}</p>
                                    <p class="text-xs {{ $d->ip_address ? 'text-slate-600' : 'italic text-slate-500' }}">@if($d->ip_address){{ $d->ip_address }} : {{ $d->port }}@else Not set @endif</p>
                                    {{-- Connection merged into Network (rescan 2026-12-08): one less column, same info. --}}
                                    <p class="text-xs text-slate-600">{{ ['adms_push' => 'ADMS push', 'sdk_pull' => 'SDK pull', 'isapi' => 'ISAPI', 'biostar_api' => 'BioStar API', 'csv_usb' => 'CSV / USB import'][$d->connection_type] ?? $d->connection_type }}</p>
                                </td>
                                <td class="hidden md:table-cell px-3 py-4 sm:px-4">
                                    @if($d->requiresDualVerification())
                                        <span class="inline-flex items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">{{ $d->verificationModeLabel() }}</span>
                                    @else
                                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">{{ $d->verificationModeLabel() }}</span>
                                    @endif
                                    @if($d->faceUnsupportedOnThisDevice())
                                        <span class="block mt-1 text-xs font-semibold text-red-600">No face camera on K40 Pro</span>
                                    @endif
                                </td>
                                <td class="px-3 py-4 sm:px-4">
                                    @if($d->offlineStatus() === 'offline')
                                        <span class="inline-flex items-center rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-700 ring-1 ring-inset ring-red-600/30">OFFLINE</span>
                                    @elseif($d->offlineStatus() === 'never_seen')
                                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">Never seen</span>
                                    @elseif($d->offlineStatus() === 'inactive')
                                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">Inactive</span>
                                    @else
                                        <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">Online</span>
                                    @endif
                                    <p class="mt-1 text-xs {{ $d->is_active ? 'text-emerald-700' : 'text-slate-600' }}">@if($d->is_active)Active @else Inactive @endif</p>
                                </td>
                                <td class="hidden md:table-cell px-3 py-4 sm:px-4 text-slate-600">
                                    @if($d->last_seen_at)
                                        {{ $d->last_seen_at->diffForHumans() }}
                                        <span class="block text-xs">{{ $d->last_seen_at->format('d M Y, h:i A') }}</span>
                                    @else
                                        <span class="text-slate-600">Never</span>
                                    @endif
                                </td>
                                <td class="px-3 py-4 sm:px-4 text-right align-top">
                                    <a href="{{ route('devices.ingestion-status', $d) }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sky-700 hover:text-sky-800 underline mr-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Ingestion</a>
                                    <form method="POST" action="{{ route('devices.test-connection', $d) }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="on_site_result" value="not_tested">
                                        <button type="submit" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sky-700 hover:text-sky-800 underline mr-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Config check</button>
                                    </form>
                                    @can('manage-devices')
                                    <a href="{{ route('devices.edit', $d) }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sky-700 hover:text-sky-800 underline mr-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Edit</a>
                                    <form method="POST" action="{{ route('devices.destroy', $d) }}" class="inline" data-confirm="Delete device {{ $d->name }} ({{ $d->serial ?? 'no serial' }})? This cannot be undone.">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="inline-flex min-h-11 items-center px-1 -mx-1 text-red-600 hover:text-red-700 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Delete</button>
                                    </form>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-12 text-center">
                                    @if($search)
                                        <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7.5L12 3 4 7.5v9L12 21l8-4.5v-9zM12 12L4 7.5M12 12l8-4.5M12 12v9" /></svg></span>
                                        <p class="mt-3 text-sm font-semibold text-slate-900">No devices found for this search</p>
                                        <p class="mt-1 text-sm text-slate-600">Try a different search or clear the filter.</p>
                                    @else
                                        <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7.5L12 3 4 7.5v9L12 21l8-4.5v-9zM12 12L4 7.5M12 12l8-4.5M12 12v9" /></svg></span>
                                        <p class="mt-3 text-sm font-semibold text-slate-900">No devices yet</p>
                                        <p class="mt-1 text-sm text-slate-600">Add your first device (e.g. ZKTeco K40 Pro).</p>
                                        @can('manage-devices')
                                        <a href="{{ route('devices.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 mt-4">Add Device</a>
                                        @endcan
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                </div>

                <div class="mt-4">
                    {{ $devices->links() }}
                </div>
            </div>

            <div>
                <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
