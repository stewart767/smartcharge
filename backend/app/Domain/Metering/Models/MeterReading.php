<?php

namespace App\Domain\Metering\Models;

use App\Domain\Charging\Models\ChargingSession;
use App\Domain\Devices\Models\AgentBox;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class MeterReading extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'uuid',
        'meter_device_id',
        'charging_session_id',
        'agent_box_id',
        'reading_type',
        'energy_kwh',
        'power_kw',
        'source',
        'device_identity',
        'verification_status',
        'anomaly_reason',
        'corrects_reading_id',
        'corrected_by',
        'recorded_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'energy_kwh' => 'decimal:4',
            'power_kw' => 'decimal:3',
            'recorded_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $r): void {
            if (empty($r->uuid)) {
                $r->uuid = (string) Str::uuid();
            }
        });
    }

    public function meterDevice(): BelongsTo
    {
        return $this->belongsTo(MeterDevice::class);
    }

    public function chargingSession(): BelongsTo
    {
        return $this->belongsTo(ChargingSession::class);
    }

    public function agentBox(): BelongsTo
    {
        return $this->belongsTo(AgentBox::class);
    }

    public function correctsReading(): BelongsTo
    {
        return $this->belongsTo(self::class, 'corrects_reading_id');
    }

    public function corrector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by');
    }
}
