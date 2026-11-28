<?php

namespace App\Domain\Charging\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChargingReading extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'charging_session_id',
        'agent_box_id',
        'energy_kwh',
        'power_kw',
        'voltage',
        'current',
        'is_verified',
        'recorded_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'energy_kwh' => 'decimal:4',
            'power_kw' => 'decimal:4',
            'voltage' => 'decimal:2',
            'current' => 'decimal:2',
            'is_verified' => 'boolean',
            'recorded_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(ChargingSession::class, 'charging_session_id');
    }
}
