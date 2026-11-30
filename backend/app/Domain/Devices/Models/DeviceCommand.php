<?php

namespace App\Domain\Devices\Models;

use App\Domain\Devices\Enums\CommandStatus;
use App\Domain\Devices\Enums\CommandType;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class DeviceCommand extends Model
{
    protected $fillable = [
        'uuid',
        'agent_box_id',
        'command_type',
        'payload',
        'status',
        'issued_by',
        'dispatched_at',
        'acknowledged_at',
        'executing_at',
        'completed_at',
        'timed_out_at',
        'cancelled_at',
        'response_payload',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'command_type'     => CommandType::class,
            'status'           => CommandStatus::class,
            'payload'          => 'array',
            'response_payload' => 'array',
            'dispatched_at'    => 'datetime',
            'acknowledged_at'  => 'datetime',
            'executing_at'     => 'datetime',
            'completed_at'     => 'datetime',
            'timed_out_at'     => 'datetime',
            'cancelled_at'     => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $command): void {
            if (empty($command->uuid)) {
                $command->uuid = (string) Str::uuid();
            }
        });
    }

    public function agentBox(): BelongsTo
    {
        return $this->belongsTo(AgentBox::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
