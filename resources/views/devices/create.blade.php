<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Add Device
        </h1>
        <p class="mt-1 text-sm text-slate-600">Add a biometric device - brand, model, connection and verification.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">

                @if ($errors->any())
                    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl mb-4" role="alert">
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
                        <input type="text" id="name" name="name" value="{{ old('name') }}" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                        <x-input-error id="name-error" :messages="$errors->get('name')" class="mt-1 w-full" />
                    </div>

                    <div>
                        <label for="brand" class="block text-sm font-medium text-slate-700">Brand *</label>
                        <input type="text" id="brand" name="brand" value="{{ old('brand') }}" required placeholder="e.g. ZKTeco" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('brand') aria-invalid="true" aria-describedby="brand-error" @enderror>
                        <x-input-error id="brand-error" :messages="$errors->get('brand')" class="mt-1 w-full" />
                    </div>

                    <div>
                        <label for="model" class="block text-sm font-medium text-slate-700">Model</label>
                        <input type="text" id="model" name="model" value="{{ old('model') }}" placeholder="e.g. K40 Pro" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('model') aria-invalid="true" aria-describedby="model-error" @enderror>
                        <x-input-error id="model-error" :messages="$errors->get('model')" class="mt-1 w-full" />
                    </div>

                    <div>
                        <label for="serial" class="block text-sm font-medium text-slate-700">Serial</label>
                        <input type="text" id="serial" name="serial" value="{{ old('serial') }}" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('serial') aria-invalid="true" aria-describedby="serial-error" @enderror>
                        <x-input-error id="serial-error" :messages="$errors->get('serial')" class="mt-1 w-full" />
                    </div>

                    <div>
                        <label for="ip_address" class="block text-sm font-medium text-slate-700">IP Address</label>
                        <input type="text" id="ip_address" name="ip_address" value="{{ old('ip_address') }}" placeholder="e.g. 192.168.1.50" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('ip_address') aria-invalid="true" aria-describedby="ip_address-error" @enderror>
                        <x-input-error id="ip_address-error" :messages="$errors->get('ip_address')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">Required for ADMS push devices.</p>
                    </div>

                    <div>
                        <label for="port" class="block text-sm font-medium text-slate-700">Port</label>
                        <input type="number" id="port" name="port" value="{{ old('port', 4370) }}" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('port') aria-invalid="true" aria-describedby="port-error" @enderror>
                        <x-input-error id="port-error" :messages="$errors->get('port')" class="mt-1 w-full" />
                    </div>

                    <div>
                        <label for="connection_type" class="block text-sm font-medium text-slate-700">Connection Type *</label>
                        <select id="connection_type" name="connection_type" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('connection_type') aria-invalid="true" aria-describedby="connection_type-error" @enderror>
                            <option value="adms_push" {{ old('connection_type', 'adms_push') == 'adms_push' ? 'selected' : '' }}>adms_push</option>
                            <option value="sdk_pull" {{ old('connection_type') == 'sdk_pull' ? 'selected' : '' }}>sdk_pull</option>
                            <option value="isapi" {{ old('connection_type') == 'isapi' ? 'selected' : '' }}>isapi</option>
                            <option value="biostar_api" {{ old('connection_type') == 'biostar_api' ? 'selected' : '' }}>biostar_api</option>
                            <option value="csv_usb" {{ old('connection_type') == 'csv_usb' ? 'selected' : '' }}>csv_usb</option>
                        </select>
                        <x-input-error id="connection_type-error" :messages="$errors->get('connection_type')" class="mt-1 w-full" />
                    </div>

                    <div>
                        <label for="verification_mode" class="block text-sm font-medium text-slate-700">Verification *</label>
                        {{-- Round 8 fix (Panel + Role): verification_mode is a
                             security setting - only an admin may SET it
                             (change-device-verification-mode gate, same as
                             DeviceController::update()). A non-admin sees the
                             select disabled on Fingerprint only; a crafted
                             POST with any other mode is 403'd in store(). --}}
                        @can('change-device-verification-mode')
                        <select id="verification_mode" name="verification_mode" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('verification_mode') aria-invalid="true" aria-describedby="verification_mode-error" @enderror>
                            @foreach (\App\Models\Device::VERIFICATION_MODES as $value => $label)
                                <option value="{{ $value }}" {{ old('verification_mode', 'fingerprint') == $value ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                        <x-input-error id="verification_mode-error" :messages="$errors->get('verification_mode')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">Default: Thumb only. Dual options need BOTH factors on every punch.</p>
                        <p id="face-warning" class="mt-1 text-xs font-semibold text-red-600 hidden">No face camera on this device. Pick Thumb or Card.</p>
                        @else
                        <select id="verification_mode" name="verification_mode" required disabled class="mt-1 block w-full border-slate-400 bg-slate-100 text-slate-600 rounded-lg shadow-sm min-h-11" @error('verification_mode') aria-invalid="true" aria-describedby="verification_mode-error" @enderror>
                            <option value="fingerprint" selected>{{ \App\Models\Device::VERIFICATION_MODES['fingerprint'] }}</option>
                        </select>
                        <p class="mt-1 text-xs text-slate-600">Only an admin may set a verification mode. New devices start as Thumb only.</p>
                        <p id="face-warning" class="mt-1 text-xs font-semibold text-red-600 hidden">No face camera on this device. Pick Thumb or Card.</p>
                        @endcan
                    </div>

                    <div>
                        <label for="offline_threshold_minutes" class="block text-sm font-medium text-slate-700">Offline threshold (minutes)</label>
                        <input id="offline_threshold_minutes" type="number" name="offline_threshold_minutes" value="{{ old('offline_threshold_minutes') }}" min="1" max="1440" placeholder="Use global ({{ \App\Services\DeviceSettings::threshold() }} min)" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('offline_threshold_minutes') aria-invalid="true" aria-describedby="offline_threshold_minutes-error" @enderror>
                        <x-input-error id="offline_threshold_minutes-error" :messages="$errors->get('offline_threshold_minutes')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">Leave empty to use the global default from Device Settings ({{ \App\Services\DeviceSettings::threshold() }} minutes).</p>
                    </div>

                    <div>
                        <label class="inline-flex items-center min-h-11 cursor-pointer py-2">
                            <input type="hidden" name="offline_alerts_enabled" value="0">
                            <input type="checkbox" name="offline_alerts_enabled" value="1" {{ old('offline_alerts_enabled', true) ? 'checked' : '' }} class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
                            <span class="ml-2 text-sm text-slate-700">Offline alerts enabled for this device</span>
                        </label>
                    </div>

                    <div>
                        <label class="inline-flex items-center min-h-11 cursor-pointer py-2">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" {{ old('is_active', true) ? 'checked' : '' }} class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
                            <span class="ml-2 text-sm text-slate-700">Active</span>
                        </label>
                    </div>

                    {{-- ADMS comm key (2026-12-06; mandatory for ADMS
                         2026-12-09, Group F R1): per-device shared
                         secret. Sirf hash store hota hai - key kabhi
                         save ya dobara dikhayi nahi deti. ADMS device
                         par key lazmi hai (min 8 chars); require
                         hamesha on hota hai. --}}
                    <div>
                        <label for="comm_key" class="block text-sm font-medium text-slate-700">ADMS comm key (required for ADMS devices)</label>
                        <input id="comm_key" type="password" name="comm_key" value="" autocomplete="new-password" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('comm_key') aria-invalid="true" aria-describedby="comm_key-error" @enderror>
                        <x-input-error id="comm_key-error" :messages="$errors->get('comm_key')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">Only the key's hash is stored; the key itself is never shown again. Set the same key on the machine (Menu &gt; Comm.) or pushes are refused.</p>
                    </div>

                    <div>
                        <label class="inline-flex items-center min-h-11 cursor-pointer py-2">
                            <input type="hidden" name="require_comm_key" value="0">
                            <input type="checkbox" name="require_comm_key" value="1" {{ old('require_comm_key') ? 'checked' : '' }} class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
                            <span class="ml-2 text-sm text-slate-700">Require the comm key on every push (strict - a push without a matching key is refused)</span>
                        </label>
                    </div>

                    <div class="flex gap-3">
                        <x-primary-button>Save Device</x-primary-button>
                        <a href="{{ route('devices.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50 self-center">Cancel</a>
                    </div>
                </form>

                <script nonce="{{ $cspNonce ?? '' }}">
                    // Dual verification (2026-12-04): the K40 Pro has no
                    // face camera - warn the admin live when a Face mode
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
