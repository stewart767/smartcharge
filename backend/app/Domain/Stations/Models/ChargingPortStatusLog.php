<?php

namespace App\Domain\Stations\Models;

use App\Domain\Agents\Models\AgentStation;
use App\Domain\Devices\Models\AgentBox;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChargingPortStatusLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'charging_port_id',
        'station_id',
        'agent_box_id',
        'from_status',
        'to_status',
        'reason',
        'started_at',
        'ended_at',
        'duration_seconds',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function chargingPort(): BelongsTo
    {
        return $this->belongsTo(ChargingPort::class);
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(AgentStation::class, 'station_id');
    }

    public function agentBox(): BelongsTo
    {
        return $this->belongsTo(AgentBox::class, 'agent_box_id');
    }
}
