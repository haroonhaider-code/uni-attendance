<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Ingestion — {{ $device->name }}
        </h2>
        <p class="mt-1 text-sm text-slate-600">What has arrived from this device, and what happens next on site.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            @if ($errors->any())
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="overflow-hidden rounded-xl border border-amber-200 bg-amber-50 shadow-sm p-6">
                <h3 class="text-lg font-semibold text-amber-900">Ingestion is not yet live — STUB</h3>
                <p class="mt-1 text-sm text-amber-800">No punches have ever been pulled from any device by this app. The ADMS/SDK ingestion job exists only as a skeleton: requesting it queues a job that logs “ingestion not yet live — on-site K40 Pro test pending” and writes nothing. No fake punches are created.</p>
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <h3 class="text-lg font-semibold text-slate-900">Device</h3>
                <dl class="mt-3 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Name</dt><dd class="mt-0.5 font-semibold text-slate-900">{{ $device->name }}</dd></div>
                    <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Brand / Model</dt><dd class="mt-0.5 font-semibold text-slate-900">{{ $device->brand }} {{ $device->model ? '/ ' . $device->model : '' }}</dd></div>
                    <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Serial</dt><dd class="mt-0.5 {{ $device->serial ? 'font-semibold text-slate-900' : 'italic text-slate-400' }}">{{ $device->serial ?? 'Not set' }}</dd></div>
                    <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">IP Address</dt><dd class="mt-0.5 {{ $device->ip_address ? 'font-semibold text-slate-900' : 'italic text-slate-400' }}">{{ $device->ip_address ?? 'Not set' }}</dd></div>
                    <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Port</dt><dd class="mt-0.5 font-semibold text-slate-900">@if($device->ip_address){{ $device->port }}@else<span class="italic font-normal text-slate-400">Not shown — no IP set</span>@endif</dd></div>
                    <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Connection</dt><dd class="mt-0.5 font-semibold text-slate-900">{{ ['adms_push' => 'ADMS push', 'sdk_pull' => 'SDK pull', 'isapi' => 'ISAPI', 'biostar_api' => 'BioStar API', 'csv_usb' => 'CSV / USB import'][$device->connection_type] ?? $device->connection_type }}</dd></div>
                    <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Verification</dt><dd class="mt-0.5 font-semibold text-slate-900">{{ $device->verificationModeLabel() }}</dd></div>
                    <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Last Seen</dt><dd class="mt-0.5 font-semibold text-slate-900">{{ $device->last_seen_at ? $device->last_seen_at->format('d M Y, h:i A') : 'Never — no punch has ever been received' }}</dd></div>
                </dl>
                @if($device->faceUnsupportedOnThisDevice())
                    <p class="mt-3 text-xs font-semibold text-red-600">This device has no face camera — face verification will not work on K40 Pro.</p>
                @endif
                <p class="mt-3 text-xs text-slate-600">“Last Seen” only changes after a real, successful ingestion run. A config test never changes it.</p>
            </div>

            {{-- Ingestion abhi live nahi hai — is page par "Request ingestion" ka button nahi hai (pehle stub tha jo kuch likhta nahi tha). Yeh page sirf status + on-site next steps dikhata hai; ingestion on-site test pass hone ke baad hi on hogi. --}}
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <h3 class="text-lg font-semibold text-slate-900">What happens next (on site)</h3>
                <ol class="mt-2 list-decimal pl-5 space-y-1 text-sm text-slate-600">
                    <li>Run the connection test on the device edit page and record the on-site result (reachable / not reachable on the campus LAN).</li>
                    <li>Confirm the K40 Pro ADMS settings point at this server (or the SDK host) from the campus LAN.</li>
                    <li>Ask the IT admin to confirm the on-site test above — ingestion stays off until the on-site test passes.</li>
                </ol>
                <p class="mt-4 text-sm text-slate-600">Ingestion cannot be requested from here yet — it is not live, so there is nothing to request.</p>
            </div>

            <div>
                <a href="{{ route('devices.index') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Back to Devices</a>
            </div>

        </div>
    </div>
</x-app-layout>
