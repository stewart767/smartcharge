<?php

namespace App\Domain\Compliance\Models;

use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class EwuraReportExport extends Model
{
    protected $fillable = [
        'uuid',
        'reporting_period_id',
        'report_type',
        'format',
        'file_path',
        'exported_by',
        'exported_at',
        'submission_status',
        'submission_reference',
        'submitted_at',
        'summary_metrics',
    ];

    protected function casts(): array
    {
        return [
            'exported_at' => 'datetime',
            'submitted_at' => 'datetime',
            'summary_metrics' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $e): void {
            if (empty($e->uuid)) {
                $e->uuid = (string) Str::uuid();
            }
        });
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(EwuraReportingPeriod::class, 'reporting_period_id');
    }

    public function exporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'exported_by');
    }
}
