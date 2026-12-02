<?php

namespace App\Domain\Compliance\Models;

use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentStation;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class WorkforceQualification extends Model
{
    protected $fillable = [
        'uuid',
        'station_id',
        'agent_id',
        'person_name',
        'national_id',
        'role_title',
        'qualification_type',
        'certificate_number',
        'issuing_body',
        'issue_date',
        'expiry_date',
        'file_path',
        'verification_status',
        'verified_by',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'expiry_date' => 'date',
            'verified_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $q): void {
            if (empty($q->uuid)) {
                $q->uuid = (string) Str::uuid();
            }
        });
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(AgentStation::class, 'station_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function isValidNow(): bool
    {
        return $this->verification_status === 'verified'
            && ($this->expiry_date === null || ! $this->expiry_date->isPast());
    }
}
