<?php

namespace App\Domain\Batteries\Models;

use App\Domain\Devices\Models\AgentBox;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BatteryTelemetryLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'battery_id',
        'agent_box_id',
        'pack_voltage_v',
        'min_cell_voltage_v',
        'max_cell_voltage_v',
        'current_a',
        'temperature_c',
        'soc_pct',
        'soh_pct',
        'cycle_count',
        'fault_codes',
        'recorded_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'pack_voltage_v' => 'decimal:3',
            'min_cell_voltage_v' => 'decimal:3',
            'max_cell_voltage_v' => 'decimal:3',
            'current_a' => 'decimal:2',
            'temperature_c' => 'decimal:2',
            'soc_pct' => 'decimal:2',
            'soh_pct' => 'decimal:2',
            'fault_codes' => 'array',
            'recorded_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function battery(): BelongsTo
    {
        return $this->belongsTo(Battery::class);
    }

    public function agentBox(): BelongsTo
    {
        return $this->belongsTo(AgentBox::class);
    }
}
