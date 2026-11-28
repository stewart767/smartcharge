<?php

namespace App\Domain\Settlements\Models;

use App\Domain\Agents\Models\Agent;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class PayoutRequest extends Model
{
    protected $fillable = [
        'uuid',
        'reference',
        'agent_id',
        'amount',
        'destination_phone',
        'provider',
        'status',
        'approved_by',
        'approved_at',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'approved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $req): void {
            if (empty($req->uuid)) {
                $req->uuid = (string) Str::uuid();
            }
            if (empty($req->reference)) {
                $req->reference = 'PAYOUT-'.strtoupper(Str::random(10));
            }
        });
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function settlement(): HasOne
    {
        return $this->hasOne(Settlement::class);
    }
}
