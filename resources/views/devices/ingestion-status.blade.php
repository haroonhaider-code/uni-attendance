<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-2xl text-slate-900 leading-tight">
            Ingestion — {{ $device->name }}
        </h2>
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
            {{-- Ingestion abhi live NAHI hai — ye page sirf STUB hai. ADMS/SDK ingestion job sirf skeleton hai: request karne par job queue hoti hai jo log mein 'ingestion not yet live — on-site K40 Pro test pending' likhti hai aur kuch nahi likhti. Koi fake punch nahi banta. --}}
            <div class="overflow-hidden rounded-xl border border-amber-200 bg-amber-50 shadow-sm p-6">
                <h3 class="text-lg font-semibold text-amber-900">Ingestion is not yet live — STUB</h3>
                <p class="mt-1 text-sm text-amber-800">No punches have ever been pulled from any device by this app. The ADMS/SDK ingestion job exists only as a skeleton: requesting it queues a job that logs “ingestion not yet live — on-site K40 Pro test pending” and writes nothing. No fake punches are created.</p>
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <h3 class="text-lg font-semibold text-slate-900">Device</h3>
                <dl class="mt-3 space-y-2 text-sm">
                    <div class="flex justify-between gap-4"><dt class="text-slate-600">Name</dt><dd class="font-semibold text-slate-900">{{ $device->name }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-600">Brand / Model</dt><dd class="font-semibold text-slate-900">{{ $device->brand }} {{ $device->model ? '/ ' . $device->model : '' }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-600">Serial</dt><dd class="font-semibold text-slate-900">{{ $device->serial ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-600">IP / Port</dt><dd class="font-semibold text-slate-900">{{ $device->ip_address ?? '—' }} : {{ $device->port }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-600">Connection</dt><dd class="font-semibold text-slate-900">{{ $device->connection_type }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-600">Verification</dt><dd class="font-semibold text-slate-900">{{ $device->verificationModeLabel() }}</dd></div>
                    @if($device->faceUnsupportedOnThisDevice()) {{-- K40 Pro mein face camera nahi hai — is device par face verification kaam nahi karegi. --}}
                        <p class="text-xs font-semibold text-red-600">This device has no face camera — face verification will not work on K40 Pro.</p>
                    @endif
                    <div class="flex justify-between gap-4"><dt class="text-slate-600">Last Seen</dt><dd class="font-semibold text-slate-900">{{ $device->last_seen_at ? $device->last_seen_at->format('d M Y, h:i A') : 'Never — no punch has ever been received' }}</dd></div> {{-- 'Last Seen' sirf asal successful ingestion run ke baad badalta hai — connection test se kabhi nahi badalta. --}}
                </dl>
                <p class="mt-3 text-xs text-slate-600">“Last Seen” only changes after a real, successful ingestion run. A config test never changes it.</p>
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <h3 class="text-lg font-semibold text-slate-900">What happens next (on site)</h3>
                <ol class="mt-2 list-decimal pl-5 space-y-1 text-sm text-slate-600">
                    <li>Run the connection test on the device edit page and record the on-site result (reachable / not reachable on the campus LAN).</li>
                    <li>Confirm the K40 Pro ADMS settings point at this server (or the SDK host) from the campus LAN.</li>
                    <li>Only then replace the <code>IngestDevicePunches</code> job stub with the real ADMS/SDK pull.</li>
                </ol>
                <form method="POST" action="{{ route('devices.ingest', $device) }}" class="mt-4"> {{-- 'Request ingestion' button bhi stub hai — job queue hoti hai, kuch nahi likhti. Asal pull sirf on-site ADMS test ke baad aayega. --}}
                    @csrf
                    <button type="submit" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Request ingestion (stub — writes nothing)</button>
                </form>
            </div>

            <div>
                <a href="{{ route('devices.index') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Back to Devices</a>
            </div>

        </div>
    </div>
</x-app-layout>
