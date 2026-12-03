<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Device extends Model
{
    protected $fillable = [
        'name',
        'brand',
        'model',
        'serial',
        'ip_address',
        'port',
        'connection_type',
        'is_active',
        // Round 3 (Team 2 P2): 'last_seen_at' is NOT mass-assignable —
        // only a real ingestion run may update it (never a form or a
        // mass-assignment write). It is set only by explicit assignment
        // in the ingestion flow.
    ];

    // TEAM 2 FIX (full retest 2026-12-03): casts were missing entirely —
    // is_active came back as int, port as string, last_seen_at as string.
    // Added so the IT dashboard can compare last_seen_at with Carbon
    // and treat is_active/port as their real types.
    protected $casts = [
        'is_active' => 'boolean',
        'port' => 'integer',
        'last_seen_at' => 'datetime',
    ];
}
