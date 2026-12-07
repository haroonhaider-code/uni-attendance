<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">&larr; Back to Dashboard</a>
        <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Devices
        </h2>
        <p class="mt-1 text-sm text-slate-600">Biometric devices that send punches - status is decided from Last Seen only.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            {{-- Flash messages come from the global slot in layouts/app - no per-page slot here (Panel Round 3: no duplicates). --}}

            @if ($errors->any())
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl">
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
                        <input id="search" type="text" name="search" value="{{ $search }}" placeholder="Search by name, brand or serial..." aria-label="Search devices by name, brand or serial" class="border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm w-full sm:w-64">
                        <button type="submit" class="bg-white text-slate-700 ring-1 ring-inset ring-slate-300 px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Search</button>
                        @if ($search)
                            <a href="{{ route('devices.index') }}" class="text-sm text-slate-600 underline self-center focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Clear</a>
                        @endif
                    </form>
                    {{-- Round 3 (Team 3 P2): Add/Edit/Delete are manage
                         actions - hidden from anyone without the gate
                         instead of showing controls that only 403. --}}
                    @can('manage-devices')
                    <a href="{{ route('device-settings.index') }}" class="bg-white text-slate-700 ring-1 ring-inset ring-slate-300 px-4 py-2 rounded-lg text-sm font-semibold text-center shadow-sm hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Device Settings</a>
                    <a href="{{ route('devices.create') }}" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold text-center shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">+ Add Device</a>
                    @endcan
                </div>

                <details class="mb-4 rounded-xl border border-sky-200 bg-sky-50 px-4 py-3">
                    <summary class="cursor-pointer text-sm font-semibold text-sky-900">How status works</summary>
                    <p class="mt-2 text-xs text-sky-900">“Config check” is a config check only (IP, port, brand/model, connection type) - this server cannot reach the campus LAN, so no ping/TCP probe is made and a passed check never means the device is online. “Last Seen” only changes when a real ingestion run receives a punch; “Never” means no punch has ever arrived from that device. “Status” is decided from Last Seen only: OFFLINE means no contact for longer than the device's threshold (default 15 min, change it in Device Settings or on the device's edit form) - Admin + IT are alerted once per offline episode, and once when it comes back.</p>
                </details>
                <p class="mb-4 text-xs text-slate-600">Config check only - it never means a device is online.</p>

                <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Name</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Brand</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Model</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Serial</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">IP Address</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Port</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Connection</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Verification</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Active</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Status</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Last Seen</th>
                            <th scope="col" class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse($devices as $d)
                            <tr class="transition hover:bg-sky-50/50">
                                <td class="whitespace-nowrap px-6 py-4 font-semibold text-slate-900">{{ $d->name }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $d->brand }}</td>
                                <td class="whitespace-nowrap px-6 py-4 {{ $d->model ? 'text-slate-600' : 'italic text-slate-400' }}">{{ $d->model ?? 'Not set' }}</td>
                                <td class="whitespace-nowrap px-6 py-4 {{ $d->serial ? 'text-slate-600' : 'italic text-slate-400' }}">{{ $d->serial ?? 'Not set' }}</td>
                                <td class="whitespace-nowrap px-6 py-4 {{ $d->ip_address ? 'text-slate-600' : 'italic text-slate-400' }}">{{ $d->ip_address ?? 'Not set' }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $d->port }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ ['adms_push' => 'ADMS push', 'sdk_pull' => 'SDK pull', 'isapi' => 'ISAPI', 'biostar_api' => 'BioStar API', 'csv_usb' => 'CSV / USB import'][$d->connection_type] ?? $d->connection_type }}</td>
                                <td class="whitespace-nowrap px-6 py-4">
                                    @if($d->requiresDualVerification())
                                        <span class="inline-flex items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">{{ $d->verificationModeLabel() }}</span>
                                    @else
                                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">{{ $d->verificationModeLabel() }}</span>
                                    @endif
                                    @if($d->faceUnsupportedOnThisDevice())
                                        <span class="block mt-1 text-xs font-semibold text-red-600">No face camera on K40 Pro</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-6 py-4">
                                    @if($d->is_active)
                                        <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">Active</span>
                                    @else
                                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">Inactive</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-6 py-4">
                                    @if($d->offlineStatus() === 'offline')
                                        <span class="inline-flex items-center rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-700 ring-1 ring-inset ring-red-600/30">OFFLINE</span>
                                    @elseif($d->offlineStatus() === 'never_seen')
                                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">Never seen</span>
                                    @elseif($d->offlineStatus() === 'inactive')
                                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">Inactive</span>
                                    @else
                                        <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">Online</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">
                                    @if($d->last_seen_at)
                                        {{ $d->last_seen_at->diffForHumans() }}
                                        <span class="block text-xs">{{ $d->last_seen_at->format('d M Y, h:i A') }}</span>
                                    @else
                                        <span class="text-slate-600">Never - no punch has ever been received from this device</span>
                                    @endif
                                </td>
                                <td class="text-right whitespace-nowrap px-6 py-4">
                                    <a href="{{ route('devices.ingestion-status', $d) }}" class="text-sky-700 hover:text-sky-800 underline mr-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Ingestion</a>
                                    <form method="POST" action="{{ route('devices.test-connection', $d) }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="on_site_result" value="not_tested">
                                        <button type="submit" class="text-sky-700 hover:text-sky-800 underline mr-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Config check</button>
                                    </form>
                                    @can('manage-devices')
                                    <a href="{{ route('devices.edit', $d) }}" class="text-sky-700 hover:text-sky-800 underline mr-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Edit</a>
                                    <form method="POST" action="{{ route('devices.destroy', $d) }}" class="inline" onsubmit="return confirm('Delete device {{ $d->name }} ({{ $d->serial ?? 'no serial' }})? This cannot be undone.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-red-600 hover:text-red-700 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Delete</button>
                                    </form>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="12" class="px-6 py-12 text-center">
                                    @if($search)
                                        <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7.5L12 3 4 7.5v9L12 21l8-4.5v-9zM12 12L4 7.5M12 12l8-4.5M12 12v9" /></svg></span>
                                        <p class="mt-3 text-sm font-semibold text-slate-900">No devices found for this search</p>
                                        <p class="mt-1 text-sm text-slate-600">Try a different search or clear the filter.</p>
                                    @else
                                        <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7.5L12 3 4 7.5v9L12 21l8-4.5v-9zM12 12L4 7.5M12 12l8-4.5M12 12v9" /></svg></span>
                                        <p class="mt-3 text-sm font-semibold text-slate-900">No devices yet</p>
                                        <p class="mt-1 text-sm text-slate-600">Add your first device (e.g. ZKTeco K40 Pro).</p>
                                        @can('manage-devices')
                                        <a href="{{ route('devices.create') }}" class="mt-4 inline-flex items-center rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Add Device</a>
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
                <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
