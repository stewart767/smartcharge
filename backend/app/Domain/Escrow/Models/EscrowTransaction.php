<?php

namespace App\Domain\Escrow\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class EscrowTransaction extends Model
{
    protected $fillable = [
        'uuid',
        'escrow_account_id',
        'reference',
        'idempotency_key',
        'swap_reference',
        'direction',
        'amount',
        'balance_after',
        'status',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'balance_after' => 'decimal:2',
            'metadata' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $tx): void {
            if (empty($tx->uuid)) {
                $tx->uuid = (string) Str::uuid();
            }
        });
    }

    public function escrowAccount(): BelongsTo
    {
        return $this->belongsTo(EscrowAccount::class);
    }
}
