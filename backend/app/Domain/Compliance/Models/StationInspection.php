<?php

namespace App\Domain\Compliance\Models;

use App\Domain\Agents\Models\AgentStation;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class StationInspection extends Model
{
    protected $fillable = [
        'uuid',
        'station_id',
        'inspection_type',
        'inspector_name',
        'inspector_license',
        'organization',
        'scheduled_date',
        'conducted_date',
        'result',
        'findings',
        'report_file_path',
        'next_inspection_due',
        'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_date' => 'date',
            'conducted_date' => 'date',
            'next_inspection_due' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $inspection): void {
            if (empty($inspection->uuid)) {
                $inspection->uuid = (string) Str::uuid();
            }
        });
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(AgentStation::class, 'station_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
