<?php

namespace App\Jobs;

use App\Models\Device;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * ADMS/SDK ingestion STUB (Admin fix, role testing 2026-12-03).
 *
 * Skeleton only: the job is dispatchable and queueable so the wiring
 * (routes → controller → job) exists and can be filled in once the K40
 * Pro has been tested on site, but handle() deliberately does NO
 * network call, reads NO punches, writes NO rows and updates NO
 * last_seen_at. It only logs that ingestion is not yet live. Any
 * future real implementation must replace this body — and must update
 * last_seen_at only after a real, successful device contact.
 */
class IngestDevicePunches implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public int $deviceId)
    {
    }

    public function handle(): void
    {
        $device = Device::find($this->deviceId);

        Log::warning('Device ingestion not yet live — on-site K40 Pro test pending', [
            'device_id' => $this->deviceId,
            'device_name' => $device?->name,
            'connection_type' => $device?->connection_type,
            'ip_address' => $device?->ip_address,
        ]);

        // STUB: nothing else happens here — no ADMS/SDK call, no punches,
        // no fake data, no last_seen_at update.
    }
}
