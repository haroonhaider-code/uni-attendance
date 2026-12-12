{{--
    devices/show.blade.php - read-only device detail (Group C fix, 2026-12-06).
    GET /devices/{id} used to redirect to edit() - there was no show view
    at all, so the route never returned a 200 detail page. This page shows
    everything, edits nothing; editing stays on devices.edit. Status is
    decided from Last Seen only - never a ping, never a claim of online.
--}}
<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
                <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">Device - {{ $device->name }}</h1>
                <p class="mt-1 text-sm text-slate-600">Read-only detail. To change this device, use Edit.</p>
            </div>
            <div class="flex gap-2">
                @can('manage-devices')
                <a href="{{ route('devices.edit', $device) }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">Edit</a>
                @endcan
                <a href="{{ route('devices.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">&larr; Back to Devices</a>
            </div>
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8 space-y-6">
            @include('devices.partials.adms-security-warning', ['device' => $device])
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-4 flex flex-wrap items-center justify-between gap-3">
                    <h3 class="text-lg font-semibold text-slate-900">Device details</h3>
                    @if($device->offlineStatus() === 'offline')
                        <span class="inline-flex items-center rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-700 ring-1 ring-inset ring-red-600/30">OFFLINE</span>
                    @elseif($device->offlineStatus() === 'never_seen')
                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">Never seen</span>
                    @elseif($device->offlineStatus() === 'inactive')
                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">Inactive</span>
                    @else
                        <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">Online</span>
                    @endif
                </div>
                {{-- IP aur Port alag tiles hain - ek hi "IP / Port" line mein port ka matlab nahi banta. Connection code nahi, asaan lafz dikhta hai (ADMS push jaisa). "Run config check" sirf settings check karta hai - network probe nahi, aur pass hona "online" nahi hota (neeche wali line bhi yahi kehti hai). --}}
                <dl class="grid grid-cols-1 gap-x-8 gap-y-4 px-6 py-5 sm:grid-cols-2">
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Name</dt><dd class="mt-0.5 text-sm font-semibold text-slate-900">{{ $device->name }}</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Brand</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $device->brand }}</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Model</dt><dd class="mt-0.5 text-sm text-slate-900">@if($device->model){{ $device->model }}@else<span class="italic text-slate-500">Not set</span>@endif</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Serial</dt><dd class="mt-0.5 text-sm text-slate-900">@if($device->serial){{ $device->serial }}@else<span class="italic text-slate-500">Not set</span>@endif</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">IP Address</dt><dd class="mt-0.5 text-sm text-slate-900">@if($device->ip_address){{ $device->ip_address }}@else<span class="italic text-slate-500">Not set</span>@endif</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Port</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $device->port }}</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Connection</dt><dd class="mt-0.5 text-sm text-slate-900">{{ ['adms_push' => 'ADMS push', 'sdk_pull' => 'SDK pull', 'isapi' => 'ISAPI', 'biostar_api' => 'BioStar API', 'csv_usb' => 'CSV / USB import'][$device->connection_type] ?? $device->connection_type }}</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Verification</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $device->verificationModeLabel() }}@if($device->faceUnsupportedOnThisDevice()) <span class="block text-xs font-semibold text-red-600">No face camera on K40 Pro</span>@endif</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Active</dt><dd class="mt-0.5 text-sm text-slate-900">@if($device->is_active)Yes @else No @endif</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Last Seen</dt><dd class="mt-0.5 text-sm text-slate-900">@if($device->last_seen_at){{ $device->last_seen_at->format('d M Y, h:i A') }} ({{ $device->last_seen_at->diffForHumans() }})@else<span class="text-slate-600">Never - no punch has ever been received from this device</span>@endif</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Offline threshold</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $device->offlineThresholdMinutes() }} min @if($device->offline_threshold_minutes === null)<span class="font-normal text-slate-600">(global default)</span>@endif</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Offline alerts</dt><dd class="mt-0.5 text-sm text-slate-900">@if($device->offlineAlertsEnabled())Enabled @else Disabled @endif</dd></div>
                </dl>
                <div class="border-t border-slate-100 px-6 py-4 flex flex-wrap gap-4">
                    <a href="{{ route('devices.ingestion-status', $device) }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm font-semibold text-sky-700 hover:text-sky-800 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Ingestion status</a>
                    <form method="POST" action="{{ route('devices.test-connection', $device) }}" class="inline">
                        @csrf
                        <input type="hidden" name="on_site_result" value="not_tested">
                        <button type="submit" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm font-semibold text-sky-700 hover:text-sky-800 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Run config check</button>
                    </form>
                </div>
            </div>
            <p class="text-xs text-slate-600">Status comes from Last Seen only. A passed config test never means the device is online.</p>
        </div>
    </div>
</x-app-layout>
