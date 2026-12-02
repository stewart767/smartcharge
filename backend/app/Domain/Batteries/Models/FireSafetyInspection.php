<?php

namespace App\Domain\Batteries\Models;

use App\Domain\Agents\Models\AgentStation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class FireSafetyInspection extends Model
{
    protected $fillable = [
        'uuid',
        'station_id',
        'has_fire_detection',
        'has_fire_suppression',
        'has_ventilation',
        'separation_distance_compliant',
        'emergency_procedures_posted',
        'staff_trained',
        'inspector_name',
        'inspected_at',
        'next_due_at',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'has_fire_detection' => 'boolean',
            'has_fire_suppression' => 'boolean',
            'has_ventilation' => 'boolean',
            'separation_distance_compliant' => 'boolean',
            'emergency_procedures_posted' => 'boolean',
            'staff_trained' => 'boolean',
            'inspected_at' => 'date',
            'next_due_at' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $f): void {
            if (empty($f->uuid)) {
                $f->uuid = (string) Str::uuid();
            }
        });
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(AgentStation::class, 'station_id');
    }
}
