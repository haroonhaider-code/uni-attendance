<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">&larr; Back to Dashboard</a>
        <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Device Settings
        </h1>
        <p class="mt-1 text-sm text-slate-600">Global defaults for the offline alert.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            @if ($errors->any())
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl" role="alert">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <h3 class="text-lg font-semibold text-slate-900">Offline alert</h3>
                <p class="mt-1 text-sm text-slate-600">OFFLINE means no contact for the minutes below. One alert per episode.</p>

                <form method="POST" action="{{ route('device-settings.update') }}" class="mt-6 space-y-4">
                    @csrf
                    <p class="text-xs text-slate-600">* Required</p>

                    <div>
                        <label for="offline_threshold_minutes" class="block text-sm font-medium text-slate-700">Offline threshold (minutes) *</label>
                        <input id="offline_threshold_minutes" type="number" name="offline_threshold_minutes" value="{{ old('offline_threshold_minutes', $settings['offline_threshold_minutes'] ?? 15) }}" min="1" max="1440" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('offline_threshold_minutes') aria-invalid="true" aria-describedby="offline_threshold_minutes-error" @enderror>
                        <x-input-error id="offline_threshold_minutes-error" :messages="$errors->get('offline_threshold_minutes')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">Default 15 minutes. A per-device threshold overrides this.</p>
                    </div>

                    <div>
                        <label class="inline-flex items-center min-h-11 cursor-pointer py-2">
                            <input type="hidden" name="offline_alerts_enabled" value="0">
                            <input type="checkbox" name="offline_alerts_enabled" value="1" {{ old('offline_alerts_enabled', $settings['offline_alerts_enabled'] ?? true) ? 'checked' : '' }} class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
                            <span class="ml-2 text-sm text-slate-700">Offline alerts enabled (each device needs its own switch on too)</span>
                        </label>
                    </div>

                    <div>
                        <label class="inline-flex items-center min-h-11 cursor-pointer py-2">
                            <input type="hidden" name="offline_alert_include_hr" value="0">
                            <input type="checkbox" name="offline_alert_include_hr" value="1" {{ old('offline_alert_include_hr', $settings['offline_alert_include_hr'] ?? false) ? 'checked' : '' }} class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
                            <span class="ml-2 text-sm text-slate-700">Also notify HR on offline alerts (Admin + IT always get the alert)</span>
                        </label>
                    </div>

                    {{-- ADMS server (2026-12-06): the address the K40 Pro is pointed
                         at. IP khaali ho to status page par "not set" dikhta hai. --}}
                    <h3 class="pt-4 text-lg font-semibold text-slate-900">ADMS server (K40 Pro push)</h3>
                    <p class="mt-1 text-sm text-slate-600">Point the device at this address (Menu, Comm, Cloud Server Setting).</p>

                    <div>
                        <label for="adms_server_ip" class="block text-sm font-medium text-slate-700">ADMS server IP (this server on the campus LAN)</label>
                        <input id="adms_server_ip" type="text" name="adms_server_ip" value="{{ old('adms_server_ip', $settings['adms_server_ip'] ?? '') }}" placeholder="e.g. 192.168.1.10" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('adms_server_ip') aria-invalid="true" aria-describedby="adms_server_ip-error" @enderror>
                        <x-input-error id="adms_server_ip-error" :messages="$errors->get('adms_server_ip')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">Leave empty until this server has a fixed LAN IP.</p>
                    </div>

                    <div>
                        <label for="adms_server_port" class="block text-sm font-medium text-slate-700">ADMS server port</label>
                        <input id="adms_server_port" type="number" name="adms_server_port" value="{{ old('adms_server_port', $settings['adms_server_port'] ?? 8000) }}" min="1" max="65535" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('adms_server_port') aria-invalid="true" aria-describedby="adms_server_port-error" @enderror>
                        <x-input-error id="adms_server_port-error" :messages="$errors->get('adms_server_port')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">8000 for local serve, 80/443 behind a web server.</p>
                    </div>

                    <div>
                        <label for="adms_punch_window_minutes" class="block text-sm font-medium text-slate-700">Punch window (minutes) *</label>
                        <input id="adms_punch_window_minutes" type="number" name="adms_punch_window_minutes" value="{{ old('adms_punch_window_minutes', $settings['adms_punch_window_minutes'] ?? 15) }}" min="1" max="1440" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('adms_punch_window_minutes') aria-invalid="true" aria-describedby="adms_punch_window_minutes-error" @enderror>
                        <x-input-error id="adms_punch_window_minutes-error" :messages="$errors->get('adms_punch_window_minutes')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">Default 15 minutes. Keep the device clock correct.</p>
                    </div>

                    <div class="flex gap-3">
                        <x-primary-button>Save Device Settings</x-primary-button>
                        <a href="{{ route('devices.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50 self-center">Back to Devices</a>
                    </div>
                </form>
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <h3 class="text-lg font-semibold text-slate-900">Email for offline alerts</h3>
                <p class="mt-1 text-sm text-slate-600">Offline alerts also go by email (Admin + IT) - switch on the @can('manage-email-settings')<a href="{{ route('email-settings.index') }}" class="text-sky-700 underline rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600">Email Settings</a>@else<span class="text-slate-700">Email Settings (admin only)</span>@endcan page.</p>
            </div>

        </div>
    </div>
</x-app-layout>
