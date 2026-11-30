<?php

namespace App\Domain\Agents\Models;

use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Devices\Models\AgentBox;
use App\Domain\Finance\Models\Wallet;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Agent extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'uuid',
        'user_id',
        'agent_code',
        'business_name',
        'tin_number',
        'nida_number',
        'region',
        'district',
        'ward',
        'status',
        'approved_by',
        'approved_at',
        'rejection_reason',
        'suspended_at',
        'suspension_reason',
    ];

    protected function casts(): array
    {
        return [
            'status' => AgentStatus::class,
            'approved_at' => 'datetime',
            'suspended_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $agent): void {
            if (empty($agent->uuid)) {
                $agent->uuid = (string) Str::uuid();
            }
            if (empty($agent->agent_code)) {
                $agent->agent_code = 'AGT-'.strtoupper(Str::random(8));
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(AgentDocument::class);
    }

    public function stations(): HasMany
    {
        return $this->hasMany(AgentStation::class);
    }

    public function agentBoxes(): HasMany
    {
        return $this->hasMany(AgentBox::class);
    }

    public function wallet(): HasOne
    {
        return $this->hasOne(Wallet::class);
    }

    public function canOperateDevices(): bool
    {
        return $this->status->canOperateDevices();
    }
}
