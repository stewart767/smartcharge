<?php

namespace App\Domain\Metering\Models;

use App\Domain\Agents\Models\AgentStation;
use App\Domain\Devices\Models\AgentBox;
use App\Domain\Stations\Models\ChargingPort;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class MeterDevice extends Model
{
    protected $fillable = [
        'uuid',
        'station_id',
        'charging_port_id',
        'agent_box_id',
        'meter_serial',
        'manufacturer',
        'model',
        'meter_type',
        'accuracy_class',
        'tolerance_pct',
        'installation_date',
        'last_calibration_date',
        'calibration_expiry_date',
        'calibration_certificate_number',
        'calibration_certificate_path',
        'last_inspection_date',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'tolerance_pct' => 'decimal:2',
            'installation_date' => 'date',
            'last_calibration_date' => 'date',
            'calibration_expiry_date' => 'date',
            'last_inspection_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $meter): void {
            if (empty($meter->uuid)) {
                $meter->uuid = (string) Str::uuid();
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

    public function agentBox(): BelongsTo
    {
        return $this->belongsTo(AgentBox::class, 'agent_box_id');
    }

    public function calibrations(): HasMany
    {
        return $this->hasMany(MeterCalibration::class);
    }

    public function readings(): HasMany
    {
        return $this->hasMany(MeterReading::class);
    }

    public function isCalibrationExpired(): bool
    {
        return $this->calibration_expiry_date !== null && $this->calibration_expiry_date->isPast();
    }
}
