<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Ingestion: {{ $device->name }}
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

            {{-- ADMS live (2026-12-06): pushes land at POST /iclock/cdata.
                 STUB banner gaya. Ab jo device push karta hai woh yahan
                 dikhta hai (neeche recent log). SDK pull abhi bhi stub
                 hai (koi SDK library installed nahi), woh job sirf ye
                 record karta hai. --}}
            <div class="overflow-hidden rounded-xl border border-emerald-200 bg-emerald-50 shadow-sm p-6">
                <h3 class="text-lg font-semibold text-emerald-900">ADMS ingestion is live</h3>
                <p class="mt-1 text-sm text-emerald-800">This device pushes its punches to the server (POST /iclock/cdata). A punch appears on the Attendance page as soon as the device pushes it. No pull needed. If a punch does not appear, the log below says why.</p>
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <h3 class="text-lg font-semibold text-slate-900">Point the device at this server</h3>
                @if($admsServerUrl)
                    <p class="mt-1 text-sm text-slate-600">On the K40 Pro: Menu &rarr; Comm &rarr; Cloud Server Setting. Server IP <span class="font-mono font-semibold text-slate-900">{{ $admsServerUrl }}</span> (the /iclock/cdata path is fixed in the firmware). Punch window: {{ $punchWindowMinutes }} minutes. A punch is accepted only within that many minutes of the server time, so the device clock must be correct (PKT, NTP).</p>
                @else
                    <p class="mt-1 text-sm text-slate-600">The ADMS server IP is not set yet. Set it in <a href="{{ route('device-settings.index') }}" class="text-sky-700 underline">Device Settings</a> (the LAN IP of this server, e.g. 192.168.1.10), then enter that address on the device (Menu &rarr; Comm &rarr; Cloud Server Setting). Punch window: {{ $punchWindowMinutes }} minutes.</p>
                @endif
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <h3 class="text-lg font-semibold text-slate-900">Device</h3>
                <dl class="mt-3 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Name</dt><dd class="mt-0.5 font-semibold text-slate-900">{{ $device->name }}</dd></div>
                    <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Brand / Model</dt><dd class="mt-0.5 font-semibold text-slate-900">{{ $device->brand }} {{ $device->model ? '/ ' . $device->model : '' }}</dd></div>
                    <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Serial</dt><dd class="mt-0.5 {{ $device->serial ? 'font-semibold text-slate-900' : 'italic text-slate-400' }}">{{ $device->serial ?? 'Not set' }}</dd></div>
                    <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">IP Address</dt><dd class="mt-0.5 {{ $device->ip_address ? 'font-semibold text-slate-900' : 'italic text-slate-400' }}">{{ $device->ip_address ?? 'Not set' }}</dd></div>
                    <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Port</dt><dd class="mt-0.5 font-semibold text-slate-900">@if($device->ip_address){{ $device->port }}@else<span class="italic font-normal text-slate-400">Not shown. No IP set</span>@endif</dd></div>
                    <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Connection</dt><dd class="mt-0.5 font-semibold text-slate-900">{{ ['adms_push' => 'ADMS push', 'sdk_pull' => 'SDK pull', 'isapi' => 'ISAPI', 'biostar_api' => 'BioStar API', 'csv_usb' => 'CSV / USB import'][$device->connection_type] ?? $device->connection_type }}</dd></div>
                    <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Verification</dt><dd class="mt-0.5 font-semibold text-slate-900">{{ $device->verificationModeLabel() }}</dd></div>
                    <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Last Seen</dt><dd class="mt-0.5 font-semibold text-slate-900">{{ $device->last_seen_at ? $device->last_seen_at->format('d M Y, h:i A') : 'Never. No punch has ever been received' }}</dd></div>
                </dl>
                @if($device->faceUnsupportedOnThisDevice())
                    <p class="mt-3 text-xs font-semibold text-red-600">This device has no face camera. Face verification will not work on K40 Pro.</p>
                @endif
                <p class="mt-3 text-xs text-slate-600">“Last Seen” only changes after a real, successful ingestion run. A config test never changes it.</p>
            </div>

            {{-- On-site next steps (2026-12-06): ADMS live hai. Device ko
                 server IP do, employee ko device par usi ID se enrol
                 karo, punch karo; punch Attendance page par aa jata hai.
                 Neeche recent log batata hai punch kyun nahi aaya. --}}
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <h3 class="text-lg font-semibold text-slate-900">What happens next (on site)</h3>
                <ol class="mt-2 list-decimal pl-5 space-y-1 text-sm text-slate-600">
                    <li>Set the ADMS server IP in Device Settings (above), then enter it on the K40 Pro (Menu &rarr; Comm &rarr; Cloud Server Setting) with ADMS on.</li>
                    <li>Enrol each employee on the device with the SAME employee ID (PIN) as in the software. A punch whose PIN is not an employee here is rejected (see the log below).</li>
                    <li>Punch on the device. The punch appears on the Attendance page within seconds. If it does not, check the log below for the reason (unknown PIN, device clock wrong, duplicate).</li>
                </ol>
                <form method="POST" action="{{ route('devices.ingest', $device) }}" class="mt-4">
                    @csrf
                    <button type="submit" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Request ingestion</button>
                </form>
                <p class="mt-2 text-xs text-slate-600">For an ADMS-push device this button only queues a job that records "nothing to pull". Punches arrive when the device pushes them. For an SDK-pull device the job is the pull attempt (still a stub: no SDK library is installed).</p>
            </div>

            {{-- Recent ingestion log (2026-12-06): har pushed line ka
                 hisaab. Accepted, duplicate ya rejected, wajah ke
                 saath. Punch na aaye to yahi batata hai kyun. --}}
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <h3 class="text-lg font-semibold text-slate-900">Recent pushes from this device</h3>
                @if($recentLogs->isEmpty())
                    <p class="mt-1 text-sm text-slate-600">No pushes received yet. Nothing has arrived from this device since ADMS went live.</p>
                @else
                    <div class="mt-3 overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead>
                                <tr class="text-left text-xs uppercase tracking-wider text-slate-500">
                                    <th class="py-2 pr-3">When</th>
                                    <th class="py-2 pr-3">PIN</th>
                                    <th class="py-2 pr-3">Punch time</th>
                                    <th class="py-2 pr-3">Result</th>
                                    <th class="py-2">Why</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($recentLogs as $log)
                                    <tr class="border-t border-slate-100">
                                        <td class="py-2 pr-3 whitespace-nowrap text-slate-600">{{ $log->created_at->format('d M Y, h:i A') }}</td>
                                        <td class="py-2 pr-3 font-semibold text-slate-900">{{ $log->employee_pin ?? 'Not available' }}</td>
                                        <td class="py-2 pr-3 whitespace-nowrap text-slate-600">{{ $log->punch_time ? $log->punch_time->format('d M Y, h:i A') : 'No punch' }}</td>
                                        <td class="py-2 pr-3 font-semibold {{ $log->result === 'accepted' ? 'text-emerald-700' : ($log->result === 'duplicate' ? 'text-amber-700' : 'text-red-700') }}">{{ $log->resultLabel() }}</td>
                                        <td class="py-2 text-slate-600">{{ $log->reasonLabel() }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            <div>
                <a href="{{ route('devices.index') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Back to Devices</a>
            </div>

        </div>
    </div>
</x-app-layout>
