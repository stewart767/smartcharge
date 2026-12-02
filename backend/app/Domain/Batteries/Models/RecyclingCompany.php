<?php

namespace App\Domain\Batteries\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class RecyclingCompany extends Model
{
    protected $fillable = [
        'uuid',
        'name',
        'license_number',
        'nemc_registration',
        'contact_person',
        'phone',
        'email',
        'address',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $c): void {
            if (empty($c->uuid)) {
                $c->uuid = (string) Str::uuid();
            }
        });
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(RecyclingContract::class);
    }
}
