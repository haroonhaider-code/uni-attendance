<?php

namespace App\Http\Controllers;

use App\Jobs\IngestDevicePunches;
use App\Models\AuditLog;
use App\Models\Device;
use Illuminate\Support\Facades\Gate;

class DeviceIngestionController extends Controller
{
    /**
     * Ingestion status page (STUB — Admin fix, role testing 2026-12-03).
     * Shows the device config, last_seen_at and the honest stub state:
     * no punch has ever been pulled from any device by this app.
     */
    public function status(Device $device)
    {
        Gate::authorize('manage-devices');

        return view('devices.ingestion-status', ['device' => $device]);
    }

    /**
     * Request an ingestion run (STUB).
     * Only queues IngestDevicePunches, whose handle() logs
     * "ingestion not yet live — on-site K40 Pro test pending" and writes
     * nothing. No punches are read, no rows are created, no fake data is
     * produced and last_seen_at is NOT touched. The request itself is
     * audit-logged so the stub use is visible.
     */
    public function ingest(Device $device)
    {
        Gate::authorize('manage-devices');

        IngestDevicePunches::dispatch($device->id);

        AuditLog::record('device.ingestion_requested', $device, null, [
            'status' => 'stub — ingestion not yet live',
            'note' => 'Ingestion job queued (stub only). On-site K40 Pro test pending; no punches read, no data written.',
        ]);

        return redirect()->route('devices.ingestion-status', $device)
            ->with('success', 'Ingestion requested — STUB ONLY: no punches were read. Ingestion is not yet live; the on-site K40 Pro test is still pending.');
    }
}
