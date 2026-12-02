<?php

namespace App\Domain\Devices\Models;

use App\Domain\Agents\Models\AgentStation;
use App\Domain\Identity\Models\User;
use App\Domain\Stations\Models\ChargingPort;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class SmartChargingSchedule extends Model
{
    protected $fillable = [
        'uuid',
        'station_id',
        'charging_port_id',
        'name',
        'start_time',
        'end_time',
        'days_of_week',
        'max_power_kw',
        'tariff_multiplier',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'days_of_week' => 'array',
            'max_power_kw' => 'decimal:2',
            'tariff_multiplier' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $s): void {
            if (empty($s->uuid)) {
                $s->uuid = (string) Str::uuid();
            }
        });
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(AgentStation::class, 'station_id');
    }

    public function chargingPort(): BelongsTo
    {
        return $this->belongsTo(ChargingPort::class, 'charging_port_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
