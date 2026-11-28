<?php

namespace App\Domain\Devices\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceTelemetry extends Model
{
    public $timestamps = false;

    protected $table = 'device_telemetry';

    protected $fillable = [
        'agent_box_id',
        'voltage',
        'current',
        'power_kw',
        'energy_kwh',
        'duration_seconds',
        'temperature_c',
        'charging_status',
        'raw_payload',
        'recorded_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'voltage' => 'decimal:2',
            'current' => 'decimal:2',
            'power_kw' => 'decimal:4',
            'energy_kwh' => 'decimal:4',
            'temperature_c' => 'decimal:2',
            'raw_payload' => 'array',
            'recorded_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function agentBox(): BelongsTo
    {
        return $this->belongsTo(AgentBox::class);
    }
}
