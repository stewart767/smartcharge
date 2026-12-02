<?php

namespace App\Domain\Devices\Models;

use App\Domain\Identity\Models\User;
use App\Domain\Stations\Models\ChargingPort;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class PowerControlCommand extends Model
{
    protected $fillable = [
        'uuid',
        'agent_box_id',
        'charging_port_id',
        'device_command_id',
        'operator_id',
        'command_type',
        'requested_value',
        'previous_value',
        'execution_result',
        'device_acknowledgement',
        'failure_reason',
        'executed_at',
    ];

    protected function casts(): array
    {
        return [
            'requested_value' => 'array',
            'previous_value' => 'array',
            'device_acknowledgement' => 'array',
            'executed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $c): void {
            if (empty($c->uuid)) {
                $c->uuid = (string) Str::uuid();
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

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_id');
    }
}
