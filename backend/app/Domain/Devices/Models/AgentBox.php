<?php

namespace App\Domain\Devices\Models;

use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentStation;
use App\Domain\Devices\Enums\ChargingStatus;
use App\Domain\Devices\Enums\OnlineStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class AgentBox extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'uuid',
        'serial_number',
        'agent_id',
        'station_id',
        'hardware_model',
        'firmware_version',
        'protocol_version',
        'supports_power_control',
        'supports_offline_mode',
        'online_status',
        'charging_status',
        'safety_status',
        'current_power_limit_kw',
        'battery_status',
        'last_communication_at',
        'latitude',
        'longitude',
        'qr_code_payload',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'online_status' => OnlineStatus::class,
            'charging_status' => ChargingStatus::class,
            'last_communication_at' => 'datetime',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'current_power_limit_kw' => 'decimal:2',
            'supports_power_control' => 'boolean',
            'supports_offline_mode' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $box): void {
            if (empty($box->uuid)) {
                $box->uuid = (string) Str::uuid();
            }
            if (empty($box->qr_code_payload)) {
                $box->qr_code_payload = 'SC-QR-'.$box->serial_number;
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

    public function credential(): HasOne
    {
        return $this->hasOne(DeviceCredential::class);
    }

    public function telemetry(): HasMany
    {
        return $this->hasMany(DeviceTelemetry::class);
    }

    public function commands(): HasMany
    {
        return $this->hasMany(DeviceCommand::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(DeviceEvent::class);
    }

    public function chargingPorts(): HasMany
    {
        return $this->hasMany(\App\Domain\Stations\Models\ChargingPort::class, 'agent_box_id');
    }

    public function isSafeForCharging(): bool
    {
        return $this->is_active
            && ($this->safety_status ?? 'safe') === 'safe'
            && $this->charging_status !== ChargingStatus::Fault
            && $this->charging_status !== ChargingStatus::Locked;
    }
}
