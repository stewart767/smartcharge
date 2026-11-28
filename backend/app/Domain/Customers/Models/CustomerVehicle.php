<?php

namespace App\Domain\Customers\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class CustomerVehicle extends Model
{
    protected $fillable = [
        'uuid',
        'customer_id',
        'vehicle_type',
        'make',
        'model',
        'plate_number',
        'battery_capacity_kwh',
        'is_primary',
    ];

    protected function casts(): array
    {
        return [
            'battery_capacity_kwh' => 'decimal:2',
            'is_primary' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $vehicle): void {
            if (empty($vehicle->uuid)) {
                $vehicle->uuid = (string) Str::uuid();
            }
        });
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
