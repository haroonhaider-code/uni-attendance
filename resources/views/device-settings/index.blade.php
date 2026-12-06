<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">&larr; Back to Dashboard</a>
        <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Device Settings
        </h2>
        <p class="mt-1 text-sm text-slate-600">Global defaults for the Device Offline Alert — per-device overrides live on each device's edit form. The ADMS server address below is what the K40 Pro must be pointed at to push punches.</p>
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

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <h3 class="text-lg font-semibold text-slate-900">Offline alert</h3>
                <p class="mt-1 text-sm text-slate-600">A device counts as OFFLINE when it has not been seen for the threshold below. "Seen" means its last real contact (last punch / heartbeat / ADMS contact) — this server cannot ping the campus LAN, so no live reachability is ever claimed. The check runs every 5 minutes and sends one alert per offline episode (Admin + IT), plus one when the device comes back.</p>

                <form method="POST" action="{{ route('device-settings.update') }}" class="mt-6 space-y-4">
                    @csrf
                    <p class="text-xs text-slate-600">* Required</p>

                    <div>
                        <label for="offline_threshold_minutes" class="block text-sm font-medium text-slate-700">Offline threshold (minutes) *</label>
                        <input id="offline_threshold_minutes" type="number" name="offline_threshold_minutes" value="{{ old('offline_threshold_minutes', $settings['offline_threshold_minutes'] ?? 15) }}" min="1" max="1440" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                        <p class="mt-1 text-xs text-slate-600">Default 15 minutes. A device whose threshold is set on its own edit form uses that value instead of this one.</p>
                    </div>

                    <div>
                        <label class="inline-flex items-center">
                            <input type="hidden" name="offline_alerts_enabled" value="0">
                            <input type="checkbox" name="offline_alerts_enabled" value="1" {{ old('offline_alerts_enabled', $settings['offline_alerts_enabled'] ?? true) ? 'checked' : '' }} class="rounded border-slate-300 text-sky-700 shadow-sm focus:ring-sky-500">
                            <span class="ml-2 text-sm text-slate-700">Offline alerts enabled (global switch — a device must also have its own alert switch on)</span>
                        </label>
                    </div>

                    <div>
                        <label class="inline-flex items-center">
                            <input type="hidden" name="offline_alert_include_hr" value="0">
                            <input type="checkbox" name="offline_alert_include_hr" value="1" {{ old('offline_alert_include_hr', $settings['offline_alert_include_hr'] ?? false) ? 'checked' : '' }} class="rounded border-slate-300 text-sky-700 shadow-sm focus:ring-sky-500">
                            <span class="ml-2 text-sm text-slate-700">Also notify HR on offline alerts (Admin + IT always get the alert)</span>
                        </label>
                    </div>

                    {{-- ADMS server (2026-12-06): the address the K40 Pro is pointed
                         at. IP khaali ho to status page par "not set" dikhta hai. --}}
                    <h3 class="pt-4 text-lg font-semibold text-slate-900">ADMS server (K40 Pro push)</h3>
                    <p class="mt-1 text-sm text-slate-600">The address the device must be pointed at (Menu &rarr; Comm &rarr; Cloud Server Setting). The device pushes punches to this server; the /iclock/cdata path is fixed in the device firmware and is not part of the setting.</p>

                    <div>
                        <label for="adms_server_ip" class="block text-sm font-medium text-slate-700">ADMS server IP (this server on the campus LAN)</label>
                        <input id="adms_server_ip" type="text" name="adms_server_ip" value="{{ old('adms_server_ip', $settings['adms_server_ip'] ?? '') }}" placeholder="e.g. 192.168.1.10" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                        <p class="mt-1 text-xs text-slate-600">The LAN IP of this server. Leave empty until the server has a fixed LAN IP — the ingestion-status page shows "not set" until then.</p>
                    </div>

                    <div>
                        <label for="adms_server_port" class="block text-sm font-medium text-slate-700">ADMS server port</label>
                        <input id="adms_server_port" type="number" name="adms_server_port" value="{{ old('adms_server_port', $settings['adms_server_port'] ?? 8000) }}" min="1" max="65535" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                        <p class="mt-1 text-xs text-slate-600">The port this app's web server listens on — 8000 for <code>php artisan serve</code>, 80/443 behind a web server.</p>
                    </div>

                    <div>
                        <label for="adms_punch_window_minutes" class="block text-sm font-medium text-slate-700">Punch window (minutes) *</label>
                        <input id="adms_punch_window_minutes" type="number" name="adms_punch_window_minutes" value="{{ old('adms_punch_window_minutes', $settings['adms_punch_window_minutes'] ?? 15) }}" min="1" max="1440" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                        <p class="mt-1 text-xs text-slate-600">A pushed punch is accepted only within this many minutes of the server time. Default 15. Widen it for a store-and-forward catch-up after an outage — the device clock must still be correct (PKT, NTP).</p>
                    </div>

                    <div class="flex gap-3">
                        <button type="submit" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Save Device Settings</button>
                        <a href="{{ route('devices.index') }}" class="inline-flex items-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 self-center">Back to Devices</a>
                    </div>
                </form>
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <h3 class="text-lg font-semibold text-slate-900">Email for offline alerts</h3>
                <p class="mt-1 text-sm text-slate-600">Offline alerts also go by email (Admin + IT) — the per-alert email switch lives on the @can('manage-email-settings')<a href="{{ route('email-settings.index') }}" class="text-sky-700 underline">Email Settings</a>@else<span class="text-slate-700">Email Settings (admin only)</span>@endcan page ("Device offline alert"). While SMTP is not configured yet, the email is logged as pending and the in-app notification is still shown — no email is ever faked as sent.</p>
            </div>

        </div>
    </div>
</x-app-layout>
