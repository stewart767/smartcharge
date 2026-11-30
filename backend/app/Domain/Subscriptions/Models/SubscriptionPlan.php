<?php

namespace App\Domain\Subscriptions\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class SubscriptionPlan extends Model
{
    protected $table = 'subscription_plans';

    protected $fillable = [
        'uuid',
        'code',
        'name',
        'monthly_fee_tzs',
        'grace_period_days',
        'is_active',
    ];

    protected $casts = [
        'is_active'         => 'boolean',
        'grace_period_days' => 'integer',
    ];

    protected static function booting(): void
    {
        static::creating(function (self $model): void {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function scopeActive($query): mixed
    {
        return $query->where('is_active', true);
    }
}
