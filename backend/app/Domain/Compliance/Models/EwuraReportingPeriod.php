<?php

namespace App\Domain\Compliance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class EwuraReportingPeriod extends Model
{
    protected $fillable = [
        'uuid',
        'code',
        'label',
        'period_start',
        'period_end',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $p): void {
            if (empty($p->uuid)) {
                $p->uuid = (string) Str::uuid();
            }
        });
    }

    public function exports(): HasMany
    {
        return $this->hasMany(EwuraReportExport::class, 'reporting_period_id');
    }
}
