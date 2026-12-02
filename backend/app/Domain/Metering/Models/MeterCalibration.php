<?php

namespace App\Domain\Metering\Models;

use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class MeterCalibration extends Model
{
    protected $fillable = [
        'uuid',
        'meter_device_id',
        'calibration_date',
        'expiry_date',
        'certificate_number',
        'accredited_lab',
        'measured_error_pct',
        'within_tolerance',
        'file_path',
        'verified_by',
        'verified_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'calibration_date' => 'date',
            'expiry_date' => 'date',
            'measured_error_pct' => 'decimal:3',
            'within_tolerance' => 'boolean',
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

    public function meterDevice(): BelongsTo
    {
        return $this->belongsTo(MeterDevice::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
