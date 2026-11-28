<?php

namespace App\Domain\Payments\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class PaymentWebhook extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'uuid',
        'provider',
        'event_id',
        'idempotency_key',
        'signature_valid',
        'payload',
        'headers',
        'processing_status',
        'error_message',
        'received_at',
        'processed_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'signature_valid' => 'boolean',
            'payload' => 'array',
            'headers' => 'array',
            'received_at' => 'datetime',
            'processed_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $webhook): void {
            if (empty($webhook->uuid)) {
                $webhook->uuid = (string) Str::uuid();
            }
            if (empty($webhook->received_at)) {
                $webhook->received_at = now();
            }
            if (empty($webhook->created_at)) {
                $webhook->created_at = now();
            }
        });
    }
}
