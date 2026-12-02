<?php

namespace App\Domain\Charging\Models;

use App\Domain\Agents\Models\Agent;
use App\Domain\Customers\Models\Customer;
use App\Domain\Devices\Models\AgentBox;
use App\Domain\Payments\Models\Payment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ChargingSession extends Model
{
    protected $fillable = [
        'uuid',
        'reference',
        'customer_id',
        'agent_id',
        'agent_box_id',
        'charging_port_id',
        'meter_device_id',
        'tariff_id',
        'payment_id',
        'service_tier',
        'target_kwh',
        'quoted_amount_tzs',
        'actual_energy_kwh',
        'initial_meter_kwh',
        'final_meter_kwh',
        'actual_electricity_cost_tzs',
        'status',
        'started_at',
        'ended_at',
        'stopped_by_user_id',
        'stop_reason',
    ];

    protected function casts(): array
    {
        return [
            'target_kwh' => 'decimal:4',
            'quoted_amount_tzs' => 'decimal:2',
            'actual_energy_kwh' => 'decimal:4',
            'initial_meter_kwh' => 'decimal:4',
            'final_meter_kwh' => 'decimal:4',
            'actual_electricity_cost_tzs' => 'decimal:2',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $session): void {
            if (empty($session->uuid)) {
                $session->uuid = (string) Str::uuid();
            }
            if (empty($session->reference)) {
                $session->reference = 'CHG-'.strtoupper(Str::random(10));
            }
        });
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function agentBox(): BelongsTo
    {
        return $this->belongsTo(AgentBox::class);
    }

    public function chargingPort(): BelongsTo
    {
        return $this->belongsTo(\App\Domain\Stations\Models\ChargingPort::class, 'charging_port_id');
    }

    public function meterDevice(): BelongsTo
    {
        return $this->belongsTo(\App\Domain\Metering\Models\MeterDevice::class, 'meter_device_id');
    }

    public function tariff(): BelongsTo
    {
        return $this->belongsTo(ChargingTariff::class, 'tariff_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function readings(): HasMany
    {
        return $this->hasMany(ChargingReading::class);
    }
}
