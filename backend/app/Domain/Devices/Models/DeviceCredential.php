<?php

namespace App\Domain\Devices\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceCredential extends Model
{
    protected $fillable = [
        'agent_box_id',
        'device_key',
        'secret_hash',
        'mqtt_client_id',
        'token_expires_at',
        'last_authenticated_at',
        'revoked_at',
    ];

    protected $hidden = [
        'secret_hash',
    ];

    protected function casts(): array
    {
        return [
            'token_expires_at' => 'datetime',
            'last_authenticated_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function agentBox(): BelongsTo
    {
        return $this->belongsTo(AgentBox::class);
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->token_expires_at !== null && $this->token_expires_at->isPast();
    }
}
