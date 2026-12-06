<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Add Device
        </h2>
        <p class="mt-1 text-sm text-slate-600">Add a biometric device — brand, model, connection and verification.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">

                @if ($errors->any())
                    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl mb-4">
                        <ul class="list-disc pl-5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('devices.store') }}" class="space-y-4">
                    @csrf

                    <div>
                        <label for="name" class="block text-sm font-medium text-slate-700">Name *</label>
                        <input type="text" id="name" name="name" value="{{ old('name') }}" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                    </div>

                    <div>
                        <label for="brand" class="block text-sm font-medium text-slate-700">Brand *</label>
                        <input type="text" id="brand" name="brand" value="{{ old('brand') }}" required placeholder="e.g. ZKTeco" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                    </div>

                    <div>
                        <label for="model" class="block text-sm font-medium text-slate-700">Model</label>
                        <input type="text" id="model" name="model" value="{{ old('model') }}" placeholder="e.g. K40 Pro" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                    </div>

                    <div>
                        <label for="serial" class="block text-sm font-medium text-slate-700">Serial</label>
                        <input type="text" id="serial" name="serial" value="{{ old('serial') }}" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                    </div>

                    <div>
                        <label for="ip_address" class="block text-sm font-medium text-slate-700">IP Address</label>
                        <input type="text" id="ip_address" name="ip_address" value="{{ old('ip_address') }}" placeholder="e.g. 192.168.1.50" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                        <p class="mt-1 text-xs text-slate-600">Required for ADMS push devices.</p>
                    </div>

                    <div>
                        <label for="port" class="block text-sm font-medium text-slate-700">Port</label>
                        <input type="number" id="port" name="port" value="{{ old('port', 4370) }}" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                    </div>

                    <div>
                        <label for="connection_type" class="block text-sm font-medium text-slate-700">Connection Type *</label>
                        <select id="connection_type" name="connection_type" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                            <option value="adms_push" {{ old('connection_type', 'adms_push') == 'adms_push' ? 'selected' : '' }}>adms_push</option>
                            <option value="sdk_pull" {{ old('connection_type') == 'sdk_pull' ? 'selected' : '' }}>sdk_pull</option>
                            <option value="isapi" {{ old('connection_type') == 'isapi' ? 'selected' : '' }}>isapi</option>
                            <option value="biostar_api" {{ old('connection_type') == 'biostar_api' ? 'selected' : '' }}>biostar_api</option>
                            <option value="csv_usb" {{ old('connection_type') == 'csv_usb' ? 'selected' : '' }}>csv_usb</option>
                        </select>
                    </div>

                    <div>
                        <label for="verification_mode" class="block text-sm font-medium text-slate-700">Verification *</label>
                        {{-- Round 8 fix (Panel + Role): verification_mode is a
                             security setting — only an admin may SET it
                             (change-device-verification-mode gate, same as
                             DeviceController::update()). A non-admin sees the
                             select disabled on Fingerprint only; a crafted
                             POST with any other mode is 403'd in store(). --}}
                        @can('change-device-verification-mode')
                        <select id="verification_mode" name="verification_mode" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                            @foreach (\App\Models\Device::VERIFICATION_MODES as $value => $label)
                                <option value="{{ $value }}" {{ old('verification_mode', 'fingerprint') == $value ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-slate-600">Default: Thumb (Fingerprint) only. Dual options need BOTH factors on every punch — a punch with only one factor is kept and flagged as incomplete, never counted as verified. Face options need a face-capable device.</p>
                        <p id="face-warning" class="mt-1 text-xs font-semibold text-red-600 hidden">This device has no face camera — face verification will not work on K40 Pro. Pick Thumb or Card (or Fingerprint + Card) for this device.</p>
                        @else
                        <select id="verification_mode" name="verification_mode" disabled class="mt-1 block w-full border-slate-300 bg-slate-100 text-slate-600 rounded-lg shadow-sm">
                            <option value="fingerprint" selected>{{ \App\Models\Device::VERIFICATION_MODES['fingerprint'] }}</option>
                        </select>
                        <p class="mt-1 text-xs text-slate-600">Only an admin may set a verification mode — new devices start as Thumb (Fingerprint) only. Ask an admin to change it after the device is added.</p>
                        <p id="face-warning" class="mt-1 text-xs font-semibold text-red-600 hidden">This device has no face camera — face verification will not work on K40 Pro. Pick Thumb or Card (or Fingerprint + Card) for this device.</p>
                        @endcan
                    </div>

                    <div>
                        <label for="offline_threshold_minutes" class="block text-sm font-medium text-slate-700">Offline threshold (minutes)</label>
                        <input id="offline_threshold_minutes" type="number" name="offline_threshold_minutes" value="{{ old('offline_threshold_minutes') }}" min="1" max="1440" placeholder="Use global ({{ \App\Services\DeviceSettings::threshold() }} min)" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                        <p class="mt-1 text-xs text-slate-600">Leave empty to use the global default from Device Settings ({{ \App\Services\DeviceSettings::threshold() }} minutes). A device with no contact for longer than this is flagged OFFLINE and Admin + IT are alerted once per episode.</p>
                    </div>

                    <div>
                        <label class="inline-flex items-center">
                            <input type="hidden" name="offline_alerts_enabled" value="0">
                            <input type="checkbox" name="offline_alerts_enabled" value="1" {{ old('offline_alerts_enabled', true) ? 'checked' : '' }} class="rounded border-slate-300 text-sky-700 shadow-sm focus:ring-sky-500">
                            <span class="ml-2 text-sm text-slate-700">Offline alerts enabled for this device</span>
                        </label>
                    </div>

                    <div>
                        <label class="inline-flex items-center">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" {{ old('is_active', true) ? 'checked' : '' }} class="rounded border-slate-300 text-sky-700 shadow-sm focus:ring-sky-500">
                            <span class="ml-2 text-sm text-slate-700">Active</span>
                        </label>
                    </div>

                    {{-- ADMS comm key (2026-12-06): per-device shared secret. Sirf
                         hash store hota hai — key kabhi save ya dobara dikhayi nahi
                         deti. Real K40 Pro firmware push mein key nahi bhejta, is
                         liye khaali chhodna aam baat hai; "require" on karne par
                         bina key ke push refuse ho jata hai. --}}
                    <div>
                        <label for="comm_key" class="block text-sm font-medium text-slate-700">ADMS comm key (optional)</label>
                        <input id="comm_key" type="password" name="comm_key" value="" autocomplete="new-password" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                        <p class="mt-1 text-xs text-slate-600">Only the hash of this key is stored — the key itself is never saved or shown again. Leave empty for standard ADMS behaviour (serial + IP allowlist).</p>
                    </div>

                    <div>
                        <label class="inline-flex items-center">
                            <input type="hidden" name="require_comm_key" value="0">
                            <input type="checkbox" name="require_comm_key" value="1" {{ old('require_comm_key') ? 'checked' : '' }} class="rounded border-slate-300 text-sky-700 shadow-sm focus:ring-sky-500">
                            <span class="ml-2 text-sm text-slate-700">Require the comm key on every push (strict — a push without a matching key is refused)</span>
                        </label>
                    </div>

                    <div class="flex gap-3">
                        <button type="submit" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Save Device</button>
                        <a href="{{ route('devices.index') }}" class="inline-flex items-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 self-center">Cancel</a>
                    </div>
                </form>

                <script>
                    // Dual verification (2026-12-04): the K40 Pro has no
                    // face camera — warn the admin live when a Face mode
                    // is picked on a K40 model instead of letting them
                    // find out on site.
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
        </div>
    </div>
</x-app-layout>
