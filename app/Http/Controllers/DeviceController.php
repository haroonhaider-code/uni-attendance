<?php
// Devices (biometric machines) banane, badalne aur test karne ka controller — Admin/IT.
namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Device;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Database\QueryException;
/**
 * Devices (biometric machines) banane, badalne aur test karne ka controller — Admin/IT.
 * Verification mode security setting hai — sirf Admin set ya badal sakta hai.
 */
class DeviceController extends Controller
{
    /**
     * Devices ki list dikhata hai — naam, brand ya serial se search bhi hoti hai (20 per page).
     */
    public function index(Request $request)
    {
        Gate::authorize('manage-devices');
        $search = $request->input('search');

        $devices = Device::query()
            ->when($search, function ($query) use ($search) {
                $query->where('name', 'like', '%' . $search . '%')
                    ->orWhere('brand', 'like', '%' . $search . '%')
                    ->orWhere('serial', 'like', '%' . $search . '%');
            })
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('devices.index', [
            'devices' => $devices,
            'search' => $search,
        ]);
    }
    /**
     * Naya device banane ka form dikhata hai.
     */
    public function create()
    {
        Gate::authorize('manage-devices');
        return view('devices.create');
    }
    /**
     * Naya device banata hai — naam/brand lazmi, serial unique, port default 4370.
     */
    public function store(Request $request)
    {
        Gate::authorize('manage-devices');
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'brand' => 'required|string|max:255',
            'model' => 'nullable|string|max:255',
            // '__null_device__' punch dedup index ka sentinel hai — NULL device_serial
            // ki jagah yeh value likhi jati hai (migration 180400). Agar kisi asli device
            // ka serial yahi hota to woh har NULL-serial punch se takra jata, index
            // aur dedupe dono mein. Is liye yeh value kabhi asli serial nahi ban sakti.
            // Yeh rule is liye hai taake dedupe kabhi ghalat punch na giraye.
            // Serial unique bhi hai — do devices ka aik serial nahi ho sakta.
            'serial' => 'nullable|string|max:255|not_in:__null_device__|unique:devices,serial',
            'ip_address' => 'nullable|ip|required_if:connection_type,adms_push',
            'port' => 'nullable|integer|min:1|max:65535',
            'connection_type' => 'required|in:adms_push,sdk_pull,isapi,biostar_api,csv_usb',
            // Dual verification (2026-12-04): form par select box — Thumb only (default),
            // Card only, Face only, Fingerprint + Card, Face + Card. Face wale options
            // ke liye face-capable device chahiye (K40 Pro mein face camera nahi hai —
            // form warning deta hai, lekin value phir bhi accept hoti hai taake
            // aane wala device bina code change ke istemal ho sake).
            // Default hamesha fingerprint (Thumb only) hai.
            'verification_mode' => 'nullable|in:fingerprint,card,face,fingerprint_card,face_card',
            // Device Offline Alert (2026-12-04): har device ki apni threshold
            // (null ho to Device Settings ka global default) aur alert on/off.
            // Threshold 1 se 1440 minute (24 ghante) ke beech hoti hai.
            'offline_threshold_minutes' => 'nullable|integer|min:1|max:1440',
            'offline_alerts_enabled' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ]);

        $data['port'] = $data['port'] ?? 4370;
        // verification_mode security setting hai — sirf Admin SET kar sakta hai
        // (gate change-device-verification-mode, sirf Admin). update() pehle se
        // ghair-Admin ki mode CHANGE par 403 deta tha; store() koi bhi mode
        // accept kar leta tha, to IT fingerprint_card / face / face_card par
        // device bana sakta tha. Ghair-Admin default ke ilawa kuch mange to
        // seedha 403 milta hai; mode na likha ho to neeche default lag jata hai.
        // Yeh gate sirf Admin ke liye hai — IT ya HR isay badal nahi sakte.
        // Yeh check save se pehle is liye hai taake ghalat mode kabhi save na ho.
        if (($request->input('verification_mode') ?? 'fingerprint') !== 'fingerprint'
            && ! Gate::allows('change-device-verification-mode')) {
            abort(403, 'Only an admin may set a device verification mode — new devices start as Thumb (Fingerprint) only.');
        }
        $data['verification_mode'] = $data['verification_mode'] ?? 'fingerprint';
        $data['offline_threshold_minutes'] = $data['offline_threshold_minutes'] ?? null;
        $data['offline_alerts_enabled'] = $request->boolean('offline_alerts_enabled');
        $data['is_active'] = $request->boolean('is_active');

        try {
            $device = Device::create($data);
        } catch (QueryException $e) {
            // Unique rule pehle check karta hai, phir save — beech mein koi aur wahi serial
            // daal de to database ka unique index rokta hai; usay 500 ki bajaye seedha
            // duplicate error dikhaya jata hai.
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withInput()->withErrors(['serial' => 'A device with this serial already exists.']);
            }
            throw $e;
        }

        AuditLog::record('device.created', $device, null, $device->toArray());

        return redirect()->route('devices.index')
            ->with('success', 'Device added.');
    }

    /**
     * Device khud dikhane ki bajaye seedha edit page par bhejta hai.
     */
    public function show(Device $device)
    {
        Gate::authorize('manage-devices');
        return redirect()->route('devices.edit', $device);
    }
    /**
     * Device edit karne ka form dikhata hai.
     */
    public function edit(Device $device)
    {
        Gate::authorize('manage-devices');
        return view('devices.edit', ['device' => $device]);
    }
    /**
     * Device badalta hai — mode sirf Admin badal sakta hai, baqi fields IT bhi.
     */
    public function update(Request $request, Device $device)
    {
        Gate::authorize('manage-devices');
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'brand' => 'required|string|max:255',
            'model' => 'nullable|string|max:255',
            // Dekhein store() — dedup sentinel '__null_device__' kabhi asli serial nahi ban sakta.
            // Yahan apna purana serial dobara rakhna bhi chalega (unique rule khud ko ignore karta hai).
            'serial' => 'nullable|string|max:255|not_in:__null_device__|unique:devices,serial,' . $device->id,
            'ip_address' => 'nullable|ip|required_if:connection_type,adms_push',
            'port' => 'nullable|integer|min:1|max:65535',
            'connection_type' => 'required|in:adms_push,sdk_pull,isapi,biostar_api,csv_usb',
            // Dual verification (2026-12-04): dekhein store() — wahi 5 options; Admin
            // kisi bhi waqt kisi device ka dual mode on/off kar sakta hai.
            // Mode badalna audit hota hai (neeche device.verification_mode_changed).
            'verification_mode' => 'nullable|in:fingerprint,card,face,fingerprint_card,face_card',
            // Device Offline Alert (2026-12-04): dekhein store() — wahi per-device
            // threshold override + alert on/off.
            'offline_threshold_minutes' => 'nullable|integer|min:1|max:1440',
            'offline_alerts_enabled' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ]);

        $data['port'] = $data['port'] ?? 4370;
        // RAW bheja gaya verification_mode stored mode se compare hota hai — null ka matlab
        // field bheja hi nahi gaya (unchanged), usay kabhi default 'fingerprint' na samjha jaye.
        // Purana code ghair-maujood field ko pehle 'fingerprint' bana deta tha, to IT jab
        // dual-mode device ka koi aur field badalta tha to bina change kiye 403 mil jata tha.
        // Is liye null hamesha "koi tabdeeli nahi" hota hai.
        // Mode wahi rehta hai jo pehle se stored hai, jab tak naya mode saaf bheja na jaye.
        // Yeh check mode badalne wale 403 se pehle hona lazmi hai.
        $submittedMode = $request->input('verification_mode');
        $data['verification_mode'] = $submittedMode ?? $device->verification_mode ?? 'fingerprint';
        $data['offline_threshold_minutes'] = $data['offline_threshold_minutes'] ?? null;
        $data['offline_alerts_enabled'] = $request->boolean('offline_alerts_enabled');
        $data['is_active'] = $request->boolean('is_active');

        // verification_mode security setting hai — sirf Admin CHANGE kar sakta hai.
        // IT device ke baqi saare fields badal sakta hai, lekin mode badle to 403 milta hai.
        // Field na bheja gaya ho (null = unchanged) to woh kabhi change nahi samjha jata.
        // Yeh is liye hai taake koi bina ijazat device ko kamzor verification par na le aaye.
        if ($submittedMode !== null && $submittedMode !== ($device->verification_mode ?? 'fingerprint')
            && ! Gate::allows('change-device-verification-mode')) {
            abort(403, 'Only an admin may change a device verification mode — IT may edit the other device fields.');
        }

        $old = $device->toArray();
        $oldMode = $device->verification_mode;
        $oldAlertsEnabled = (bool) ($device->offline_alerts_enabled ?? true);
        try {
            $device->update($data);
        } catch (QueryException $e) {
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withInput()->withErrors(['serial' => 'A device with this serial already exists.']);
            }
            throw $e;
        }

        AuditLog::record('device.updated', $device, $old, $device->fresh()->toArray());

        // Device Offline Alert (2026-12-04): device ka alert on/off karna monitoring
        // ki tabdeeli hai — isay alag se audit kiya jata hai, taake saaf nazar aaye.
        // Generic device.updated diff ke andar yeh baat dab jati.
        if ((bool) ($device->fresh()->offline_alerts_enabled ?? true) !== $oldAlertsEnabled) {
            AuditLog::record('device.offline_alerts_changed', $device, ['offline_alerts_enabled' => $oldAlertsEnabled], [
                'offline_alerts_enabled' => $device->fresh()->offline_alerts_enabled,
                'device_name' => $device->name,
            ]);
        }

        // Dual verification (2026-12-04): mode badalna security setting ki tabdeeli hai —
        // isay alag se audit kiya jata hai, sirf generic device.updated diff mein nahi,
        // taake audit log mein saaf nazar aaye ke kis ne kab device ko dual verification
        // par lagaya ya hataya.
        if (($device->fresh()->verification_mode ?? 'fingerprint') !== ($oldMode ?? 'fingerprint')) {
            AuditLog::record('device.verification_mode_changed', $device, ['verification_mode' => $oldMode], [
                'verification_mode' => $device->fresh()->verification_mode,
                'device_name' => $device->name,
            ]);
        }

        return redirect()->route('devices.index')
            ->with('success', 'Device updated.');
    }
    /**
     * Device delete karta hai — punch history wala device delete nahi hota.
     */
    public function destroy(Device $device)
    {
        Gate::authorize('manage-devices');

        // Jis device ke punch maujood hon, woh delete nahi ho sakta — uska serial hi
        // punches ko machine se jorta hai (delete par FK serial null kar deta hai,
        // to history se pata hi nahi chalta ke punch kis device ne lagaya tha).
        // Aise device ko deactivate karein (is_active = false); record aur punch rehte hain.
        // Yeh is liye hai taake attendance history kabhi be-nishan na ho.
        if ($device->serial && \App\Models\AttendancePunch::where('device_serial', $device->serial)->exists()) {
            return back()->withErrors([
                'device' => 'This device has punch history — it cannot be deleted (its punches would lose their device). Deactivate the device instead (is_active = false).',
            ]);
        }

        $old = $device->toArray();
        $device->delete();

        AuditLog::record('device.deleted', $device, $old, null);

        return redirect()->route('devices.index')
            ->with('success', 'Device deleted.');
    }
    // Connection test — sirf config check, koi ping/TCP probe nahi; on-site nateeja alag se record hota hai.
    /**
     * Connection test — SIRF CONFIG CHECK hai (Admin fix, role testing 2026-12-03).
     *
     * Yeh server campus LAN tak nahi pahunch sakta, is liye NO ping aur NO
     * TCP probe (port 4370) nahi lagayi jati — yahan se probe hamesha fail
     * hogi aur kuch sabit nahi karegi. Test sirf saved config check karta hai
     * (IP maujood + sahi, port range mein, brand/model likhe hon, connection
     * type maloom ho, ADMS push ki IP ho, koi duplicate IP na ho) aur Admin ka
     * ON-SITE nateeja record karta hai (K40 Pro par campus LAN mein haath se test).
     * Nateeja "config-validated" keh kar audit hota hai, kabhi "online" keh kar nahi:
     * last_seen_at jaan boojh kar nahi chheri jati — sirf asli ingestion run hi
     * usay badal sakta hai (dekhein DeviceIngestionController / IngestDevicePunches, abhi stub hai).
     * Yeh test device ke online hone ka saboot nahi hai — sirf config sahi hone ka.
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
                'device' => 'Config check FAILED for ' . $device->name . ' — failed: ' . implode(', ', $failed) . '. Fix the device config first; this is not a live reachability result.',
            ]);
        }

        $onSiteText = $onSiteResult === 'reachable_on_site'
            ? 'On-site result recorded: reachable on the campus LAN (admin-tested).'
            : ($onSiteResult === 'not_reachable_on_site'
                ? 'On-site result recorded: NOT reachable on the campus LAN (admin-tested) — check the device, cable and LAN before relying on it.'
                : 'No on-site result recorded yet — test the device by hand on the campus LAN and record the result here.');

        return back()->with(
            'success',
            'Config validated for ' . $device->name . ' (IP, port ' . $device->port . ', brand/model, connection type). This does NOT mean the device is online. ' . $onSiteText
        );
    }
}
