<?php

namespace App\Domain\Batteries\Models;

use App\Domain\Agents\Models\Agent;
use App\Domain\Customers\Models\Customer;
use App\Domain\Payments\Models\Payment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class BatterySwap extends Model
{
    protected $fillable = [
        'uuid',
        'reference',
        'customer_id',
        'agent_id',
        'issued_battery_id',
        'returned_battery_id',
        'payment_id',
        'amount_tzs',
        'status',
        'swapped_at',
        'reconciled_at',
    ];

    protected function casts(): array
    {
        return [
            'amount_tzs' => 'decimal:2',
            'swapped_at' => 'datetime',
            'reconciled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $swap): void {
            if (empty($swap->uuid)) {
                $swap->uuid = (string) Str::uuid();
            }
            if (empty($swap->reference)) {
                $swap->reference = 'SWP-'.strtoupper(Str::random(10));
            }
        });
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function issuedBattery(): BelongsTo
    {
        return $this->belongsTo(Battery::class, 'issued_battery_id');
    }

    public function returnedBattery(): BelongsTo
    {
        return $this->belongsTo(Battery::class, 'returned_battery_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function recharge(): HasOne
    {
        return $this->hasOne(BatteryRecharge::class);
    }
}
