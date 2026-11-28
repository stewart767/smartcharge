<?php

namespace App\Domain\Batteries\Models;

use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentStation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Battery extends Model
{
    protected $fillable = [
        'uuid',
        'serial_number',
        'agent_id',
        'station_id',
        'capacity_kwh',
        'state_of_charge_pct',
        'health_pct',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'capacity_kwh' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $battery): void {
            if (empty($battery->uuid)) {
                $battery->uuid = (string) Str::uuid();
            }
        });
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(AgentStation::class, 'station_id');
    }
}
