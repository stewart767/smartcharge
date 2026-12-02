<?php

namespace App\Domain\Batteries\Models;

use App\Domain\Agents\Models\AgentStation;
use App\Domain\Devices\Models\AgentBox;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class BatteryIncident extends Model
{
    protected $fillable = [
        'uuid',
        'battery_id',
        'station_id',
        'agent_box_id',
        'incident_type',
        'severity',
        'description',
        'equipment_locked_out',
        'telemetry_snapshot',
        'status',
        'reported_by',
        'cleared_by',
        'cleared_at',
        'clearance_notes',
    ];

    protected function casts(): array
    {
        return [
            'equipment_locked_out' => 'boolean',
            'telemetry_snapshot' => 'array',
            'cleared_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $i): void {
            if (empty($i->uuid)) {
                $i->uuid = (string) Str::uuid();
            }
        });
    }

    public function battery(): BelongsTo
    {
        return $this->belongsTo(Battery::class);
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(AgentStation::class, 'station_id');
    }

    public function agentBox(): BelongsTo
    {
        return $this->belongsTo(AgentBox::class);
    }

    public function clearedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cleared_by');
    }
}
