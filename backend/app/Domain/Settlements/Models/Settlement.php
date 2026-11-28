<?php

namespace App\Domain\Settlements\Models;

use App\Domain\Agents\Models\Agent;
use App\Domain\Finance\Models\LedgerTransaction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Settlement extends Model
{
    protected $fillable = [
        'uuid',
        'reference',
        'agent_id',
        'payout_request_id',
        'ledger_transaction_id',
        'amount',
        'settled_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'settled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $settlement): void {
            if (empty($settlement->uuid)) {
                $settlement->uuid = (string) Str::uuid();
            }
            if (empty($settlement->reference)) {
                $settlement->reference = 'STL-'.strtoupper(Str::random(10));
            }
        });
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function payoutRequest(): BelongsTo
    {
        return $this->belongsTo(PayoutRequest::class);
    }

    public function ledgerTransaction(): BelongsTo
    {
        return $this->belongsTo(LedgerTransaction::class);
    }
}
