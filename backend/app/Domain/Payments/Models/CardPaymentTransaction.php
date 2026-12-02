<?php

namespace App\Domain\Payments\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class CardPaymentTransaction extends Model
{
    protected $fillable = [
        'uuid',
        'payment_id',
        'gateway_name',
        'authorization_code',
        'card_brand',
        'card_last4',
        'amount_tzs',
        'status',
        'provider_reference',
        'failure_reason',
    ];

    protected function casts(): array
    {
        return [
            'amount_tzs' => 'decimal:2',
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

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
