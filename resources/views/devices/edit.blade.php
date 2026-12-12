<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Edit Device
        </h1>
        <p class="mt-1 text-sm text-slate-600">Change device details, verification or offline alerts.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">

                @include('devices.partials.adms-security-warning', ['device' => $device])

                @if ($errors->any())
                    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl mb-4" role="alert">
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
                    <p class="text-xs text-slate-600">* Required</p>

                    <div>
                        <label for="name" class="block text-sm font-medium text-slate-700">Name *</label>
                        <input id="name" type="text" name="name" value="{{ old('name', $device->name) }}" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                        <x-input-error id="name-error" :messages="$errors->get('name')" class="mt-1 w-full" />
                    </div>

                    <div>
                        <label for="brand" class="block text-sm font-medium text-slate-700">Brand *</label>
                        <input id="brand" type="text" name="brand" value="{{ old('brand', $device->brand) }}" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('brand') aria-invalid="true" aria-describedby="brand-error" @enderror>
                        <x-input-error id="brand-error" :messages="$errors->get('brand')" class="mt-1 w-full" />
                    </div>

                    <div>
                        <label for="model" class="block text-sm font-medium text-slate-700">Model</label>
                        <input id="model" type="text" name="model" value="{{ old('model', $device->model) }}" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('model') aria-invalid="true" aria-describedby="model-error" @enderror>
                        <x-input-error id="model-error" :messages="$errors->get('model')" class="mt-1 w-full" />
                    </div>

                    <div>
                        <label for="serial" class="block text-sm font-medium text-slate-700">Serial</label>
                        <input id="serial" type="text" name="serial" value="{{ old('serial', $device->serial) }}" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('serial') aria-invalid="true" aria-describedby="serial-error" @enderror>
                        <x-input-error id="serial-error" :messages="$errors->get('serial')" class="mt-1 w-full" />
                    </div>

                    <div>
                        <label for="ip_address" class="block text-sm font-medium text-slate-700">IP Address</label>
                        <input id="ip_address" type="text" name="ip_address" value="{{ old('ip_address', $device->ip_address) }}" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('ip_address') aria-invalid="true" aria-describedby="ip_address-error" @enderror>
                        <x-input-error id="ip_address-error" :messages="$errors->get('ip_address')" class="mt-1 w-full" />
                    </div>

                    <div>
                        <label for="port" class="block text-sm font-medium text-slate-700">Port</label>
                        <input id="port" type="number" name="port" value="{{ old('port', $device->port) }}" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('port') aria-invalid="true" aria-describedby="port-error" @enderror>
                        <x-input-error id="port-error" :messages="$errors->get('port')" class="mt-1 w-full" />
                    </div>

                    <div>
                        {{-- Connection type sirf naam hai (adms_push jaisa code nahi) - value wahi code rehta hai, sirf dikhne mein asaan lafz hain. --}}
                        <label for="connection_type" class="block text-sm font-medium text-slate-700">Connection Type *</label>
                        <select id="connection_type" name="connection_type" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('connection_type') aria-invalid="true" aria-describedby="connection_type-error" @enderror>
                            @foreach (['adms_push' => 'ADMS push', 'sdk_pull' => 'SDK pull', 'isapi' => 'ISAPI', 'biostar_api' => 'BioStar API', 'csv_usb' => 'CSV / USB import'] as $type => $label)
                                <option value="{{ $type }}" {{ old('connection_type', $device->connection_type) == $type ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                        <x-input-error id="connection_type-error" :messages="$errors->get('connection_type')" class="mt-1 w-full" />
                    </div>

                    <div>
                        <label for="verification_mode" class="block text-sm font-medium text-slate-700">Verification *</label>
                        @can('change-device-verification-mode')
                        <select id="verification_mode" name="verification_mode" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('verification_mode') aria-invalid="true" aria-describedby="verification_mode-error" @enderror>
                            @foreach (\App\Models\Device::VERIFICATION_MODES as $value => $label)
                                <option value="{{ $value }}" {{ old('verification_mode', $device->verification_mode ?? 'fingerprint') == $value ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                        <x-input-error id="verification_mode-error" :messages="$errors->get('verification_mode')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">Dual options need BOTH factors on every punch. Changes are audit-logged.</p>
                        @else
                        {{-- Verification mode sirf admin badal sakta hai - baaki users ko band (disabled) select dikhta hai, taake pata chale mode kya hai par badal na sakein. --}}
                        <select id="verification_mode" name="verification_mode" required disabled class="mt-1 block w-full border-slate-400 bg-slate-100 text-slate-600 rounded-lg shadow-sm min-h-11" @error('verification_mode') aria-invalid="true" aria-describedby="verification_mode-error" @enderror>
                            <option value="{{ $device->verification_mode ?? 'fingerprint' }}" selected>{{ \App\Models\Device::VERIFICATION_MODES[$device->verification_mode ?? 'fingerprint'] ?? ($device->verification_mode ?? 'fingerprint') }}</option>
                        </select>
                        <p class="mt-1 text-xs text-slate-600">Only an admin may set a verification mode - ask an admin to change it.</p>
                        @endcan
                        @if($device->faceUnsupportedOnThisDevice())
                            <p class="mt-1 text-xs font-semibold text-red-600">No face camera on this device. Pick Thumb or Card.</p>
                        @endif
                        <p id="face-warning" class="mt-1 text-xs font-semibold text-red-600 hidden">No face camera on this device. Pick Thumb or Card.</p>
                    </div>

                    {{-- Device Offline Alert (2026-12-04): current status
                         (from last contact only - never a ping), per-device
                         threshold override and alert on/off. --}}
                    <div class="border-t border-slate-100 pt-4">
                        <h3 class="text-lg font-semibold text-slate-900">Device offline alert</h3>
                        <p class="mt-3 text-sm text-slate-700">Current status:
                            @if($device->offlineStatus() === 'offline')
                                <span class="inline-flex items-center rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-700 ring-1 ring-inset ring-red-600/30">OFFLINE</span>
                            @elseif($device->offlineStatus() === 'never_seen')
                                <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">Never seen</span>
                            @elseif($device->offlineStatus() === 'inactive')
                                <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">Inactive</span>
                            @else
                                <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">Online</span>
                            @endif
                            <span class="text-slate-600">- last seen {{ $device->last_seen_at ? $device->last_seen_at->format('d M Y, h:i A').' ('.$device->last_seen_at->diffForHumans().')' : 'never' }}, threshold {{ $device->offlineThresholdMinutes() }} min.</span>
                        </p>
                        <label for="offline_threshold_minutes" class="mt-3 block text-sm font-medium text-slate-700">Offline threshold (minutes)</label>
                        <input id="offline_threshold_minutes" type="number" name="offline_threshold_minutes" value="{{ old('offline_threshold_minutes', $device->offline_threshold_minutes) }}" min="1" max="1440" placeholder="Use global ({{ \App\Services\DeviceSettings::threshold() }} min)" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('offline_threshold_minutes') aria-invalid="true" aria-describedby="offline_threshold_minutes-error" @enderror>
                        <x-input-error id="offline_threshold_minutes-error" :messages="$errors->get('offline_threshold_minutes')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">Leave empty to use the global default ({{ \App\Services\DeviceSettings::threshold() }} min). No contact for longer than this flags the device OFFLINE.</p>
                    </div>

                    <div>
                        <label class="inline-flex items-center min-h-11 cursor-pointer py-2">
                            <input type="hidden" name="offline_alerts_enabled" value="0">
                            <input type="checkbox" name="offline_alerts_enabled" value="1" {{ old('offline_alerts_enabled', $device->offline_alerts_enabled ?? true) ? 'checked' : '' }} class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
                            <span class="ml-2 text-sm text-slate-700">Offline alerts enabled for this device</span>
                        </label>
                    </div>

                    <div>
                        <label class="inline-flex items-center min-h-11 cursor-pointer py-2">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" {{ old('is_active', $device->is_active) ? 'checked' : '' }} class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
                            <span class="ml-2 text-sm text-slate-700">Active</span>
                        </label>
                    </div>

                    {{-- ADMS comm key (2026-12-06): key di to naya hash save hota
                         hai; khaali chhoda to key waisi ki waisi rehti hai; clear
                         tick ki to key hat jati hai. Key kabhi dikhayi nahi deti. --}}
                    <div>
                        <label for="comm_key" class="block text-sm font-medium text-slate-700">ADMS comm key</label>
                        <input id="comm_key" type="password" name="comm_key" value="" autocomplete="new-password" placeholder="{{ $device->comm_key_hash ? 'Key is set - leave empty to keep it' : 'No key set' }}" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('comm_key') aria-invalid="true" aria-describedby="comm_key-error" @enderror>
                        <x-input-error id="comm_key-error" :messages="$errors->get('comm_key')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">{{ $device->comm_key_hash ? 'A key is set (only its hash is stored). Enter a new key to replace it.' : 'No key set. Only the hash is stored - the key is never saved or shown.' }}</p>
                    </div>

                    @if($device->comm_key_hash)
                    <div>
                        <label class="inline-flex items-center min-h-11 cursor-pointer py-2">
                            <input type="hidden" name="clear_comm_key" value="0">
                            <input type="checkbox" name="clear_comm_key" value="1" {{ old('clear_comm_key') ? 'checked' : '' }} class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
                            <span class="ml-2 text-sm text-slate-700">Remove the comm key from this device</span>
                        </label>
                    </div>
                    @endif

                    <div>
                        <label class="inline-flex items-center min-h-11 cursor-pointer py-2">
                            <input type="hidden" name="require_comm_key" value="0">
                            <input type="checkbox" name="require_comm_key" value="1" {{ old('require_comm_key', $device->require_comm_key) ? 'checked' : '' }} class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
                            <span class="ml-2 text-sm text-slate-700">Require the comm key on every push (strict - a push without a matching key is refused)</span>
                        </label>
                    </div>

                    <div class="flex gap-3">
                        <x-primary-button>Update Device</x-primary-button>
                        <a href="{{ route('devices.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50 self-center">Cancel</a>
                    </div>
                </form>

                <script nonce="{{ $cspNonce ?? '' }}">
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

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6 mt-6">
                <h3 class="text-lg font-semibold text-slate-900">Connection test (config check + on-site result)</h3>
                <p class="mt-1 text-sm text-slate-600">This server cannot reach the campus LAN. The test checks the stored config only and never claims the device is online. Last Seen: {{ $device->last_seen_at ? $device->last_seen_at->format('d M Y, h:i A') : 'Never - no punch has ever been received from this device' }}.</p>
                <form method="POST" action="{{ route('devices.test-connection', $device) }}" class="mt-4 space-y-4">
                    @csrf
                    <div>
                        <label for="on_site_result" class="block text-sm font-medium text-slate-700">On-site result (tested by hand on the campus LAN)</label>
                        <select id="on_site_result" name="on_site_result" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('on_site_result') aria-invalid="true" aria-describedby="on_site_result-error" @enderror>
                            <option value="not_tested">Not tested on site yet</option>
                            <option value="reachable_on_site">Reachable on site</option>
                            <option value="not_reachable_on_site">Not reachable on site</option>
                        </select>
                        <x-input-error id="on_site_result-error" :messages="$errors->get('on_site_result')" class="mt-1 w-full" />
                    </div>
                    <div>
                        <label for="on_site_note" class="block text-sm font-medium text-slate-700">On-site note</label>
                        <input id="on_site_note" type="text" name="on_site_note" value="{{ old('on_site_note') }}" placeholder="e.g. Pinged from IT office PC, K40 Pro replied" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('on_site_note') aria-invalid="true" aria-describedby="on_site_note-error" @enderror>
                        <x-input-error id="on_site_note-error" :messages="$errors->get('on_site_note')" class="mt-1 w-full" />
                    </div>
                    <div class="flex gap-3">
                        <x-primary-button>Run config check</x-primary-button>
                        <a href="{{ route('devices.ingestion-status', $device) }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-sky-700 underline self-center rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600">Ingestion status</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
