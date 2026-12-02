<?php

namespace App\Domain\Agents\Models;

use App\Domain\Batteries\Models\FireSafetyInspection;
use App\Domain\Batteries\Models\RecyclingContract;
use App\Domain\Compliance\Models\StationComplianceDocument;
use App\Domain\Compliance\Models\StationInspection;
use App\Domain\Compliance\Models\WorkforceQualification;
use App\Domain\Devices\Models\AgentBox;
use App\Domain\Incidents\Models\Incident;
use App\Domain\Metering\Models\MeterDevice;
use App\Domain\Stations\Enums\ComplianceStatus;
use App\Domain\Stations\Models\ChargingPort;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class AgentStation extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'uuid',
        'agent_id',
        'name',
        'station_owner',
        'cpo_name',
        'emsp_name',
        'station_category',
        'is_public',
        'operational_status',
        'compliance_status',
        'compliance_approved_by',
        'compliance_approved_at',
        'compliance_notes',
        'safety_status',
        'installation_date',
        'operating_hours',
        'max_power_kw',
        'max_station_load_kw',
        'electricity_supply_info',
        'transformer_info',
        'dno_name',
        'fire_protection_info',
        'accessibility_info',
        'contact_phone',
        'contact_email',
        'supports_standard_charging',
        'supports_premium_charging',
        'supports_battery_swap',
        'code',
        'region',
        'district',
        'ward',
        'address',
        'latitude',
        'longitude',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'max_power_kw' => 'decimal:2',
            'max_station_load_kw' => 'decimal:2',
            'is_active' => 'boolean',
            'is_public' => 'boolean',
            'supports_standard_charging' => 'boolean',
            'supports_premium_charging' => 'boolean',
            'supports_battery_swap' => 'boolean',
            'compliance_status' => ComplianceStatus::class,
            'compliance_approved_at' => 'datetime',
            'installation_date' => 'date',
            'operating_hours' => 'array',
            'electricity_supply_info' => 'array',
            'transformer_info' => 'array',
            'fire_protection_info' => 'array',
            'accessibility_info' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $station): void {
            if (empty($station->uuid)) {
                $station->uuid = (string) Str::uuid();
            }
            if (empty($station->code)) {
                $station->code = 'STN-'.strtoupper(Str::random(6));
            }
        });
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function chargingPorts(): HasMany
    {
        return $this->hasMany(ChargingPort::class, 'station_id');
    }

    public function agentBoxes(): HasMany
    {
        return $this->hasMany(AgentBox::class, 'station_id');
    }

    public function complianceDocuments(): HasMany
    {
        return $this->hasMany(StationComplianceDocument::class, 'station_id');
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(StationInspection::class, 'station_id');
    }

    public function workforceQualifications(): HasMany
    {
        return $this->hasMany(WorkforceQualification::class, 'station_id');
    }

    public function meterDevices(): HasMany
    {
        return $this->hasMany(MeterDevice::class, 'station_id');
    }

    public function fireSafetyInspections(): HasMany
    {
        return $this->hasMany(FireSafetyInspection::class, 'station_id');
    }

    public function recyclingContracts(): HasMany
    {
        return $this->hasMany(RecyclingContract::class, 'station_id');
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(Incident::class, 'station_id');
    }

    public function isCompliantAndApproved(): bool
    {
        return $this->compliance_status === ComplianceStatus::Approved;
    }

    /**
     * EWURA rule: an unapproved public station must never receive public charging transactions.
     */
    public function canAcceptPublicCharging(): bool
    {
        if (! $this->is_active || $this->operational_status !== 'operational' || $this->safety_status !== 'safe') {
            return false;
        }

        if ($this->is_public && ! $this->isCompliantAndApproved()) {
            return false;
        }

        return true;
    }

    /**
     * EWURA Section 5.10: battery-swapping stations require a verified active recycling contract.
     */
    public function hasActiveVerifiedRecyclingContract(): bool
    {
        return $this->recyclingContracts()
            ->where('verification_status', 'verified')
            ->whereDate('end_date', '>=', now()->toDateString())
            ->exists();
    }

    public function canAcceptBatterySwaps(): bool
    {
        if (! $this->supports_battery_swap || ! $this->canAcceptPublicCharging()) {
            return false;
        }

        return $this->hasActiveVerifiedRecyclingContract();
    }
}
