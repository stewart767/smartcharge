<?php

namespace App\Domain\Finance\Models;

use App\Domain\Agents\Models\Agent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Wallet extends Model
{
    protected $fillable = [
        'uuid',
        'agent_id',
        'currency',
        'available_balance',
        'escrow_balance',
        'total_earned',
        'total_electricity_deducted',
        'total_withdrawn',
    ];

    protected function casts(): array
    {
        return [
            'available_balance' => 'decimal:2',
            'escrow_balance' => 'decimal:2',
            'total_earned' => 'decimal:2',
            'total_electricity_deducted' => 'decimal:2',
            'total_withdrawn' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $wallet): void {
            if (empty($wallet->uuid)) {
                $wallet->uuid = (string) Str::uuid();
            }
        });
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }
}
