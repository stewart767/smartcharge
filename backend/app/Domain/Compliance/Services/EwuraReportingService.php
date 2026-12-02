<?php

namespace App\Domain\Compliance\Services;

use App\Domain\Agents\Models\AgentStation;
use App\Domain\Batteries\Models\Battery;
use App\Domain\Batteries\Models\BatteryIncident;
use App\Domain\Batteries\Models\BatterySwap;
use App\Domain\Charging\Models\ChargingSession;
use App\Domain\Charging\Models\ChargingTariff;
use App\Domain\Compliance\Models\EwuraReportExport;
use App\Domain\Compliance\Models\EwuraReportingPeriod;
use App\Domain\Identity\Models\User;
use App\Domain\Incidents\Models\Incident;
use App\Domain\Metering\Models\MeterDevice;
use App\Domain\Stations\Services\UptimeAnalyticsService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class EwuraReportingService
{
    public function __construct(
        private readonly UptimeAnalyticsService $uptimeService,
    ) {}

    public function generateExport(
        string $reportType,
        User $exportedBy,
        string $format = 'csv',
        ?EwuraReportingPeriod $period = null,
    ): EwuraReportExport {
        $rows = $this->collectReportRows($reportType, $period);
        $metrics = [
            'row_count' => count($rows),
            'report_type' => $reportType,
            'period_code' => $period?->code,
            'generated_at' => now()->toIso8601String(),
        ];

        $ext = $format === 'pdf_html' ? 'html' : ($format === 'json' ? 'json' : 'csv');
        $fileName = "ewura-reports/{$reportType}_".now()->format('Ymd_His').'_'.Str::random(6).".{$ext}";

        if ($ext === 'csv') {
            $content = $this->renderCsv($rows);
        } elseif ($ext === 'html') {
            $content = $this->renderPrintableHtml($reportType, $period, $rows);
        } else {
            $content = json_encode(['meta' => $metrics, 'rows' => $rows], JSON_PRETTY_PRINT);
        }

        Storage::disk('local')->put($fileName, $content);

        return EwuraReportExport::create([
            'reporting_period_id' => $period?->id,
            'report_type' => $reportType,
            'format' => $format,
            'file_path' => $fileName,
            'exported_by' => $exportedBy->id,
            'exported_at' => now(),
            'submission_status' => 'generated_not_submitted',
            'summary_metrics' => $metrics,
        ]);
    }

    private function collectReportRows(string $reportType, ?EwuraReportingPeriod $period): array
    {
        return match ($reportType) {
            'station_registration', 'semi_annual_summary' => AgentStation::with(['chargingPorts', 'agent'])->get()->map(fn (AgentStation $s) => [
                'station_code' => $s->code,
                'station_name' => $s->name,
                'region' => $s->region,
                'district' => $s->district,
                'latitude' => $s->latitude,
                'longitude' => $s->longitude,
                'cpo_name' => $s->cpo_name ?: $s->agent?->business_name,
                'category' => $s->station_category,
                'compliance_status' => $s->compliance_status?->value,
                'operational_status' => $s->operational_status,
                'ports_count' => $s->chargingPorts->count(),
                'connectors' => $s->chargingPorts->pluck('connector_type')->unique()->implode('|'),
                'max_power_kw' => $s->max_power_kw,
                'battery_swap' => $s->supports_battery_swap ? 'yes' : 'no',
            ])->all(),
            'charging_energy' => ChargingSession::with(['agentBox.station', 'tariff'])
                ->when($period, fn ($q) => $q->whereBetween('created_at', [$period->period_start, $period->period_end]))
                ->get()->map(fn (ChargingSession $c) => [
                    'reference' => $c->reference,
                    'station' => $c->agentBox?->station?->name ?? $c->agentBox?->serial_number,
                    'service_tier' => $c->service_tier,
                    'actual_energy_kwh' => $c->actual_energy_kwh ?? '0',
                    'quoted_amount_tzs' => $c->quoted_amount_tzs,
                    'status' => $c->status,
                    'started_at' => $c->started_at?->toIso8601String(),
                    'ended_at' => $c->ended_at?->toIso8601String(),
                ])->all(),
            'uptime', 'port_availability' => AgentStation::all()->map(function (AgentStation $s) use ($period) {
                $u = $this->uptimeService->calculateForStation($s->id, $period?->period_start, $period?->period_end);

                return [
                    'station_code' => $s->code,
                    'station_name' => $s->name,
                    'uptime_pct' => $u['uptime_pct'],
                    'operational_seconds' => $u['operational_seconds'],
                    'offline_seconds' => $u['offline_seconds'],
                    'faulted_seconds' => $u['faulted_seconds'],
                    'meets_98_target' => $u['meets_ewura_98_target'] ? 'yes' : 'no',
                    'meets_95_slo' => $u['meets_ewura_95_slo'] ? 'yes' : 'no',
                ];
            })->all(),
            'tariffs' => ChargingTariff::all()->map(fn (ChargingTariff $t) => [
                'service_tier' => $t->service_tier,
                'name' => $t->name,
                'rate_tzs_per_kwh' => $t->rate_tzs_per_kwh,
                'grid_cost_tzs_per_kwh' => $t->grid_cost_tzs_per_kwh,
                'is_active' => $t->is_active ? 'yes' : 'no',
            ])->all(),
            'battery_inventory' => Battery::all()->map(fn (Battery $b) => [
                'serial_number' => $b->serial_number,
                'chemistry' => $b->chemistry,
                'capacity_kwh' => $b->capacity_kwh,
                'soc_pct' => $b->state_of_charge_pct,
                'soh_pct' => $b->health_pct,
                'cycle_count' => $b->cycle_count,
                'safety_state' => $b->safety_state,
            ])->all(),
            'battery_swaps' => BatterySwap::all()->map(fn (BatterySwap $s) => [
                'reference' => $s->reference,
                'amount_tzs' => $s->amount_tzs,
                'status' => $s->status,
                'swapped_at' => $s->swapped_at?->toIso8601String(),
            ])->all(),
            'battery_incidents' => BatteryIncident::all()->map(fn (BatteryIncident $i) => [
                'uuid' => $i->uuid,
                'incident_type' => $i->incident_type,
                'severity' => $i->severity,
                'status' => $i->status,
                'equipment_locked_out' => $i->equipment_locked_out ? 'yes' : 'no',
            ])->all(),
            'meter_calibration' => MeterDevice::with('station')->get()->map(fn (MeterDevice $m) => [
                'meter_serial' => $m->meter_serial,
                'station' => $m->station?->name,
                'accuracy_class' => $m->accuracy_class,
                'last_calibration_date' => $m->last_calibration_date?->toDateString(),
                'calibration_expiry_date' => $m->calibration_expiry_date?->toDateString(),
                'status' => $m->status,
            ])->all(),
            'customer_complaints' => Incident::with('station')->get()->map(fn (Incident $i) => [
                'reference' => $i->reference,
                'station' => $i->station?->name,
                'category' => $i->category,
                'priority' => $i->priority,
                'status' => $i->status,
                'created_at' => $i->created_at?->toIso8601String(),
                'resolved_at' => $i->resolved_at?->toIso8601String(),
            ])->all(),
            default => [],
        };
    }

    private function renderCsv(array $rows): string
    {
        if (empty($rows)) {
            return "no_records\n";
        }

        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, array_keys($rows[0]));
        foreach ($rows as $row) {
            fputcsv($stream, array_values($row));
        }
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        return $csv ?: '';
    }

    private function renderPrintableHtml(string $reportType, ?EwuraReportingPeriod $period, array $rows): string
    {
        $title = 'SmartCharge Tanzania — EWURA Report: '.strtoupper(str_replace('_', ' ', $reportType));
        $periodLabel = $period ? "{$period->label} ({$period->period_start->toDateString()} to {$period->period_end->toDateString()})" : 'All Time';

        $headers = empty($rows) ? '' : '<tr>'.implode('', array_map(fn ($h) => '<th>'.e($h).'</th>', array_keys($rows[0]))).'</tr>';
        $body = '';
        foreach ($rows as $row) {
            $body .= '<tr>'.implode('', array_map(fn ($v) => '<td>'.e((string) $v).'</td>', array_values($row))).'</tr>';
        }

        return "<!doctype html><html><head><meta charset=\"utf-8\"><title>{$title}</title>"
            .'<style>body{font-family:sans-serif;padding:24px;}table{border-collapse:collapse;width:100%;margin-top:16px;}th,td{border:1px solid #ccc;padding:6px 8px;font-size:12px;text-align:left;}th{background:#f1f5f9;}</style>'
            ."</head><body><h1>{$title}</h1><p>Period: {$periodLabel} | Generated: ".now()->toIso8601String().' | Status: GENERATED (NOT YET SUBMITTED TO EWURA)</p>'
            ."<table><thead>{$headers}</thead><tbody>{$body}</tbody></table></body></html>";
    }
}
