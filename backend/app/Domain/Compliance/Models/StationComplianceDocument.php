<?php

namespace App\Domain\Compliance\Models;

use App\Domain\Agents\Models\AgentStation;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class StationComplianceDocument extends Model
{
    protected $fillable = [
        'uuid',
        'station_id',
        'document_type',
        'document_number',
        'issuing_organization',
        'issue_date',
        'expiry_date',
        'file_path',
        'verification_status',
        'verified_by',
        'verified_at',
        'rejection_reason',
        'is_mandatory',
    ];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'expiry_date' => 'date',
            'verified_at' => 'datetime',
            'is_mandatory' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $doc): void {
            if (empty($doc->uuid)) {
                $doc->uuid = (string) Str::uuid();
            }
        });
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(AgentStation::class, 'station_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function isExpired(): bool
    {
        return $this->expiry_date !== null && $this->expiry_date->isPast();
    }

    public function isExpiringSoon(int $days = 30): bool
    {
        return $this->expiry_date !== null
            && ! $this->expiry_date->isPast()
            && $this->expiry_date->lte(now()->addDays($days));
    }
}
