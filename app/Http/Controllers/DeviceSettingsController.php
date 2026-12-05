<?php
// Device Offline Alert ki global setting — kitni der baad device ko offline mana jaye.
namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\DeviceSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Device Settings (2026-12-04): Device Offline Alert ke global defaults.
 * Sirf Admin/IT (gate manage-devices, wahi jo Devices pages par hai).
 * Har device ki apni override (threshold + alert on/off) device edit form
 * par hoti hai aur in globals par haavi rehti hai.
 *
 * storage/app/device-settings.json mein save hota hai (DeviceSettings service)
 * — koi database table nahi, aur yahan koi secret nahi hai.
 */
class DeviceSettingsController extends Controller
{
    /**
     * Device Offline Alert ki global defaults dikhata hai.
     */
    public function index(): View
    {
        Gate::authorize('manage-devices');
        // Global defaults dikhata hai — per-device override device edit form par hoti hai.
        return view('device-settings.index', [
            'settings' => DeviceSettings::all(),
        ]);
    }

    /**
     * Device Offline Alert ki global defaults save karta hai; save karna audit hota hai.
     */
    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('manage-devices');

        $validated = $request->validate([
            'offline_threshold_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'offline_alerts_enabled' => ['nullable', 'boolean'],
            'offline_alert_include_hr' => ['nullable', 'boolean'],
        ]);

        // Checkbox unchecked ho to submit hi nahi hota — form hidden 0 bhejta hai,
        // lekin boolean() se parhna har haal mein mehfooz hai.
        $validated['offline_alerts_enabled'] = $request->boolean('offline_alerts_enabled');
        $validated['offline_alert_include_hr'] = $request->boolean('offline_alert_include_hr');

        $old = DeviceSettings::all();
        DeviceSettings::save($validated);
        // Purani aur nayi setting audit hoti hai — kis ne kab badla.
        AuditLog::record('device-settings.updated', $request->user(), $old, DeviceSettings::all());
        // Offline check har 5 minute mein chalta hai; device sirf aakhri rabte se offline mana jata hai, ping se kabhi nahi.
        return back()->with('success', 'Device settings saved. The offline check runs every 5 minutes; devices are flagged from their last contact only, never by ping.');
    }
}
