<?php

namespace App\Domain\Stations\Services;

use App\Domain\Stations\Models\ChargingPortStatusLog;
use Illuminate\Support\Carbon;

class UptimeAnalyticsService
{
    public const EWURA_TARGET_UPTIME_PCT = 98.0;
    public const EWURA_EXAMPLE_SLO_PCT = 95.0;

    public function calculateForStation(int $stationId, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $query = ChargingPortStatusLog::where('station_id', $stationId);

        if ($from) {
            $query->where('started_at', '>=', $from);
        }
        if ($to) {
            $query->where('started_at', '<=', $to);
        }

        return $this->aggregateLogs($query->get(), $to ?? now());
    }

    public function calculateNetworkSummary(?Carbon $from = null, ?Carbon $to = null): array
    {
        $query = ChargingPortStatusLog::query();
        if ($from) {
            $query->where('started_at', '>=', $from);
        }
        if ($to) {
            $query->where('started_at', '<=', $to);
        }

        return $this->aggregateLogs($query->get(), $to ?? now());
    }

    private function aggregateLogs($logs, Carbon $referenceEnd): array
    {
        $buckets = [
            'available' => 0,
            'occupied' => 0,
            'offline' => 0,
            'faulted' => 0,
            'maintenance' => 0,
        ];

        foreach ($logs as $log) {
            $seconds = $log->duration_seconds ?? max(0, (int) $log->started_at->diffInSeconds($log->ended_at ?? $referenceEnd));
            $status = $log->to_status;

            if ($status === 'available') {
                $buckets['available'] += $seconds;
            } elseif (in_array($status, ['preparing', 'reserved', 'charging', 'finishing'], true)) {
                $buckets['occupied'] += $seconds;
            } elseif ($status === 'offline') {
                $buckets['offline'] += $seconds;
            } elseif ($status === 'faulted') {
                $buckets['faulted'] += $seconds;
            } elseif ($status === 'maintenance') {
                $buckets['maintenance'] += $seconds;
            }
        }

        $operationalSeconds = $buckets['available'] + $buckets['occupied'];
        $downtimeSeconds = $buckets['offline'] + $buckets['faulted'] + $buckets['maintenance'];
        $totalSeconds = $operationalSeconds + $downtimeSeconds;

        $uptimePct = $totalSeconds > 0
            ? round(($operationalSeconds / $totalSeconds) * 100, 2)
            : 100.0;

        return [
            'total_seconds' => $totalSeconds,
            'operational_seconds' => $operationalSeconds,
            'available_seconds' => $buckets['available'],
            'occupied_seconds' => $buckets['occupied'],
            'offline_seconds' => $buckets['offline'],
            'faulted_seconds' => $buckets['faulted'],
            'maintenance_seconds' => $buckets['maintenance'],
            'uptime_pct' => $uptimePct,
            'meets_ewura_98_target' => $uptimePct >= self::EWURA_TARGET_UPTIME_PCT,
            'meets_ewura_95_slo' => $uptimePct >= self::EWURA_EXAMPLE_SLO_PCT,
            'regulatory_note' => 'EWURA April 2026 Guidelines cite both >98% target and >95% SLO example; both thresholds are tracked pending formal clarification.',
        ];
    }
}
