<?php

namespace App\Domain\Stations\Models;

use App\Domain\Agents\Models\AgentStation;
use App\Domain\Devices\Enums\OnlineStatus;
use App\Domain\Devices\Models\AgentBox;
use App\Domain\Stations\Enums\PortStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class ChargingPort extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'uuid',
        'station_id',
        'agent_box_id',
        'port_code',
        'label',
        'connector_type',
        'charging_level',
        'rated_power_kw',
        'max_power_limit_kw',
        'status',
        'safety_status',
        'qr_code_token',
        'supports_smart_charging',
        'last_status_at',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'status' => PortStatus::class,
            'rated_power_kw' => 'decimal:2',
            'max_power_limit_kw' => 'decimal:2',
            'supports_smart_charging' => 'boolean',
            'last_status_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $port): void {
            if (empty($port->uuid)) {
                $port->uuid = (string) Str::uuid();
            }
            if (empty($port->port_code)) {
                $port->port_code = 'PRT-'.strtoupper(Str::random(6));
            }
            if (empty($port->qr_code_token)) {
                $port->qr_code_token = 'SC-PORT-'.strtoupper(Str::random(12));
            }
            if (empty($port->last_status_at)) {
                $port->last_status_at = now();
            }
        });
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(AgentStation::class, 'station_id');
    }

    public function agentBox(): BelongsTo
    {
        return $this->belongsTo(AgentBox::class, 'agent_box_id');
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(ChargingPortStatusLog::class);
    }

    /**
     * Establish reliable availability: do not confuse online connectivity with safety or station approval.
     */
    public function isReliablyAvailable(): bool
    {
        if (! $this->is_active || $this->safety_status !== 'safe') {
            return false;
        }

        if ($this->status !== PortStatus::Available) {
            return false;
        }

        $station = $this->station;
        if (! $station || ! $station->canAcceptPublicCharging()) {
            return false;
        }

        if ($this->agent_box_id) {
            $box = $this->agentBox;
            if (! $box || ! $box->is_active || $box->online_status !== OnlineStatus::Online || ($box->safety_status ?? 'safe') !== 'safe') {
                return false;
            }
        }

        return true;
    }

    public function transitionStatus(PortStatus $newStatus, ?string $reason = null): void
    {
        $oldStatus = $this->status?->value;
        if ($oldStatus === $newStatus->value) {
            return;
        }

        $now = now();

        // Close previous open status log
        $openLog = $this->statusLogs()->whereNull('ended_at')->latest('started_at')->first();
        if ($openLog) {
            $openLog->update([
                'ended_at' => $now,
                'duration_seconds' => max(0, (int) $openLog->started_at->diffInSeconds($now)),
            ]);
        }

        $this->update([
            'status' => $newStatus,
            'last_status_at' => $now,
        ]);

        ChargingPortStatusLog::create([
            'charging_port_id' => $this->id,
            'station_id' => $this->station_id,
            'agent_box_id' => $this->agent_box_id,
            'from_status' => $oldStatus,
            'to_status' => $newStatus->value,
            'reason' => $reason,
            'started_at' => $now,
        ]);
    }
}
