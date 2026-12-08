{{--
    devices/partials/adms-security-warning.blade.php (Group F, 2026-12-09).

    Blocking warning for an ADMS device that is not fully secured
    (no comm key, key not required, no IP, or still on the legacy
    grace path). Shown on the device detail page, the edit page and
    as a badge on the index. English only, short - the exact steps
    to secure the device are in the list, so the admin never has to
    guess what "secure" means.
--}}
@if($device->connection_type === 'adms_push' && count($device->admsSecurityIssues()) > 0)
    <div class="rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800 shadow-sm">
        <p class="font-semibold">ADMS security incomplete - anyone who knows this serial can fake punches until this is fixed.</p>
        <ul class="mt-2 list-disc pl-5 space-y-1">
            @if(in_array('comm_key', $device->admsSecurityIssues(), true))
                <li>No comm key set, or the key is not required. Set one below.</li>
            @endif
            @if(in_array('ip_address', $device->admsSecurityIssues(), true))
                <li>No IP set. Set the device IP below.</li>
            @endif
            @if(in_array('legacy', $device->admsSecurityIssues(), true))
                <li>Legacy device - pushes are still accepted until it is secured.</li>
            @endif
        </ul>
        <ol class="mt-2 list-decimal pl-5 space-y-1">
            <li>On the machine: Menu &gt; Comm. &gt; set a Comm Key (min 8 chars) and a fixed IP address. Note both.</li>
            <li>Here: Edit this device, enter the same IP and the same comm key, tick "Require the comm key", save.</li>
            <li>Test one punch, then check Ingestion status. If punches are refused, the machine is not sending the key - keep this warning open and report it.</li>
        </ol>
    </div>
@endif
