<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\DeviceSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Device Settings (2026-12-04): global defaults for the Device
 * Offline Alert. Admin/IT only (gate `manage-devices`, same as the
 * Devices pages). Per-device overrides (threshold + alert on/off)
 * live on the device edit form and win over these globals.
 *
 * ADMS (2026-12-06): also holds the server address the K40 Pro must
 * be pointed at (LAN IP + port) and the punch-time window — shown on
 * the ingestion-status page so the on-site setup copies one value.
 *
 * Saved to storage/app/device-settings.json (DeviceSettings service)
 * — no database table, no secrets here.
 */
class DeviceSettingsController extends Controller
{
    public function index(): View
    {
        Gate::authorize('manage-devices');

        return view('device-settings.index', [
            'settings' => DeviceSettings::all(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('manage-devices');

        $validated = $request->validate([
            'offline_threshold_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'offline_alerts_enabled' => ['nullable', 'boolean'],
            'offline_alert_include_hr' => ['nullable', 'boolean'],
            // ADMS (2026-12-06): the LAN address the device is
            // pointed at + the punch window. IP is nullable (not set
            // yet); the service clamps port/window into range.
            'adms_server_ip' => ['nullable', 'ip'],
            'adms_server_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'adms_punch_window_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
        ]);

        // Checkboxes do not submit when unchecked — the form sends a
        // hidden 0, but boolean() is the safe read either way.
        $validated['offline_alerts_enabled'] = $request->boolean('offline_alerts_enabled');
        $validated['offline_alert_include_hr'] = $request->boolean('offline_alert_include_hr');

        $old = DeviceSettings::all();
        DeviceSettings::save($validated);

        AuditLog::record('device-settings.updated', $request->user(), $old, DeviceSettings::all());

        return back()->with('success', 'Device settings saved. The offline check runs every 5 minutes; devices are flagged from their last contact only, never by ping.');
    }
}
