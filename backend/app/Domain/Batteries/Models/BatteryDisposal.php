<?php

namespace App\Domain\Batteries\Models;

use App\Domain\Agents\Models\AgentStation;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class BatteryDisposal extends Model
{
    protected $fillable = [
        'uuid',
        'battery_id',
        'station_id',
        'recycling_company_id',
        'recycling_contract_id',
        'collection_location',
        'transport_manifest_number',
        'disposal_certificate_number',
        'disposal_certificate_path',
        'disposed_at',
        'status',
        'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'disposed_at' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $d): void {
            if (empty($d->uuid)) {
                $d->uuid = (string) Str::uuid();
            }
        });
    }

    public function battery(): BelongsTo
    {
        return $this->belongsTo(Battery::class);
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(AgentStation::class, 'station_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(RecyclingCompany::class, 'recycling_company_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
