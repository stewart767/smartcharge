<?php

namespace App\Domain\Devices\Models;

use App\Domain\Charging\Models\ChargingSession;
use App\Domain\Stations\Models\ChargingPort;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class OfflineSessionEvent extends Model
{
    protected $fillable = [
        'uuid',
        'agent_box_id',
        'charging_port_id',
        'charging_session_id',
        'local_event_id',
        'event_type',
        'energy_kwh',
        'meter_start_kwh',
        'meter_end_kwh',
        'signature',
        'signature_valid',
        'occurred_at',
        'synced_at',
        'reconciliation_status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'energy_kwh' => 'decimal:4',
            'meter_start_kwh' => 'decimal:4',
            'meter_end_kwh' => 'decimal:4',
            'signature_valid' => 'boolean',
            'occurred_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $e): void {
            if (empty($e->uuid)) {
                $e->uuid = (string) Str::uuid();
            }
        });
    }

    public function agentBox(): BelongsTo
    {
        return $this->belongsTo(AgentBox::class);
    }

    public function chargingPort(): BelongsTo
    {
        return $this->belongsTo(ChargingPort::class);
    }

    public function chargingSession(): BelongsTo
    {
        return $this->belongsTo(ChargingSession::class);
    }
}
