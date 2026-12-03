<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Device;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DeviceController extends Controller
{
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
            'serial' => 'nullable|string|max:255|unique:devices,serial',
            'ip_address' => 'nullable|ip',
            'port' => 'nullable|integer|min:1|max:65535',
            'connection_type' => 'required|in:adms_push,sdk_pull,isapi,biostar_api,csv_usb',
            'is_active' => 'nullable|boolean',
        ]);

        $data['port'] = $data['port'] ?? 4370;
        $data['is_active'] = $request->boolean('is_active');

        $device = Device::create($data);

        AuditLog::record('device.created', $device, null, $device->toArray());

        return redirect()->route('devices.index')
            ->with('success', 'Device add ho gaya.');
    }

    public function show(Device $device)
    {
        Gate::authorize('manage-devices');
        return redirect()->route('devices.edit', $device);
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
            'serial' => 'nullable|string|max:255|unique:devices,serial,' . $device->id,
            'ip_address' => 'nullable|ip',
            'port' => 'nullable|integer|min:1|max:65535',
            'connection_type' => 'required|in:adms_push,sdk_pull,isapi,biostar_api,csv_usb',
            'is_active' => 'nullable|boolean',
        ]);

        $data['port'] = $data['port'] ?? 4370;
        $data['is_active'] = $request->boolean('is_active');

        $old = $device->toArray();
        $device->update($data);

        AuditLog::record('device.updated', $device, $old, $device->fresh()->toArray());

        return redirect()->route('devices.index')
            ->with('success', 'Device update ho gaya.');
    }

    public function destroy(Device $device)
    {
        Gate::authorize('manage-devices');
        $old = $device->toArray();
        $device->delete();

        AuditLog::record('device.deleted', $device, $old, null);

        return redirect()->route('devices.index')
            ->with('success', 'Device delete ho gaya.');
    }
}
