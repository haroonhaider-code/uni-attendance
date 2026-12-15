<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Device;
use App\Support\LikeSearch;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Database\QueryException;

class DeviceController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('manage-devices');
        $search = $request->input('search');
        // Q7 (security audit 2026-12-08): LIKE wildcard escape -
        // `%` ya `_` search mein aaye to woh wildcard na banein.
        // $search khud view ko waisa hi jata hai jaisa user ne
        // likha, query mein sirf $likeSearch istemal hota hai.
        $likeSearch = LikeSearch::pattern((string) $search);

        $devices = Device::query()
            ->when($search, function ($query) use ($likeSearch) {
                $query->whereRaw("LOWER(name) LIKE LOWER(?) ESCAPE '\\'", [$likeSearch])
                    ->orWhereRaw("LOWER(brand) LIKE LOWER(?) ESCAPE '\\'", [$likeSearch])
                    ->orWhereRaw("LOWER(serial) LIKE LOWER(?) ESCAPE '\\'", [$likeSearch]);
            })
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('devices.index', [
            'devices' => $devices,
            'search' => $search,
        ]);
    }

    public function create()
    {
        Gate::authorize('manage-devices');
        return view('devices.create');
    }

    public function store(Request $request)
    {
        Gate::authorize('manage-devices');
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'brand' => 'required|string|max:255',
            'model' => 'nullable|string|max:255',
            // Master Report 7 (Team 2 P1-4): the punch dedup index uses
            // '__null_device__' as the sentinel for a NULL device_serial
            // (migration 180400) - a real device carrying that exact
            // serial would collide with every NULL-serial punch in the
            // index and in the dedupe. The value can never be a real
            // serial now.
            'serial' => 'nullable|string|max:255|not_in:__null_device__|unique:devices,serial',
            'ip_address' => 'nullable|ip|required_if:connection_type,adms_push',
            'port' => 'nullable|integer|min:1|max:65535',
            'connection_type' => 'required|in:adms_push,sdk_pull,isapi,biostar_api,csv_usb',
            // Dual verification (2026-12-04): select box on the form -
            // Thumb only (default), Card only, Face only, Fingerprint +
            // Card, Face + Card. Face options need a face-capable device
            // (the K40 Pro has no face camera - the form warns, the
            // value itself is still accepted so a future device can use
            // it without a code change).
            'verification_mode' => 'nullable|in:fingerprint,card,face,fingerprint_card,face_card',
            // Device Offline Alert (2026-12-04): per-device threshold
            // override (null = global default from Device Settings)
            // and per-device alert on/off.
            'offline_threshold_minutes' => 'nullable|integer|min:1|max:1440',
            'offline_alerts_enabled' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            // ADMS comm key (2026-12-06; mandatory 2026-12-09, Group
            // F R1): per-device shared secret. Plaintext kabhi store
            // nahi hota - sirf SHA-256 hash save hota hai, aur woh
            // bhi mass-assignment se nahi (neeche explicit
            // assignment). ADMS device par key LAZMI hai (min 8
            // chars) aur require_comm_key force-on hai - serial-only
            // push ab ban hi nahi sakta. Non-ADMS device par key
            // optional rehti hai, jaisi pehle thi.
            'comm_key' => [Rule::requiredIf(fn () => $request->input('connection_type') === 'adms_push'), 'nullable', 'string', 'min:8', 'max:255'],
            'require_comm_key' => 'nullable|boolean',
        ]);

        $data['port'] = $data['port'] ?? 4370;
        // Round 8 fix (Panel + Role): verification_mode is a security
        // setting - only an admin may SET it (gate
        // change-device-verification-mode, admin-only). update()
        // already 403s a non-admin mode CHANGE; store() accepted any
        // mode, so IT could create a device already on
        // fingerprint_card / face / face_card. A non-admin asking for
        // anything but the default is refused outright (403); an
        // omitted mode just takes the default below.
        if (($request->input('verification_mode') ?? 'fingerprint') !== 'fingerprint'
            && ! Gate::allows('change-device-verification-mode')) {
            abort(403, 'Only an admin may set a device verification mode - new devices start as Thumb (Fingerprint) only.');
        }
        $data['verification_mode'] = $data['verification_mode'] ?? 'fingerprint';
        $data['offline_threshold_minutes'] = $data['offline_threshold_minutes'] ?? null;
        $data['offline_alerts_enabled'] = $request->boolean('offline_alerts_enabled');
        $data['is_active'] = $request->boolean('is_active');
        // ADMS comm key (2026-12-06): comm_key / require_comm_key
        // mass-assignable nahi hain - $data se nikaal dein (secret
        // create() ke data mein hona hi nahi chahiye). Key neeche
        // explicit assignment se hash hoti hai.
        $commKey = $request->input('comm_key');
        $requireCommKey = $request->boolean('require_comm_key');
        unset($data['comm_key'], $data['require_comm_key']);

        try {
            $device = Device::create($data);
        } catch (QueryException $e) {
            // Master Report 10: the unique:devices,serial rule above
            // is check-then-act - a concurrent insert with the same
            // serial still trips the DB unique index as a raw 500.
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withInput()->withErrors(['serial' => 'A device with this serial already exists.']);
            }
            throw $e;
        }

        // Comm key set karein (explicit assignment only): key di gayi
        // to uska SHA-256 hash save hota hai, plaintext kabhi nahi.
        // Audit log mein hash nahi jata - sirf yeh ke key set hui.
        // Group F (R1, 2026-12-09): ADMS device par require_comm_key
        // force-on hai - checkbox ki value nahi, hamesha 1. Naya
        // device kabhi legacy nahi hota (flag off hi rehta hai).
        $device->require_comm_key = $data['connection_type'] === 'adms_push' ? true : $requireCommKey;
        $device->adms_legacy_insecure = false;
        if (filled($commKey)) {
            $device->comm_key_hash = hash('sha256', (string) $commKey);
        }
        $device->save();

        AuditLog::record('device.created', $device, null, Arr::except($device->toArray(), ['comm_key_hash']));

        return redirect()->route('devices.index')
            ->with('success', 'Device added.');
    }

    public function show(Device $device)
    {
        Gate::authorize('manage-devices');

        // Group C fix (2026-12-06): GET /devices/{id} used to redirect
        // to edit() - there was no devices.show view at all, so the
        // route never returned a 200 detail page (RouteGateCoverageTest
        // expects 'ok' for admin + IT). Same read-only detail pattern
        // as leaves/show (Round 6 P2): show everything, edit nothing.
        return view('devices.show', ['device' => $device]);
    }

    public function edit(Device $device)
    {
        Gate::authorize('manage-devices');
        return view('devices.edit', ['device' => $device]);
    }

    public function update(Request $request, Device $device)
    {
        Gate::authorize('manage-devices');
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'brand' => 'required|string|max:255',
            'model' => 'nullable|string|max:255',
            // Master Report 7 (Team 2 P1-4): see store() - the dedup
            // sentinel '__null_device__' can never be a real serial.
            'serial' => 'nullable|string|max:255|not_in:__null_device__|unique:devices,serial,' . $device->id,
            'ip_address' => 'nullable|ip|required_if:connection_type,adms_push',
            'port' => 'nullable|integer|min:1|max:65535',
            'connection_type' => 'required|in:adms_push,sdk_pull,isapi,biostar_api,csv_usb',
            // Dual verification (2026-12-04): see store() - same 5
            // select-box options; admin can enable/disable dual mode
            // per device at any time.
            'verification_mode' => 'nullable|in:fingerprint,card,face,fingerprint_card,face_card',
            // Device Offline Alert (2026-12-04): see store() - same
            // per-device threshold override + alert on/off.
            'offline_threshold_minutes' => 'nullable|integer|min:1|max:1440',
            'offline_alerts_enabled' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            // ADMS comm key (2026-12-06): see store() - key di to
            // naya hash save hota hai; khaali field = key nahi badli;
            // clear_comm_key tick = key hata do (sirf non-ADMS par -
            // ADMS par clear mana hai, Group F R1). Plaintext kabhi
            // store/log nahi hota. Nayi key min 8 chars ki hoti hai.
            'comm_key' => 'nullable|string|min:8|max:255',
            'require_comm_key' => 'nullable|boolean',
            'clear_comm_key' => 'nullable|boolean',
        ]);

        $data['port'] = $data['port'] ?? 4370;
        // Master Report 8 P1-32: compare the RAW submitted
        // verification_mode against the stored mode - null means the
        // field was not submitted (unchanged), and must NEVER be
        // read as the default 'fingerprint'. The old code defaulted
        // the missing field to 'fingerprint' first, so IT editing
        // any other field of a dual-mode device was 403'd for a
        // "change" they never made.
        $submittedMode = $request->input('verification_mode');
        $data['verification_mode'] = $submittedMode ?? $device->verification_mode ?? 'fingerprint';
        $data['offline_threshold_minutes'] = $data['offline_threshold_minutes'] ?? null;
        $data['offline_alerts_enabled'] = $request->boolean('offline_alerts_enabled');
        $data['is_active'] = $request->boolean('is_active');
        // ADMS comm key (2026-12-06): see store() - mass-assignment
        // se bahar rakhein; key neeche explicit assignment se hash
        // hoti hai, clear tick se hat ti hai.
        $commKey = $request->input('comm_key');
        $requireCommKey = $request->boolean('require_comm_key');
        $clearCommKey = $request->boolean('clear_comm_key');
        unset($data['comm_key'], $data['require_comm_key'], $data['clear_comm_key']);

        // Master Report 8 P1: verification_mode is a security setting
        // - only an admin may CHANGE it. IT may edit every other
        // device field, but a mode change is a 403 for them. A
        // missing field (null = unchanged) is never a change.
        if ($submittedMode !== null && $submittedMode !== ($device->verification_mode ?? 'fingerprint')
            && ! Gate::allows('change-device-verification-mode')) {
            abort(403, 'Only an admin may change a device verification mode - IT may edit the other device fields.');
        }

        // Group F (R1, 2026-12-09): ADMS device ki key hatana mana
        // hai - secured device ko dobara serial-only na banao.
        // Clear tick sirf non-ADMS device par chalta hai. Yeh check
        // update() se PEHLE hai, taake refuse hone par koi field
        // save hi na ho (aadhi edit nahi).
        if (($data['connection_type'] ?? $device->connection_type) === 'adms_push' && $clearCommKey && $device->comm_key_hash !== null) {
            return back()->withInput()->withErrors(['comm_key' => 'The comm key cannot be removed from an ADMS device - it would reopen serial-only access. Set a new key instead.']);
        }

        $old = $device->toArray();
        $oldMode = $device->verification_mode;
        $oldAlertsEnabled = (bool) ($device->offline_alerts_enabled ?? true);
        $oldHadCommKey = $device->comm_key_hash !== null;
        try {
            $device->update($data);
        } catch (QueryException $e) {
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withInput()->withErrors(['serial' => 'A device with this serial already exists.']);
            }
            throw $e;
        }

        // Comm key: explicit assignment only (neeche save). Nayi key
        // di to hash badlo; clear tick hai to hash hata do; khaali
        // field ka matlab hai key waisi ki waisi rahe. (ADMS clear
        // refusal upar hai - yahan tak sirf non-ADMS clear aata hai.)
        $commKeyChanged = false;
        if ($clearCommKey && $device->comm_key_hash !== null) {
            $device->comm_key_hash = null;
            $commKeyChanged = true;
        } elseif (filled($commKey)) {
            $device->comm_key_hash = hash('sha256', (string) $commKey);
            $commKeyChanged = true;
        }
        // Group F (R1, 2026-12-09): ADMS device par key set hai to
        // require_comm_key force-on hai - checkbox off bhi ho to 1
        // hi rehta hai. Key nahi hai to posted value rehti hai
        // (legacy device tab tak grace mein rehta hai).
        $device->require_comm_key = ($data['connection_type'] === 'adms_push' && $device->comm_key_hash !== null) ? true : $requireCommKey;
        // Group F: device secure ho gaya (key + require + IP set -
        // legacy flag khud is check mein nahi aata, warna flag
        // kabhi clear hi na hota) ya ADMS se type badal gaya to
        // legacy flag clear.
        $nowSecure = $data['connection_type'] === 'adms_push'
            && ! empty($device->comm_key_hash)
            && (bool) $device->require_comm_key
            && ! empty($device->ip_address);
        if ($nowSecure || $data['connection_type'] !== 'adms_push') {
            $device->adms_legacy_insecure = false;
        }
        $device->save();

        // Audit log mein hash nahi jata (na old mein, na new mein).
        AuditLog::record('device.updated', $device, Arr::except($old, ['comm_key_hash']), Arr::except($device->fresh()->toArray(), ['comm_key_hash']));

        // Comm key change alag se audit hoti hai - sirf yeh ke key
        // set/clear hui, value kabhi nahi (hash bhi nahi).
        if ($commKeyChanged) {
            AuditLog::record('device.comm_key_changed', $device, ['comm_key_set' => $oldHadCommKey], [
                'comm_key_set' => $device->fresh()->comm_key_hash !== null,
                'device_name' => $device->name,
            ]);
        }

        // Device Offline Alert (2026-12-04): switching a device's
        // alert on/off is a monitoring change - audit it explicitly,
        // like the verification-mode change above.
        if ((bool) ($device->fresh()->offline_alerts_enabled ?? true) !== $oldAlertsEnabled) {
            AuditLog::record('device.offline_alerts_changed', $device, ['offline_alerts_enabled' => $oldAlertsEnabled], [
                'offline_alerts_enabled' => $device->fresh()->offline_alerts_enabled,
                'device_name' => $device->name,
            ]);
        }

        // Dual verification (2026-12-04): a mode change is a security
        // setting change - audit it explicitly, not just inside the
        // generic device.updated diff, so the audit log shows clearly
        // who switched a device to/from dual verification and when.
        if (($device->fresh()->verification_mode ?? 'fingerprint') !== ($oldMode ?? 'fingerprint')) {
            AuditLog::record('device.verification_mode_changed', $device, ['verification_mode' => $oldMode], [
                'verification_mode' => $device->fresh()->verification_mode,
                'device_name' => $device->name,
            ]);
        }

        return redirect()->route('devices.index')
            ->with('success', 'Device updated.');
    }

    public function destroy(Device $device)
    {
        Gate::authorize('manage-devices');

        // Round 3 (Team 1 P2 / Role I-2): a device with punches on file
        // must not be deleted - its serial is the only link from those
        // punches back to the machine (the FK nulls the serial on
        // delete, so the history would lose which device recorded it).
        // Deactivate the device instead; the record and its punches stay.
        if ($device->serial && \App\Models\AttendancePunch::where('device_serial', $device->serial)->exists()) {
            return back()->withErrors([
                'device' => 'This device has punch history - it cannot be deleted (its punches would lose their device). Deactivate the device instead (is_active = false).',
            ]);
        }

        // Q5 fix (security audit, 2026-12-08): delete ke audit mein
        // comm_key ka hash NAHI jata - create / update ki tarah
        // Arr::except, sirf yeh ke device delete hui.
        $old = Arr::except($device->toArray(), ['comm_key_hash']);
        $device->delete();

        AuditLog::record('device.deleted', $device, $old, null);

        return redirect()->route('devices.index')
            ->with('success', 'Device deleted.');
    }

    /**
     * Connection test - CONFIG CHECK ONLY (Admin fix, role testing 2026-12-03).
     *
     * This VM / app server cannot reach the campus LAN, so NO ping and NO
     * TCP probe to port 4370 is attempted here - a probe from this server
     * would always fail and prove nothing. The test validates the stored
     * config instead (IP present + valid, port in range, brand/model set,
     * connection type known, ADMS push has an IP, no duplicate IP) and
     * records the admin's ON-SITE result (tested by hand at the K40 Pro
     * on the campus LAN). The result is audit-logged as "config-validated"
     * and NEVER as "online": last_seen_at is deliberately NOT touched -
     * only a real ingestion run may update it (see
     * DeviceIngestionController / IngestDevicePunches, still a stub).
     */
    public function testConnection(Request $request, Device $device)
    {
        Gate::authorize('manage-devices');

        $input = $request->validate([
            'on_site_result' => 'nullable|in:not_tested,reachable_on_site,not_reachable_on_site',
            'on_site_note' => 'nullable|string|max:500',
        ]);

        $onSiteResult = $input['on_site_result'] ?? 'not_tested';

        $checks = [
            'ip_present' => ! empty($device->ip_address),
            'ip_valid' => ! empty($device->ip_address) && filter_var($device->ip_address, FILTER_VALIDATE_IP) !== false,
            'port_valid' => $device->port >= 1 && $device->port <= 65535,
            'brand_present' => ! empty($device->brand),
            'model_present' => ! empty($device->model),
            'connection_type_known' => in_array($device->connection_type, ['adms_push', 'sdk_pull', 'isapi', 'biostar_api', 'csv_usb'], true),
            'adms_push_has_ip' => $device->connection_type !== 'adms_push' || ! empty($device->ip_address),
            'no_duplicate_ip' => empty($device->ip_address)
                || ! Device::where('ip_address', $device->ip_address)->where('id', '!=', $device->id)->exists(),
        ];

        $failed = array_keys(array_filter($checks, fn ($ok) => ! $ok));
        $passed = $failed === [];

        AuditLog::record('device.connection_tested', $device, null, [
            'verdict' => $passed ? 'config-validated' : 'config-invalid',
            'checks' => $checks,
            'failed_checks' => $failed,
            'on_site_result' => $onSiteResult,
            'on_site_note' => $input['on_site_note'] ?? null,
            'note' => 'Config check only. No ping/TCP probe was made from this server; last_seen_at was NOT changed; this result never means the device is online.',
        ]);

        if (! $passed) {
            return back()->withErrors([
                'device' => 'Config check FAILED for ' . $device->name . ' - failed: ' . implode(', ', $failed) . '. Fix the device config first; this is not a live reachability result.',
            ]);
        }

        $onSiteText = $onSiteResult === 'reachable_on_site'
            ? 'On-site result recorded: reachable on the campus LAN (admin-tested).'
            : ($onSiteResult === 'not_reachable_on_site'
                ? 'On-site result recorded: NOT reachable on the campus LAN (admin-tested) - check the device, cable and LAN before relying on it.'
                : 'No on-site result recorded yet - test the device by hand on the campus LAN and record the result here.');

        return back()->with(
            'success',
            'Config validated for ' . $device->name . ' (IP, port ' . $device->port . ', brand/model, connection type). This does NOT mean the device is online. ' . $onSiteText
        );
    }
}
