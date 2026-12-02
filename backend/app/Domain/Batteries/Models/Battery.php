<?php

namespace App\Domain\Batteries\Models;

use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentStation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Battery extends Model
{
    public const UNSAFE_STATES = [
        'under_inspection',
        'fault_detected',
        'quarantined',
        'retired',
        'awaiting_recycling',
    ];

    protected $fillable = [
        'uuid',
        'serial_number',
        'manufacturer',
        'chemistry',
        'agent_id',
        'station_id',
        'capacity_kwh',
        'rated_voltage_v',
        'max_charge_current_a',
        'max_discharge_current_a',
        'state_of_charge_pct',
        'health_pct',
        'temperature_c',
        'cycle_count',
        'installation_date',
        'warranty_expiry_date',
        'bms_identity',
        'status',
        'safety_state',
        'quarantine_reason',
    ];

    protected function casts(): array
    {
        return [
            'capacity_kwh' => 'decimal:2',
            'rated_voltage_v' => 'decimal:2',
            'max_charge_current_a' => 'decimal:2',
            'max_discharge_current_a' => 'decimal:2',
            'temperature_c' => 'decimal:2',
            'installation_date' => 'date',
            'warranty_expiry_date' => 'date',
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

    public function telemetryLogs(): HasMany
    {
        return $this->hasMany(BatteryTelemetryLog::class);
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(BatteryIncident::class);
    }

    public function disposals(): HasMany
    {
        return $this->hasMany(BatteryDisposal::class);
    }

    /**
     * EWURA Section 5.8: Automatically prevent unsafe batteries from being issued for swapping.
     */
    public function isSafeForSwap(): bool
    {
        if (in_array($this->safety_state ?? 'available', self::UNSAFE_STATES, true)) {
            return false;
        }
        if ($this->health_pct !== null && (float) $this->health_pct < 70.0) {
            return false;
        }
        if ($this->temperature_c !== null && (float) $this->temperature_c >= 55.0) {
            return false;
        }

        return true;
    }
}
