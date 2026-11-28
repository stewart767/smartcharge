<?php

namespace App\Domain\Agents\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class AgentStation extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'uuid',
        'agent_id',
        'name',
        'code',
        'region',
        'district',
        'ward',
        'address',
        'latitude',
        'longitude',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $station): void {
            if (empty($station->uuid)) {
                $station->uuid = (string) Str::uuid();
            }
            if (empty($station->code)) {
                $station->code = 'STN-'.strtoupper(Str::random(6));
            }
        });
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }
}
