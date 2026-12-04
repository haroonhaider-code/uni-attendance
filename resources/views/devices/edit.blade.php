<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-slate-900 leading-tight">
            Edit Device
        </h2>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-xl p-6">

                @if ($errors->any())
                    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded mb-4">
                        <ul class="list-disc pl-5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('devices.update', $device) }}" class="space-y-4">
                    @csrf
                    @method('PUT')

                    <div>
                        <label for="name" class="block text-sm font-medium text-slate-700">Name *</label>
                        <input id="name" type="text" name="name" value="{{ old('name', $device->name) }}" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>

                    <div>
                        <label for="brand" class="block text-sm font-medium text-slate-700">Brand *</label>
                        <input id="brand" type="text" name="brand" value="{{ old('brand', $device->brand) }}" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>

                    <div>
                        <label for="model" class="block text-sm font-medium text-slate-700">Model</label>
                        <input id="model" type="text" name="model" value="{{ old('model', $device->model) }}" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>

                    <div>
                        <label for="serial" class="block text-sm font-medium text-slate-700">Serial</label>
                        <input id="serial" type="text" name="serial" value="{{ old('serial', $device->serial) }}" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>

                    <div>
                        <label for="ip_address" class="block text-sm font-medium text-slate-700">IP Address</label>
                        <input id="ip_address" type="text" name="ip_address" value="{{ old('ip_address', $device->ip_address) }}" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>

                    <div>
                        <label for="port" class="block text-sm font-medium text-slate-700">Port</label>
                        <input id="port" type="number" name="port" value="{{ old('port', $device->port) }}" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>

                    <div>
                        <label for="connection_type" class="block text-sm font-medium text-slate-700">Connection Type *</label>
                        <select id="connection_type" name="connection_type" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                            @foreach (['adms_push', 'sdk_pull', 'isapi', 'biostar_api', 'csv_usb'] as $type)
                                <option value="{{ $type }}" {{ old('connection_type', $device->connection_type) == $type ? 'selected' : '' }}>{{ $type }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="verification_mode" class="block text-sm font-medium text-slate-700">Verification *</label>
                        <select id="verification_mode" name="verification_mode" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                            @foreach (\App\Models\Device::VERIFICATION_MODES as $value => $label)
                                <option value="{{ $value }}" {{ old('verification_mode', $device->verification_mode ?? 'fingerprint') == $value ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-slate-600">Admin can change this any time — the change is audit-logged. Dual options need BOTH factors on every punch — a punch with only one factor is kept and flagged as incomplete, never counted as verified. Face options need a face-capable device.</p>
                        @if($device->faceUnsupportedOnThisDevice())
                            <p class="mt-1 text-xs font-semibold text-red-600">This device has no face camera — face verification will not work on K40 Pro. Pick Thumb or Card (or Fingerprint + Card) for this device.</p>
                        @endif
                        <p id="face-warning" class="mt-1 text-xs font-semibold text-red-600 hidden">This device has no face camera — face verification will not work on K40 Pro. Pick Thumb or Card (or Fingerprint + Card) for this device.</p>
                    </div>

                    <div>
                        <label class="inline-flex items-center">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" {{ old('is_active', $device->is_active) ? 'checked' : '' }} class="rounded border-slate-300 text-sky-700 shadow-sm focus:ring-sky-500">
                            <span class="ml-2 text-sm text-slate-700">Active</span>
                        </label>
                    </div>

                    <div class="flex gap-3">
                        <button type="submit" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Update Device</button>
                        <a href="{{ route('devices.index') }}" class="text-sm text-slate-600 underline self-center">Cancel</a>
                    </div>
                </form>

                <script>
                    // Dual verification (2026-12-04): same live K40 face
                    // warning as the create form (see there).
                    (function () {
                        var model = document.getElementById('model');
                        var mode = document.getElementById('verification_mode');
                        var warning = document.getElementById('face-warning');
                        function check() {
                            var isK40 = model && model.value.toLowerCase().indexOf('k40') !== -1;
                            var isFace = mode && (mode.value === 'face' || mode.value === 'face_card');
                            warning.classList.toggle('hidden', !(isK40 && isFace));
                        }
                        if (model) model.addEventListener('input', check);
                        if (mode) mode.addEventListener('change', check);
                        check();
                    })();
                </script>

            </div>

            <div class="bg-white overflow-hidden shadow-sm sm:rounded-xl p-6 mt-6">
                <h3 class="text-base font-semibold text-slate-900">Connection test (config check + on-site result)</h3>
                <p class="mt-1 text-sm text-slate-600">This server cannot reach the campus LAN: the test validates the stored config only (IP, port, brand/model, connection type) and never claims the device is online. If you tested the device by hand on site, record that result here — it is audit-logged. Last Seen: {{ $device->last_seen_at ? $device->last_seen_at->format('d M Y, h:i A') : 'Never — no punch has ever been received from this device' }}.</p>
                <form method="POST" action="{{ route('devices.test-connection', $device) }}" class="mt-4 space-y-4">
                    @csrf
                    <div>
                        <label for="on_site_result" class="block text-sm font-medium text-slate-700">On-site result (tested by hand on the campus LAN)</label>
                        <select id="on_site_result" name="on_site_result" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                            <option value="not_tested">Not tested on site yet</option>
                            <option value="reachable_on_site">Reachable on site</option>
                            <option value="not_reachable_on_site">Not reachable on site</option>
                        </select>
                    </div>
                    <div>
                        <label for="on_site_note" class="block text-sm font-medium text-slate-700">On-site note</label>
                        <input id="on_site_note" type="text" name="on_site_note" value="{{ old('on_site_note') }}" placeholder="e.g. Pinged from IT office PC, K40 Pro replied" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>
                    <div class="flex gap-3">
                        <button type="submit" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Run config test</button>
                        <a href="{{ route('devices.ingestion-status', $device) }}" class="text-sm text-sky-700 underline self-center">Ingestion status (stub)</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
