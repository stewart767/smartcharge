<?php

namespace App\Domain\Batteries\Models;

use App\Domain\Agents\Models\AgentStation;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class RecyclingContract extends Model
{
    protected $fillable = [
        'uuid',
        'station_id',
        'recycling_company_id',
        'contract_number',
        'start_date',
        'end_date',
        'file_path',
        'verification_status',
        'verified_by',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'verified_at' => 'datetime',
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

    public function station(): BelongsTo
    {
        return $this->belongsTo(AgentStation::class, 'station_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(RecyclingCompany::class, 'recycling_company_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
