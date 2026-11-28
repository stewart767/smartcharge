<?php

namespace App\Domain\Escrow\Models;

use App\Domain\Agents\Models\Agent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Reconciliation extends Model
{
    protected $fillable = [
        'uuid',
        'agent_id',
        'escrow_transaction_id',
        'swap_reference',
        'recharge_reference',
        'gross_commission',
        'electricity_cost',
        'net_profit_released',
        'shortfall_amount',
        'status',
        'verified_reading_id',
        'notes',
        'reconciled_at',
    ];

    protected function casts(): array
    {
        return [
            'gross_commission' => 'decimal:2',
            'electricity_cost' => 'decimal:2',
            'net_profit_released' => 'decimal:2',
            'shortfall_amount' => 'decimal:2',
            'reconciled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $rec): void {
            if (empty($rec->uuid)) {
                $rec->uuid = (string) Str::uuid();
            }
        });
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function escrowTransaction(): BelongsTo
    {
        return $this->belongsTo(EscrowTransaction::class);
    }
}
