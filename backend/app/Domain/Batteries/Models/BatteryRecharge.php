<?php

namespace App\Domain\Batteries\Models;

use App\Domain\Devices\Models\AgentBox;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class BatteryRecharge extends Model
{
    protected $fillable = [
        'uuid',
        'battery_swap_id',
        'battery_id',
        'agent_box_id',
        'reference',
        'energy_kwh',
        'electricity_cost_tzs',
        'status',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'energy_kwh' => 'decimal:4',
            'electricity_cost_tzs' => 'decimal:2',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $recharge): void {
            if (empty($recharge->uuid)) {
                $recharge->uuid = (string) Str::uuid();
            }
            if (empty($recharge->reference)) {
                $recharge->reference = 'RCH-'.strtoupper(Str::random(10));
            }
        });
    }

    public function swap(): BelongsTo
    {
        return $this->belongsTo(BatterySwap::class, 'battery_swap_id');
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
