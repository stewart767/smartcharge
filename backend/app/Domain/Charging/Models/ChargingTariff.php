<?php

namespace App\Domain\Charging\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ChargingTariff extends Model
{
    protected $fillable = [
        'uuid',
        'service_tier',
        'name',
        'rate_tzs_per_kwh',
        'grid_cost_tzs_per_kwh',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'rate_tzs_per_kwh' => 'decimal:2',
            'grid_cost_tzs_per_kwh' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $tariff): void {
            if (empty($tariff->uuid)) {
                $tariff->uuid = (string) Str::uuid();
            }
        });
    }
}
